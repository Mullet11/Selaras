<?php

namespace App\Http\Controllers;

use App\Http\Requests\AdjustStockRequest;
use App\Http\Requests\RestockRequest;
use App\Http\Resources\StockRowResource;
use App\Models\Marketplace;
use App\Models\Product;
use App\Models\Stock;
use App\Services\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StockController extends Controller
{
    public function __construct(private StockService $stock)
    {
    }

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Stock::class);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:aman,menipis,habis,belum-sinkron'],
        ]);

        $products = Product::query()
            ->join('stock', 'stock.product_id', '=', 'products.id')
            ->select('products.*')
            ->with(['stock', 'listings' => fn ($q) => $q->orderBy('marketplace_id')])
            ->when($filters['q'] ?? null, function ($query, $q) {
                $query->where(fn ($w) => $w->where('products.name', 'ilike', "%{$q}%")->orWhere('products.sku', 'ilike', "%{$q}%"));
            })
            ->when(($filters['status'] ?? null) === 'aman', fn ($q) => $q->whereColumn('stock.quantity', '>', 'products.min_stock'))
            ->when(($filters['status'] ?? null) === 'menipis', fn ($q) => $q->where('stock.quantity', '>', 0)->whereColumn('stock.quantity', '<=', 'products.min_stock'))
            ->when(($filters['status'] ?? null) === 'habis', fn ($q) => $q->where('stock.quantity', 0))
            ->when(($filters['status'] ?? null) === 'belum-sinkron', fn ($q) => $q->whereExists(function ($sub) {
                $sub->selectRaw('1')->from('marketplace_listings')
                    ->whereColumn('marketplace_listings.product_id', 'products.id')
                    ->whereColumn('marketplace_listings.synced_qty', '!=', 'stock.quantity');
            }))
            ->orderBy('products.name')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('Stock/Index', [
            'rows' => StockRowResource::collection($products),
            'marketplaces' => Marketplace::orderBy('id')->get(['id', 'code', 'name']),
            'filters' => ['q' => $filters['q'] ?? '', 'status' => $filters['status'] ?? ''],
            'adjustReasons' => AdjustStockRequest::REASONS,
        ]);
    }

    public function restock(RestockRequest $request, Product $product): RedirectResponse
    {
        $stock = $this->stock->restock($product, $request->integer('qty'), $request->user(), $request->input('note'));

        return back()->with('success', "Restok disimpan. Stok {$product->name} sekarang {$stock->quantity}.");
    }

    public function adjust(AdjustStockRequest $request, Product $product): RedirectResponse
    {
        $stock = $this->stock->adjust(
            $product,
            $request->integer('quantity'),
            $request->input('reason'),
            $request->input('note'),
            $request->user(),
        );

        return back()->with('success', "Penyesuaian disimpan. Stok {$product->name} sekarang {$stock->quantity}.");
    }
}
