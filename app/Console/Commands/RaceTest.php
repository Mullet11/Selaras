<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\User;
use App\Services\OversellTestRunner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Bukti anti-oversell (tech.md §11.3): N proses paralel memesan produk berstok 1.
 * Hasil disimpan ke storage/app/race-tests/ sebagai bukti untuk laporan.
 */
class RaceTest extends Command
{
    protected $signature = 'selaras:race-test
        {--n=10 : Jumlah proses paralel (2–50)}
        {--product= : ID atau SKU produk (default: produk demo DEMO-OVERSELL)}
        {--user= : ID pengguna pembuat pesanan (default: Owner aktif pertama)}
        {--no-restore : Jangan kembalikan stok setelah pengujian}';

    protected $description = 'Uji oversell: N pesanan paralel untuk produk berstok 1, harus tepat 1 yang diterima';

    public function handle(OversellTestRunner $runner): int
    {
        $user = $this->option('user') ? User::findOrFail((int) $this->option('user')) : $runner->defaultUser();

        $product = null;
        if ($key = $this->option('product')) {
            $product = Product::where('sku', strtoupper($key))
                ->when(ctype_digit((string) $key), fn ($q) => $q->orWhere('id', (int) $key))
                ->firstOrFail();
        }

        $n = (int) $this->option('n');
        $this->info("Menjalankan {$n} proses paralel…");

        $result = $runner->run($n, $user, $product, ! $this->option('no-restore'));

        $report = $this->format($result);
        $this->line($report);

        $path = storage_path('app/race-tests/race-'.now()->format('Ymd-His').'-n'.$n.'.txt');
        File::ensureDirectoryExists(dirname($path));
        File::put($path, $report.PHP_EOL);
        $this->line('Output disimpan: '.$path);

        return $result['passed'] ? self::SUCCESS : self::FAILURE;
    }

    private function format(array $r): string
    {
        $lines = [
            'SELARAS — uji oversell (selaras:race-test)',
            'Waktu        : '.now()->format('d-m-Y H:i:s T'),
            'Produk       : '.$r['product']['name'].' ('.$r['product']['sku'].')',
            'Toko         : '.$r['marketplace'],
            'Stok semula  : '.$r['qty_before_test'].' → disetel 1 untuk pengujian',
            'Proses       : '.$r['n'].' paralel, masing-masing memesan 1 barang',
            '',
            ...$r['lines'],
            '',
            'Diterima     : '.$r['accepted'],
            'Ditolak      : '.$r['rejected'],
            'Error        : '.$r['errors'],
            'Pesanan baru : '.$r['orders_created'],
            'Stok akhir   : '.$r['final_qty'],
            'Durasi       : '.$r['duration_ms'].' ms',
            'Stok kembali : '.($r['restored_to'] === null ? 'tidak diubah' : $r['restored_to'].' (penyesuaian "Lainnya", tercatat di audit log)'),
            'HASIL        : '.($r['passed'] ? 'LULUS — tepat 1 pesanan diterima, stok tidak minus' : 'GAGAL'),
        ];

        return implode(PHP_EOL, $lines);
    }
}
