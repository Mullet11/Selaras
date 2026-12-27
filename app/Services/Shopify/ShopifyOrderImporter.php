<?php

namespace App\Services\Shopify;

use App\Enums\MovementSource;
use App\Enums\OrderStatus;
use App\Exceptions\InsufficientStockException;
use App\Models\MarketplaceListing;
use App\Models\Order;
use App\Models\ShopifyConnection;
use App\Models\Stock;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Memasukkan satu pesanan Shopify ke SELARAS. Boleh dipanggil berkali-kali untuk pesanan yang sama:
 * stok dikurangi paling banyak sekali dan dikembalikan paling banyak sekali.
 */
class ShopifyOrderImporter
{
    public const IMPORTED = 'imported';

    public const CANCELLED = 'cancelled';

    public const REVIEW = 'review';

    public const UNCHANGED = 'unchanged';

    public const SKIPPED = 'skipped';

    public function __construct(private StockService $stock)
    {
    }

    /**
     * @param  array<string, mixed>  $remote  hasil ShopifyApi::normalizeOrder
     * @return string salah satu konstanta di atas
     */
    public function import(ShopifyConnection $connection, array $remote, SyncJournal $journal): string
    {
        $work = fn () => DB::transaction(function () use ($connection, $remote, $journal) {
            $order = Order::where('external_id', $remote['id'])->lockForUpdate()->first();

            return $order ? $this->update($order, $remote, $journal) : $this->create($connection, $remote, $journal);
        });

        try {
            return $work();
        } catch (UniqueConstraintViolationException) {
            // Proses lain lebih dulu menyimpan pesanan yang sama; sekarang barisnya pasti ada
            return $work();
        }
    }

    private function create(ShopifyConnection $connection, array $remote, SyncJournal $journal): string
    {
        $cancelled = $remote['cancelled_at'] !== null;
        [$lines, $ignored] = $this->managedLines($connection, $remote, $cancelled);

        if ($lines->isEmpty()) {
            return self::SKIPPED;
        }

        $order = new Order([
            'code' => mb_substr($remote['name'], 0, 20),
            'marketplace_id' => $connection->marketplace_id,
            'created_by' => User::shopifySync()->id,
            'status' => $cancelled ? OrderStatus::Cancelled : OrderStatus::NeedsReview,
            'total' => $lines->sum(fn ($l) => $l['qty'] * $l['unit_price']),
            'cancelled_at' => $remote['cancelled_at'],
        ]);
        $order->external_id = $remote['id'];
        $order->created_at = $remote['created_at'];
        $this->copyRemoteStatus($order, $remote);
        $order->save(); // ditolak indeks unik external_id bila pesanan yang sama sedang disimpan proses lain

        foreach ($lines as $line) {
            $order->items()->create($line);
        }

        if ($cancelled) {
            $journal->record('order_cancelled', 'info', "Pesanan {$order->code} sudah batal sebelum sempat masuk. Stok tidak berubah.", order: $order);

            return self::CANCELLED;
        }

        $note = match (true) {
            ! $remote['complete'] => 'Pesanan berisi lebih dari 100 baris barang.',
            $ignored > 0 => "{$ignored} barang lain di pesanan ini tidak terhubung ke SELARAS dan tidak dihitung.",
            default => null,
        };

        return $this->applyStock($order, $journal, $note, hold: ! $remote['complete']);
    }

    private function update(Order $order, array $remote, SyncJournal $journal): string
    {
        // Jawaban lama yang datang terlambat tidak boleh membuka lagi pesanan yang sudah batal
        if ($order->status === OrderStatus::Cancelled || $remote['updated_at']->lt($order->external_updated_at)) {
            return self::UNCHANGED;
        }

        $this->copyRemoteStatus($order, $remote);

        if ($remote['cancelled_at'] !== null) {
            return $this->cancel($order, $remote, $journal);
        }

        if ($order->stock_applied_at === null) {
            return $remote['complete'] ? $this->applyStock($order, $journal) : self::UNCHANGED;
        }

        // Stok sudah dipotong. Refund sebagian atau edit pesanan tidak ditebak otomatis, tetapi ditandai.
        $changed = $this->remoteQuantities($order, $remote) != $this->quantities($order)->all();
        if ($changed && $order->status !== OrderStatus::NeedsReview) {
            $order->status = OrderStatus::NeedsReview;
            $order->review_note = 'Jumlah barang berubah di Shopify (refund atau edit). Cocokkan stok secara manual.';
            $order->save();
            $journal->record('order_review', 'warning', "Pesanan {$order->code}: {$order->review_note}", order: $order);

            return self::REVIEW;
        }

        $order->save();

        return self::UNCHANGED;
    }

    /** Kurangi stok seluruh barang, atau tidak sama sekali. */
    private function applyStock(Order $order, SyncJournal $journal, ?string $note = null, bool $hold = false): string
    {
        $before = $order->review_note;

        try {
            if (! $hold) {
                // Transaksi bersarang (savepoint): bila satu barang kurang, barang lain ikut dibatalkan
                DB::transaction(fn () => $this->moveStock($order, -1, MovementSource::Order, "Pesanan Shopify {$order->code}"));
                $order->status = OrderStatus::Completed;
                $order->stock_applied_at = now();
            }
        } catch (InsufficientStockException $e) {
            $note = "Pesanan sudah diterima Shopify, tetapi stok SELARAS kurang. {$e->getMessage()}";
        }

        $order->review_note = $note;
        $order->save();

        if ($order->stock_applied_at === null) {
            if ($note !== $before) {
                $journal->record('order_review', 'warning', "Pesanan {$order->code} perlu ditinjau. {$note}", order: $order);
            }

            return $note !== $before ? self::REVIEW : self::UNCHANGED;
        }

        $qty = $this->quantities($order)->sum();
        $journal->record('order_imported', 'success', "Pesanan {$order->code} masuk dari Shopify. Stok pusat berkurang {$qty}.", order: $order);

        return self::IMPORTED;
    }

