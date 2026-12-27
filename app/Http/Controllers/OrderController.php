<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Models\Marketplace;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Daftar dan detail pesanan dari Shopify, hanya baca. Membatalkan pesanan dilakukan di Shopify. */
class OrderController extends Controller
{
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
        // Datanya sama persis dengan halaman detail /orders/{order}.
        $selectedId = $filters['selected'] ?? $orders->first()['id'] ?? null;
        $selectedOrder = $selectedId ? Order::find($selectedId) : null;
        if ($selectedOrder) {
            $this->authorize('view', $selectedOrder);
        }

        return Inertia::render('Orders/Index', [
            'orders' => $orders,
            'selected' => $selectedOrder ? $this->detail($selectedOrder) : null,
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

    public function show(Order $order): Response
    {
        $this->authorize('view', $order);

        return Inertia::render('Orders/Show', $this->detail($order));
    }

    /** Detail satu pesanan + riwayat stok. Dipakai halaman detail dan panel di daftar. */
    private function detail(Order $order): array
    {
        $order->load(['marketplace:id,code,name', 'creator:id,name', 'items.product:id,name,sku,category,image_path']);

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
                'external_status' => $order->external_status,
                'review_note' => $order->review_note,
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
                ]),
            ],
            'movements' => $movements,
        ];
    }
}
