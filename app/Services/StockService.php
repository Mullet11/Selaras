<?php

namespace App\Services;

use App\Enums\MovementSource;
use App\Exceptions\InsufficientStockException;
use App\Models\Order;
use App\Models\Product;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Satu-satunya pengubah kolom stock.quantity (tech.md §3.1).
 * Setiap perubahan: version naik, satu baris audit stock_movements, dan produk ditandai perlu dikirim ke Shopify.
 */
class StockService
{
    public function __construct(private MarketplaceSyncService $sync)
    {
    }

    /**
     * Ubah stok sebesar $delta. $stock HARUS sudah dikunci (lockForUpdate) di transaksi yang sedang berjalan.
     *
     * @throws InsufficientStockException bila stok akan menjadi negatif
     */
    public function apply(
        Stock $stock,
        int $delta,
        MovementSource $source,
        User $user,
        ?Order $order = null,
        ?string $reason = null,
        ?string $note = null,
    ): StockMovement {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('StockService::apply harus dipanggil di dalam DB::transaction.');
        }

        $before = $stock->quantity;
        $after = $before + $delta;

        if ($after < 0) {
            throw new InsufficientStockException($stock->product->name, abs($delta), $before);
        }

        $stock->quantity = $after;
        $stock->version++;
        $stock->save();

        $movement = StockMovement::create([
            'product_id' => $stock->product_id,
            'user_id' => $user->id,
            'order_id' => $order?->id,
            'source' => $source,
            'qty_before' => $before,
            'qty_after' => $after,
            'delta' => $delta,
            'reason' => $reason,
            'note' => $note,
        ]);

        $this->sync->markPending($stock->product_id);

        return $movement;
    }

    /** Stok awal saat produk baru dibuat. Dipanggil di dalam transaksi pembuatan produk. */
    public function createInitial(Product $product, int $quantity, User $user, ?string $note = null): Stock
    {
        // Baris stok dibuat 0 dulu, lalu stok awal dicatat lewat apply() agar masuk audit log
        $product->stock()->create(['quantity' => 0]);
        $stock = $this->lock($product);

        $this->apply($stock, $quantity, MovementSource::Initial, $user, note: $note ?? 'Stok awal produk baru');

        return $stock;
    }

    /** Restok: tambah stok. */
    public function restock(Product $product, int $quantity, User $user, ?string $note = null): Stock
    {
        return DB::transaction(function () use ($product, $quantity, $user, $note) {
            $stock = $this->lock($product);
            $this->apply($stock, $quantity, MovementSource::Restock, $user, note: $note);

            return $stock;
        });
    }

    /** Penyesuaian: ubah stok ke nilai tertentu, wajib alasan dan keterangan. */
    public function adjust(Product $product, int $newQuantity, string $reason, string $note, User $user): Stock
    {
        return DB::transaction(function () use ($product, $newQuantity, $reason, $note, $user) {
            $stock = $this->lock($product);
            $delta = $newQuantity - $stock->quantity;

            if ($delta === 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'Stok baru sama dengan stok sekarang. Tidak ada yang disesuaikan.',
                ]);
            }

            $this->apply($stock, $delta, MovementSource::Adjustment, $user, reason: $reason, note: $note);

            return $stock;
        });
    }

    /** Ambil baris stok satu produk sambil menguncinya sampai transaksi selesai. */
    public function lock(Product $product): Stock
    {
        return Stock::where('product_id', $product->id)->lockForUpdate()->firstOrFail();
    }
}