    private function cancel(Order $order, array $remote, SyncJournal $journal): string
    {
        $release = $order->stock_applied_at !== null && $order->stock_released_at === null;

        if ($release) {
            $this->moveStock($order, 1, MovementSource::Cancel, "Pesanan Shopify {$order->code} dibatalkan");
            $order->stock_released_at = now();
        }

        $order->status = OrderStatus::Cancelled;
        $order->cancelled_at = $remote['cancelled_at'];
        $order->review_note = null;
        $order->save();

        $journal->record(
            'order_cancelled',
            'success',
            "Pesanan {$order->code} dibatalkan di Shopify. ".($release ? "Stok pusat kembali {$this->quantities($order)->sum()}." : 'Stok tidak berubah.'),
            order: $order,
        );

        return self::CANCELLED;
    }

    private function moveStock(Order $order, int $sign, MovementSource $source, string $note): void
    {
        $quantities = $this->quantities($order);

        // Kunci selalu urut product_id agar dua pesanan bersamaan tidak saling mengunci (deadlock)
        $stocks = Stock::whereIn('product_id', $quantities->keys())->orderBy('product_id')->lockForUpdate()->get()->keyBy('product_id');

        foreach ($quantities as $productId => $qty) {
            $this->stock->apply($stocks[$productId], $sign * $qty, $source, User::shopifySync(), order: $order, note: $note);
        }
    }

    /**
     * Baris pesanan yang stoknya dikelola SELARAS: variannya terhubung dan pesanannya dibuat setelah
     * varian itu dihubungkan (pesanan yang lebih lama sudah tercermin di stok pembuka).
     *
     * @return array{0: Collection<int, array{product_id: int, qty: int, unit_price: int}>, 1: int}
     */
    private function managedLines(ShopifyConnection $connection, array $remote, bool $cancelled): array
    {
        $listings = MarketplaceListing::where('marketplace_id', $connection->marketplace_id)
            ->whereIn('external_variant_id', array_filter(array_column($remote['lines'], 'variant_id')))
            ->get()
            ->keyBy('external_variant_id');

        $lines = collect();
        $ignored = 0;

        foreach ($remote['lines'] as $line) {
            $qty = $cancelled ? $line['quantity'] : $line['current_quantity'];
            $listing = $listings->get($line['variant_id'] ?? '');

            if ($qty < 1) {
                continue;
            }
            if (! $listing || $remote['created_at']->lt($listing->linked_at)) {
                $ignored++;

                continue;
            }

            $lines->push(['product_id' => $listing->product_id, 'qty' => $qty, 'unit_price' => $line['unit_price']]);
        }

        return [$lines, $ignored];
    }

    /** @return Collection<int, int> product_id => jumlah, urut product_id */
    private function quantities(Order $order): Collection
    {
        return $order->items()->get()->groupBy('product_id')->map(fn ($rows) => (int) $rows->sum('qty'))->sortKeys();
    }

    /** @return array<int, int> jumlah terbaru di Shopify untuk produk yang tercatat di pesanan ini */
    private function remoteQuantities(Order $order, array $remote): array
    {
        $productIds = MarketplaceListing::where('marketplace_id', $order->marketplace_id)
            ->whereNotNull('external_variant_id')
            ->pluck('product_id', 'external_variant_id');

        $result = $this->quantities($order)->map(fn () => 0)->all();
        foreach ($remote['lines'] as $line) {
            $productId = $productIds[$line['variant_id'] ?? ''] ?? null;
            if ($productId !== null && array_key_exists($productId, $result)) {
                $result[$productId] += $line['current_quantity'];
            }
        }

        // Produk yang sudah diputus dari Shopify tidak bisa dibandingkan lagi
        return $productIds->intersect(array_keys($result))->unique()->count() === count($result) ? $result : $this->quantities($order)->all();
    }

    private function copyRemoteStatus(Order $order, array $remote): void
    {
        $financial = [
            'PAID' => 'Dibayar', 'PENDING' => 'Menunggu pembayaran', 'AUTHORIZED' => 'Pembayaran diotorisasi',
            'PARTIALLY_PAID' => 'Dibayar sebagian', 'REFUNDED' => 'Dana dikembalikan',
            'PARTIALLY_REFUNDED' => 'Dana dikembalikan sebagian', 'VOIDED' => 'Pembayaran dibatalkan', 'EXPIRED' => 'Pembayaran kedaluwarsa',
        ];
        $fulfillment = [
            'UNFULFILLED' => 'belum dikirim', 'FULFILLED' => 'sudah dikirim', 'PARTIALLY_FULFILLED' => 'dikirim sebagian',
            'IN_PROGRESS' => 'sedang diproses', 'ON_HOLD' => 'ditahan', 'SCHEDULED' => 'dijadwalkan', 'FULFILLMENT_NOT_REQUIRED' => 'tidak perlu dikirim',
        ];

        $parts = array_filter([
            $financial[$remote['financial_status']] ?? $remote['financial_status'],
            $fulfillment[$remote['fulfillment_status']] ?? strtolower((string) $remote['fulfillment_status']),
        ]);

        $order->external_status = implode(', ', $parts) ?: null;
        $order->external_updated_at = $remote['updated_at'];
    }
}
