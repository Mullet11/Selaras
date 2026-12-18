<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Marketplace;
use App\Models\Product;
use App\Services\MarketplaceSyncService;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function __construct(
        private StockService $stock,
        private MarketplaceSyncService $sync,
    ) {
    }

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Product::class);

        return Inertia::render('Products/Index', $this->listProps($request));
    }

    /**
     * Data daftar produk. Dipakai juga oleh halaman Tambah/Ubah agar form tampil
     * sebagai panel di samping daftar (desain Figma). Hanya-baca, field eksplisit lewat ProductResource.
     */
    private function listProps(Request $request): array
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:50'],
        ]);

        $products = Product::query()
            ->with(['stock', 'listings' => fn ($q) => $q->where('is_listed', true)])
            ->when($filters['q'] ?? null, function ($query, $q) {
                $query->where(fn ($w) => $w->where('name', 'ilike', "%{$q}%")->orWhere('sku', 'ilike', "%{$q}%"));
            })
            ->when($filters['category'] ?? null, fn ($query, $category) => $query->where('category', $category))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return [
            'products' => ProductResource::collection($products),
            'categories' => $this->categories(),
            'marketplaces' => $this->marketplaces(),
            'filters' => ['q' => $filters['q'] ?? '', 'category' => $filters['category'] ?? ''],
            'canArchive' => $request->user()->can('delete', Product::class),
        ];
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', Product::class);

        return Inertia::render('Products/Create', $this->listProps($request));
    }

    public function store(StoreProductRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $product = DB::transaction(function () use ($data, $request) {
            $product = Product::create($data);

            // Listing dibuat lebih dulu (stok 0), lalu stok awal lewat StockService agar tercatat & tersinkron
            $this->sync->setListings($product, $data['marketplaces'] ?? [], 0);
            $this->stock->createInitial($product, $data['initial_stock'], $request->user());

            return $product;
        });

        return to_route('products.index')
            ->with('success', "Produk {$product->name} disimpan dengan stok awal {$data['initial_stock']}.");
    }

    public function edit(Request $request, Product $product): Response
    {
        $this->authorize('update', $product);

        return Inertia::render('Products/Edit', [
            ...$this->listProps($request),
            'product' => (new ProductResource($product->load(['stock', 'listings'])))->resolve(),
        ]);
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($product, $data) {
            $product->update($data);
            // Hanya status tayang yang berubah; stok listing tetap disamakan dengan stok pusat
            $this->sync->setListings($product, $data['marketplaces'] ?? [], $product->stock->quantity);
        });

        return to_route('products.index')->with('success', "Produk {$product->name} diperbarui.");
    }

    /** Arsipkan (soft delete). Riwayat stok dan pesanan tetap ada. */
    public function destroy(Product $product): RedirectResponse
    {
        $this->authorize('delete', $product);

        $product->delete();

        return to_route('products.index')->with('success', "Produk {$product->name} diarsipkan.");
    }

    /** @return list<string> */
    private function categories(): array
    {
        return Product::query()->distinct()->orderBy('category')->pluck('category')->all();
    }

    private function marketplaces()
    {
        return Marketplace::where('is_active', true)->orderBy('id')->get(['id', 'code', 'name']);
    }
}
