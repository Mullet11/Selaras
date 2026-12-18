<?php

namespace App\Http\Controllers;

use App\Models\Marketplace;
use App\Models\MarketplaceListing;
use App\Models\Product;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/** Tampilan tiga toko simulasi. Diperbarui tiap 5 detik lewat partial reload (tech.md §6.5). */
class MarketplaceController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Marketplaces/Index', [
            'marketplaces' => fn () => $this->summaries(),
            'listings' => fn () => $this->listings(),
        ]);
    }

    /** Ringkasan per toko: produk tayang, jumlah yang tertinggal, sinkron terakhir. */
    private function summaries()
    {
        $stats = MarketplaceListing::query()
            ->join('products', 'products.id', '=', 'marketplace_listings.product_id')
            ->join('stock', 'stock.product_id', '=', 'marketplace_listings.product_id')
            ->whereNull('products.deleted_at')
            ->where('marketplace_listings.is_listed', true)
            ->groupBy('marketplace_listings.marketplace_id')
            ->selectRaw('marketplace_listings.marketplace_id')
            ->selectRaw('count(*) as listed_count')
            ->selectRaw('sum(case when marketplace_listings.synced_qty <> stock.quantity then 1 else 0 end) as out_of_sync')
            ->selectRaw('max(marketplace_listings.synced_at) as last_synced_at')
            ->get()
            ->keyBy('marketplace_id');

        return Marketplace::where('is_active', true)->orderBy('id')->get()->map(fn (Marketplace $m) => [
            'id' => $m->id,
            'code' => $m->code,
            'name' => $m->name,
            'listed_count' => (int) ($stats[$m->id]->listed_count ?? 0),
            'out_of_sync' => (int) ($stats[$m->id]->out_of_sync ?? 0),
            'last_synced_at' => isset($stats[$m->id]->last_synced_at)
                ? Carbon::parse($stats[$m->id]->last_synced_at)->toIso8601String()
                : null,
        ]);
    }

    /** Semua listing yang tayang, dengan stok pusat untuk pembanding. */
    private function listings()
    {
        return MarketplaceListing::query()
            ->join('products', 'products.id', '=', 'marketplace_listings.product_id')
            ->join('stock', 'stock.product_id', '=', 'marketplace_listings.product_id')
            ->whereNull('products.deleted_at')
            ->where('marketplace_listings.is_listed', true)
            ->orderBy('products.name')
            ->get([
                'marketplace_listings.id',
                'marketplace_listings.marketplace_id',
                'marketplace_listings.product_id',
                'products.name',
                'products.sku',
                'products.category',
                'products.image_path',
                'products.price',
                'products.min_stock',
                'stock.quantity as central_qty',
                'marketplace_listings.synced_qty',
                'marketplace_listings.synced_at',
            ])
            ->map(fn ($l) => [
                'id' => $l->id,
                'marketplace_id' => $l->marketplace_id,
                'product_id' => $l->product_id,
                'name' => $l->name,
                'sku' => $l->sku,
                'category' => $l->category,
                'image_url' => Product::imageUrlFor($l->image_path),
                // Listing tidak punya harga sendiri: harga di toko = harga produk
                'price' => (int) $l->price,
                'min_stock' => $l->min_stock,
                'central_qty' => (int) $l->central_qty,
                'synced_qty' => $l->synced_qty,
                'synced_at' => $l->synced_at?->toIso8601String(),
            ]);
    }
}
