<?php

namespace App\Services;

use App\Models\MarketplaceListing;

/** Menandai produk yang stok atau datanya perlu dikirim ke toko. Pengirimannya sendiri dikerjakan ShopifySync. */
class MarketplaceSyncService
{
    /**
     * Dipanggil StockService di dalam transaksi perubahan stok, jadi hanya menulis ke database:
     * panggilan jaringan tidak boleh berjalan selama baris stok terkunci. synced_qty tidak diubah
     * di sini karena isinya adalah angka hasil BACA dari Shopify.
     */
    public function markPending(int $productId): void
    {
        MarketplaceListing::where('product_id', $productId)
            ->where('sync_status', 'verified')
            ->update(['sync_status' => 'pending']);
    }

    /** Dipanggil saat data produk (bukan stok) berubah, di dalam transaksi yang sama. */
    public function markDetailsPending(int $productId): void
    {
        MarketplaceListing::where('product_id', $productId)
            ->whereNotNull('external_variant_id')
            ->update(['details_pending' => true]);
    }
}
