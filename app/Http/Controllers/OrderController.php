<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Exceptions\OrderRejectedException;
use App\Models\Marketplace;
use App\Models\Order;
use App\Models\Product;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Daftar dan detail pesanan, plus batal dan retur (design.md §8.7). */
class OrderController extends Controller
{
    public function __construct(private OrderService $orders)
    {
    }

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Order::class);

        $filters = $request->validate([
            'marketplace' => ['nullable', 'integer', 'exists:marketplaces,id'],
            'status' => ['nullable', Rule::enum(OrderStatus::class)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'selected' => ['nullable', 'integer'],
        ]);

        $orders = Order::query()
            ->with('marketplace:id,code,name')
            ->withSum('items as item_qty', 'qty')
            ->when($filters['marketplace'] ?? null, fn ($q, $id) => $q->where('marketplace_id', $id))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('created_at', '>=', $from.' 00:00:00'))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('created_at', '<=', $to.' 23:59:59'))
            ->latest('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Order $o) => [
                'id' => $o->id,
                'code' => $o->code,
                'marketplace' => $o->marketplace->only('id', 'code', 'name'),
                'created_at' => $o->created_at?->toIso8601String(),
                'item_qty' => (int) $o->item_qty,
                'total' => $o->total,
                'status' => $o->status->value,
                'status_label' => $o->status->label(),
            ]);

        // Panel detail di samping daftar (desain Figma): pesanan terpilih, atau baris pertama.
        // Data dan hak aksinya sama persis dengan halaman detail /orders/{order}.
        $selectedId = $filters['selected'] ?? $orders->first()['id'] ?? null;
        $selectedOrder = $selectedId ? Order::find($selectedId) : null;
        if ($selectedOrder) {
            $this->authorize('view', $selectedOrder);
        }

        return Inertia::render('Orders/Index', [
            'orders' => $orders,
            'selected' => $selectedOrder ? $this->detail($request, $selectedOrder) : null,
            'marketplaces' => Marketplace::orderBy('id')->get(['id', 'code', 'name']),
            'statuses' => collect(OrderStatus::cases())->map(fn ($s) => ['value' => $s->value, 'label' => $s->label()]),
            'filters' => [
                'marketplace' => $filters['marketplace'] ?? '',
                'status' => $filters['status'] ?? '',
                'from' => $filters['from'] ?? '',
                'to' => $filters['to'] ?? '',
            ],
        ]);
    }

    public function show(Request $request, Order $order): Response
    {
        $this->authorize('view', $order);

        return Inertia::render('Orders/Show', $this->detail($request, $order));
    }

    /** Detail satu pesanan + riwayat stok + hak batal/retur. Dipakai halaman detail dan panel di daftar. */
    private function detail(Request $request, Order $order): array
    {
        $order->load(['marketplace:id,code,name', 'creator:id,name', 'items.product:id,name,sku,category,image_path']);
        $current = Stock::whereIn('product_id', $order->items->pluck('product_id'))->pluck('quantity', 'product_id');

        $movements = StockMovement::query()
            ->with('product:id,name')
            ->where('order_id', $order->id)
            ->orderBy('id')
            ->get()
            ->map(fn (StockMovement $m) => [
                'id' => $m->id,
                'created_at' => $m->created_at?->toIso8601String(),
                'product' => $m->product?->name,
                'source_label' => $m->source->label(),
                'qty_before' => $m->qty_before,
                'qty_after' => $m->qty_after,
                'delta' => $m->delta,
            ]);

        $user = $request->user();
        $completed = $order->status === OrderStatus::Completed;

        return [
            'order' => [
                'id' => $order->id,
                'code' => $order->code,
                'marketplace' => $order->marketplace->only('id', 'code', 'name'),
                'created_by' => $order->creator?->name,
                'created_at' => $order->created_at?->toIso8601String(),
                'cancelled_at' => $order->cancelled_at?->toIso8601String(),
                'status' => $order->status->value,
                'status_label' => $order->status->label(),
                'total' => $order->total,
                'items' => $order->items->map(fn ($item) => [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'name' => $item->product?->name,
                    'sku' => $item->product?->sku,
                    'category' => $item->product?->category,
                    'image_url' => Product::imageUrlFor($item->product?->image_path),
                    'qty' => $item->qty,
                    'unit_price' => $item->unit_price,
                    'subtotal' => $item->qty * $item->unit_price,
                    // Untuk teks konfirmasi: "Stok X akan kembali dari A menjadi B di semua toko"
                    'current_qty' => (int) ($current[$item->product_id] ?? 0),
                ]),
            ],
            'movements' => $movements,
            'can' => [
                'cancel' => $completed && $user->can('cancel', $order),
                'return' => $completed && $user->can('return', $order),
            ],
        ];
    }

    public function cancel(Request $request, Order $order): RedirectResponse
    {
        $this->authorize('cancel', $order);

        return $this->process(fn () => $this->orders->cancel($order, $request->user()), "Pesanan {$order->code} dibatalkan. Stok sudah kembali di semua toko.");
    }

    public function return(Request $request, Order $order): RedirectResponse
    {
        $this->authorize('return', $order);

        return $this->process(fn () => $this->orders->return($order, $request->user()), "Retur pesanan {$order->code} disimpan. Stok sudah kembali di semua toko.");
    }

    private function process(callable $action, string $success): RedirectResponse
    {
        try {
            $action();
        } catch (OrderRejectedException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $success);
    }
}
