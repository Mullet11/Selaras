<?php

namespace App\Services;

use App\Models\Marketplace;
use App\Models\MarketplaceListing;
use App\Models\Product;

/**
 * Menyalin stok pusat ke listing di toko simulasi.
 * Nanti, bila terhubung ke API marketplace asli, di sinilah panggilan API ditambahkan (tech.md R6).
 */
class MarketplaceSyncService
{
    /** Samakan stok semua listing satu produk dengan stok pusat. Dipanggil di dalam transaksi StockService. */
    public function syncProduct(int $productId, int $quantity): void
    {
        MarketplaceListing::where('product_id', $productId)->update([
            'synced_qty' => $quantity,
            'synced_at' => now(),
        ]);
    }

    /**
     * Atur di toko mana produk tayang. Listing dibuat untuk semua toko aktif agar stoknya
     * tetap tersinkron; toko yang tidak dicentang hanya ditandai is_listed = false.
     *
     * @param  list<int>  $listedMarketplaceIds
     */
    public function setListings(Product $product, array $listedMarketplaceIds, int $quantity): void
    {
        foreach (Marketplace::where('is_active', true)->get() as $marketplace) {
            MarketplaceListing::updateOrCreate(
                ['product_id' => $product->id, 'marketplace_id' => $marketplace->id],
                [
                    'is_listed' => in_array($marketplace->id, $listedMarketplaceIds),
                    'synced_qty' => $quantity,
                    'synced_at' => now(),
                ],
            );
        }
    }
}
