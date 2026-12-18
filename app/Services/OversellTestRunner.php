<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Marketplace;
use App\Models\Order;
use App\Models\Product;
use App\Models\Stock;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Uji oversell sungguhan (tech.md §11.3).
 *
 * Satu proses PHP tidak bisa membuat transaksi paralel, jadi pengujian ini menjalankan N proses
 * `php artisan selaras:place-one` sekaligus. Semuanya menunggu satu detik yang sama lalu memesan
 * 1 barang dari produk yang stoknya disetel 1. Hasil yang benar: tepat 1 diterima, sisanya ditolak,
 * stok akhir 0. Setelah itu stok dikembalikan lewat penyesuaian (tercatat di audit log).
 */
class OversellTestRunner
{
    public const DEMO_SKU = 'DEMO-OVERSELL';

    private const DEMO_INITIAL_STOCK = 10;

    public function __construct(private StockService $stock, private MarketplaceSyncService $sync)
    {
    }

    /**
     * @return array{
     *     n: int, product: array{id: int, sku: string, name: string}, marketplace: string,
     *     qty_before_test: int, accepted: int, rejected: int, errors: int, final_qty: int,
     *     orders_created: int, restored_to: int|null, passed: bool, duration_ms: int, lines: list<string>
     * }
     */
    public function run(int $n, User $user, ?Product $product = null, bool $restore = true): array
    {
        if ($n < 2 || $n > 50) {
            throw new RuntimeException('Jumlah proses paralel harus 2 sampai 50.');
        }

        $product ??= $this->demoProduct($user);
        $marketplace = Marketplace::where('is_active', true)
            ->whereHas('listings', fn ($q) => $q->where('product_id', $product->id)->where('is_listed', true))
            ->orderBy('id')
            ->first() ?? throw new RuntimeException("{$product->name} tidak tayang di toko mana pun.");

        $original = Stock::where('product_id', $product->id)->value('quantity');

        // 1. Stok disetel ke 1 (lewat penyesuaian agar tercatat di audit log)
        if ($original !== 1) {
            $this->stock->adjust($product, 1, 'Lainnya', 'Uji oversell: stok disetel ke 1', $user);
        }

        $ordersBefore = Order::count();

        // 2. Jalankan N proses sekaligus; semuanya mulai memesan pada detik yang sama
        $startAt = microtime(true) + 2.5 + $n * 0.15;
        $began = microtime(true);
        $processes = [];

        for ($i = 1; $i <= $n; $i++) {
            $process = new Process([
                $this->php(), base_path('artisan'), 'selaras:place-one',
                '--product='.$product->id,
                '--marketplace='.$marketplace->id,
                '--user='.$user->id,
                '--start-at='.sprintf('%.3f', $startAt),
                '--no-ansi',
            ], base_path(), null, null, 60);
            $process->start();
            $processes[$i] = $process;
        }

        $accepted = $rejected = $errors = 0;
        $lines = [];

        foreach ($processes as $i => $process) {
            $process->wait();
            $output = trim($process->getOutput());
            $result = json_decode((string) collect(explode("\n", $output))->last(), true);

            if (is_array($result) && ($result['ok'] ?? false)) {
                $accepted++;
                $lines[] = sprintf('#%02d DITERIMA  %s', $i, $result['message'] ?? '');
            } elseif (is_array($result) && isset($result['ok'])) {
                $rejected++;
                $lines[] = sprintf('#%02d DITOLAK   %s', $i, $result['message'] ?? '');
            } else {
                $errors++;
                $lines[] = sprintf('#%02d ERROR     %s', $i, trim($process->getErrorOutput() ?: $output) ?: 'tanpa output');
            }
        }

        $durationMs = (int) round((microtime(true) - $began) * 1000);
        $finalQty = Stock::where('product_id', $product->id)->value('quantity');
        $ordersCreated = Order::count() - $ordersBefore;

        // 3. Kembalikan stok seperti sebelum pengujian
        $restoredTo = null;
        if ($restore && $finalQty !== $original) {
            $this->stock->adjust($product, $original, 'Lainnya', 'Uji oversell: stok dikembalikan ke '.$original, $user);
            $restoredTo = $original;
        }

        return [
            'n' => $n,
            'product' => ['id' => $product->id, 'sku' => $product->sku, 'name' => $product->name],
            'marketplace' => $marketplace->name,
            'qty_before_test' => $original,
            'accepted' => $accepted,
            'rejected' => $rejected,
            'errors' => $errors,
            'final_qty' => $finalQty,
            'orders_created' => $ordersCreated,
            'restored_to' => $restoredTo,
            'passed' => $accepted === 1 && $rejected === $n - 1 && $errors === 0 && $finalQty === 0 && $ordersCreated === 1,
            'duration_ms' => $durationMs,
            'lines' => $lines,
        ];
    }

    /** Produk khusus demo agar data produk asli tidak ikut berubah. Dibuat sekali bila belum ada. */
    public function demoProduct(User $user): Product
    {
        if ($product = Product::withTrashed()->where('sku', self::DEMO_SKU)->first()) {
            if ($product->trashed()) {
                $product->restore();
            }

            return $product;
        }

        return DB::transaction(function () use ($user) {
            $product = Product::create([
                'sku' => self::DEMO_SKU,
                'name' => 'Produk Uji Oversell (demo)',
                'category' => 'Demo',
                'price' => 1000,
                'min_stock' => 0,
            ]);

            $this->sync->setListings($product, Marketplace::where('is_active', true)->pluck('id')->all(), 0);
            $this->stock->createInitial($product, self::DEMO_INITIAL_STOCK, $user, 'Stok awal produk demo uji oversell');

            return $product;
        });
    }

    /** Pengguna yang dicatat sebagai pembuat pesanan uji bila tidak ditentukan: Owner aktif pertama. */
    public function defaultUser(): User
    {
        return User::where('role', Role::Owner)->where('is_active', true)->orderBy('id')->first()
            ?? throw new RuntimeException('Tidak ada akun Owner aktif. Jalankan seeder terlebih dahulu.');
    }

    private function php(): string
    {
        $binary = PHP_BINARY;

        // Di bawah web server, PHP_BINARY bisa berupa php-cgi/httpd; cari php CLI-nya
        if ($binary === '' || ! preg_match('/php(\d[\d.]*)?(\.exe)?$/i', basename($binary))) {
            $binary = (new PhpExecutableFinder)->find(false) ?: 'php';
        }

        return $binary;
    }
}
