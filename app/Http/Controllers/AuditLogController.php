<?php

namespace App\Http\Controllers;

use App\Enums\MovementSource;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Audit log pergerakan stok, khusus Owner dan hanya-baca (design.md §8.8).
 * Sengaja tidak ada aksi ubah/hapus: tabelnya juga dijaga trigger database.
 */
class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', StockMovement::class);

        $filters = $request->validate([
            'product' => ['nullable', 'integer'],
            'user' => ['nullable', 'integer'],
            'source' => ['nullable', Rule::enum(MovementSource::class)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $movements = StockMovement::query()
            ->with(['user:id,name', 'product:id,name,sku', 'order:id,code,marketplace_id', 'order.marketplace:id,code,name'])
            ->when($filters['product'] ?? null, fn ($q, $id) => $q->where('product_id', $id))
            ->when($filters['user'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->when($filters['source'] ?? null, fn ($q, $source) => $q->where('source', $source))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('created_at', '>=', $from.' 00:00:00'))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('created_at', '<=', $to.' 23:59:59'))
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (StockMovement $m) => [
                'id' => $m->id,
                'created_at' => $m->created_at?->toIso8601String(),
                'user' => $m->user?->name,
                'product' => $m->product?->name,
                'qty_before' => $m->qty_before,
                'qty_after' => $m->qty_after,
                'delta' => $m->delta,
                'source' => $m->source->value,
                'source_label' => $m->source->label(),
                'order_id' => $m->order_id,
                'order_code' => $m->order?->code,
                'marketplace_code' => $m->order?->marketplace?->code,
                'reason' => $m->reason,
                'note' => $m->note,
            ]);

        return Inertia::render('AuditLog/Index', [
            'movements' => $movements,
            'products' => Product::withTrashed()->orderBy('name')->get(['id', 'name']),
            // Untuk filter Pengguna: hanya id dan nama (tanpa email). Halaman ini khusus Owner (policy).
            'users' => User::orderBy('name')->get(['id', 'name'])->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name]),
            'sources' => collect(MovementSource::cases())->map(fn ($s) => ['value' => $s->value, 'label' => $s->label()]),
            'filters' => [
                'product' => $filters['product'] ?? '',
                'user' => $filters['user'] ?? '',
                'source' => $filters['source'] ?? '',
                'from' => $filters['from'] ?? '',
                'to' => $filters['to'] ?? '',
            ],
        ]);
    }
}
