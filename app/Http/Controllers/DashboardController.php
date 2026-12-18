<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\Marketplace;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Ringkasan untuk semua peran (design.md §8.2). Isi panel bawah tergantung peran. */
class DashboardController extends Controller
{
    private const CHART_DAYS = 7;

    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $seesActivity = $user->hasRole(Role::Owner, Role::AdminGudang);

        return Inertia::render('Dashboard', [
            'stats' => $this->stats(),
            'chart' => $this->salesChart(),
            'lowStock' => $this->lowStock(),
            // Staf tidak menerima data aktivitas stok sama sekali, bukan hanya disembunyikan
            'activity' => $seesActivity ? $this->recentActivity() : null,
            'recentOrders' => $seesActivity ? null : $this->recentOrders(),
            'today' => now()->toIso8601String(),
        ]);
    }

    /** Empat kartu: total produk, menipis, habis, pesanan hari ini. */
    private function stats(): array
    {
        $stock = Product::query()
            ->join('stock', 'stock.product_id', '=', 'products.id')
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(case when stock.quantity > 0 and stock.quantity <= products.min_stock then 1 else 0 end) as low')
            ->selectRaw('sum(case when stock.quantity = 0 then 1 else 0 end) as empty')
            ->first();

        return [
            'products' => (int) $stock->total,
            'low' => (int) $stock->low,
            'empty' => (int) $stock->empty,
            'ordersToday' => Order::where('created_at', '>=', today())->count(),
        ];
    }

    /** Penjualan (Rp, pesanan berstatus Selesai) 7 hari terakhir per marketplace, untuk grafik bertumpuk. */
    private function salesChart(): array
    {
        $start = today()->subDays(self::CHART_DAYS - 1);
        $days = collect(range(0, self::CHART_DAYS - 1))->map(fn ($i) => $start->copy()->addDays($i)->toDateString());

        $rows = Order::query()
            ->where('status', OrderStatus::Completed)
            ->where('created_at', '>=', $start)
            ->groupBy('day', 'marketplace_id')
            ->get([DB::raw('date(created_at) as day'), 'marketplace_id', DB::raw('sum(total) as total')]);

        $byKey = $rows->mapWithKeys(fn ($r) => [Carbon::parse($r->day)->toDateString().'|'.$r->marketplace_id => (int) $r->total]);

        return [
            'days' => $days->values(),
            'series' => Marketplace::orderBy('id')->get(['id', 'code', 'name'])->map(fn (Marketplace $m) => [
                'code' => $m->code,
                'name' => $m->name,
                'data' => $days->map(fn ($d) => $byKey[$d.'|'.$m->id] ?? 0)->values(),
            ]),
        ];
    }

    /** Produk yang perlu restok: stok ≤ batas minimum, paling sedikit dulu. */
    private function lowStock(): array
    {
        $query = Product::query()
            ->join('stock', 'stock.product_id', '=', 'products.id')
            ->whereColumn('stock.quantity', '<=', 'products.min_stock');

        return [
            'total' => (clone $query)->count(),
            'items' => $query
                ->orderBy('stock.quantity')
                ->orderBy('products.name')
                ->limit(6)
                ->get(['products.id', 'products.sku', 'products.name', 'products.category', 'products.image_path', 'products.min_stock', 'stock.quantity', 'stock.updated_at'])
                ->map(fn ($p) => [
                    'id' => $p->id,
                    'sku' => $p->sku,
                    'name' => $p->name,
                    'category' => $p->category,
                    'image_url' => Product::imageUrlFor($p->image_path),
                    'min_stock' => $p->min_stock,
                    'quantity' => (int) $p->quantity,
                    'updated_at' => null,
                    'listings' => [],
                ]),
        ];
    }

    private function recentActivity()
    {
        return StockMovement::query()
            ->with(['user:id,name', 'product:id,name', 'order:id,code,marketplace_id', 'order.marketplace:id,code'])
            ->latest('id')
            ->limit(6)
            ->get()
            ->map(fn (StockMovement $m) => [
                'id' => $m->id,
                'created_at' => $m->created_at?->toIso8601String(),
                'user' => $m->user?->name,
                'product' => $m->product?->name,
                'source_label' => $m->source->label(),
                'marketplace_code' => $m->order?->marketplace?->code,
                'delta' => $m->delta,
            ]);
    }

    private function recentOrders()
    {
        return Order::query()
            ->with('marketplace:id,code,name')
            ->withSum('items as item_qty', 'qty')
            ->latest('id')
            ->limit(6)
            ->get()
            ->map(fn (Order $o) => [
                'id' => $o->id,
                'code' => $o->code,
                'marketplace_code' => $o->marketplace->code,
                'marketplace_name' => $o->marketplace->name,
                'created_at' => $o->created_at?->toIso8601String(),
                'item_qty' => (int) $o->item_qty,
                'total' => $o->total,
                'status' => $o->status->value,
                'status_label' => $o->status->label(),
            ]);
    }
}
