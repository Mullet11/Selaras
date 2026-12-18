<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\Marketplace;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Tiga jenis laporan (design.md §8.10). Dipakai untuk pratinjau dan ekspor CSV, jadi isinya selalu sama.
 * Laporan pergerakan stok = isi audit log, jadi khusus Owner (tech.md §7: Admin Gudang "tanpa audit log").
 */
class ReportService
{
    public const PREVIEW_ROWS = 50;

    /** @return array<string, string> jenis => label, sesuai peran */
    public function typesFor(User $user): array
    {
        $types = ['sales' => 'Penjualan per marketplace', 'stock' => 'Stok saat ini'];

        if ($user->hasRole(Role::Owner)) {
            $types = ['sales' => $types['sales'], 'movements' => 'Pergerakan stok', 'stock' => $types['stock']];
        }

        return $types;
    }

    /** @return list<string> */
    public function headers(string $type): array
    {
        return match ($type) {
            'sales' => ['Tanggal', 'Toko', 'Jumlah pesanan', 'Barang terjual', 'Penjualan (Rp)'],
            'movements' => ['Waktu', 'Pengguna', 'SKU', 'Produk', 'Sumber', 'Sebelum', 'Sesudah', 'Selisih', 'No. pesanan', 'Alasan', 'Keterangan'],
            'stock' => ['SKU', 'Produk', 'Kategori', 'Stok', 'Batas minimum', 'Status', 'Harga (Rp)', 'Nilai stok (Rp)'],
        };
    }

    /**
     * Kirim baris laporan ke $emit satu per satu, dibaca per potongan (chunk) agar hemat memori.
     *
     * @param  callable(list<string|int>): (bool|void)  $emit  kembalikan false untuk berhenti (pratinjau)
     */
    public function each(string $type, Carbon $from, Carbon $to, callable $emit): void
    {
        match ($type) {
            'sales' => $this->sales($from, $to, $emit),
            'movements' => $this->movements($from, $to, $emit),
            'stock' => $this->stock($emit),
        };
    }

    /** @return list<list<string|int>> */
    public function preview(string $type, Carbon $from, Carbon $to): array
    {
        $rows = [];
        $this->each($type, $from, $to, function (array $row) use (&$rows) {
            $rows[] = $row;

            return count($rows) < self::PREVIEW_ROWS;
        });

        return $rows;
    }

    public function count(string $type, Carbon $from, Carbon $to): int
    {
        return match ($type) {
            'sales' => $this->salesQuery($from, $to)->get()->count(),
            'movements' => StockMovement::whereBetween('created_at', [$from, $to])->count(),
            'stock' => Product::count(),
        };
    }

    private function salesQuery(Carbon $from, Carbon $to)
    {
        return Order::query()
            ->join('order_items', 'order_items.order_id', '=', 'orders.id')
            ->where('orders.status', OrderStatus::Completed)
            ->whereBetween('orders.created_at', [$from, $to])
            ->groupBy('day', 'orders.marketplace_id')
            ->orderBy('day')
            ->orderBy('orders.marketplace_id')
            ->select([
                DB::raw('date(orders.created_at) as day'),
                'orders.marketplace_id',
                DB::raw('count(distinct orders.id) as orders'),
                DB::raw('sum(order_items.qty) as qty'),
                DB::raw('sum(order_items.qty * order_items.unit_price) as revenue'),
            ]);
    }

    /** Ringkasan penjualan seluruh rentang (pesanan selesai saja). */
    public function salesSummary(Carbon $from, Carbon $to): array
    {
        $row = Order::query()
            ->join('order_items', 'order_items.order_id', '=', 'orders.id')
            ->where('orders.status', OrderStatus::Completed)
            ->whereBetween('orders.created_at', [$from, $to])
            ->selectRaw('count(distinct orders.id) as orders')
            ->selectRaw('coalesce(sum(order_items.qty), 0) as units')
            ->selectRaw('coalesce(sum(order_items.qty * order_items.unit_price), 0) as revenue')
            ->first();

        return ['revenue' => (int) $row->revenue, 'orders' => (int) $row->orders, 'units' => (int) $row->units];
    }

    /** @return list<string> Header laporan penjualan per produk: satu kolom unit per toko. */
    public function productSalesHeaders(): array
    {
        $stores = Marketplace::orderBy('id')->pluck('name')
            ->map(fn ($name) => trim(preg_replace('/\s*\(simulasi\)\s*/i', '', $name)))
            ->all();

        return ['Produk', ...$stores, 'Total terjual', 'Nilai penjualan (Rp)'];
    }

    /**
     * Penjualan per produk (pesanan selesai saja): unit per toko, total unit, nilai penjualan.
     * Diurutkan dari nilai penjualan terbesar. Produk yang sudah diarsipkan tetap dihitung.
     *
     * @return list<list<string|int>>
     */
    public function productSales(Carbon $from, Carbon $to): array
    {
        $storeIds = Marketplace::orderBy('id')->pluck('id')->all();

        $grouped = Order::query()
            ->join('order_items', 'order_items.order_id', '=', 'orders.id')
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->where('orders.status', OrderStatus::Completed)
            ->whereBetween('orders.created_at', [$from, $to])
            ->groupBy('order_items.product_id', 'products.name', 'orders.marketplace_id')
            ->get([
                'order_items.product_id',
                'products.name',
                'orders.marketplace_id',
                DB::raw('sum(order_items.qty) as qty'),
                DB::raw('sum(order_items.qty * order_items.unit_price) as revenue'),
            ])
            ->groupBy('product_id');

        return $grouped
            ->map(function ($rows) use ($storeIds) {
                $perStore = array_map(fn ($id) => (int) $rows->where('marketplace_id', $id)->sum('qty'), $storeIds);

                return [$rows->first()->name, ...$perStore, (int) $rows->sum('qty'), (int) $rows->sum('revenue')];
            })
            ->sortByDesc(fn ($row) => end($row))
            ->values()
            ->all();
    }

    private function sales(Carbon $from, Carbon $to, callable $emit): void
    {
        $names = Marketplace::pluck('name', 'id');

        // Hasil agregat per hari × toko: paling banyak (jumlah hari × 3) baris
        foreach ($this->salesQuery($from, $to)->get() as $r) {
            if ($emit([
                Carbon::parse($r->day)->format('Y-m-d'),
                $names[$r->marketplace_id] ?? '-',
                (int) $r->orders,
                (int) $r->qty,
                (int) $r->revenue,
            ]) === false) {
                return;
            }
        }
    }

    private function movements(Carbon $from, Carbon $to, callable $emit): void
    {
        StockMovement::query()
            ->with(['user:id,name', 'product:id,name,sku', 'order:id,code'])
            ->whereBetween('created_at', [$from, $to])
            ->chunkById(500, function ($chunk) use ($emit) {
                foreach ($chunk as $m) {
                    if ($emit([
                        $m->created_at->format('Y-m-d H:i:s'),
                        $m->user?->name ?? '-',
                        $m->product?->sku ?? '-',
                        $m->product?->name ?? '-',
                        $m->source->label(),
                        $m->qty_before,
                        $m->qty_after,
                        $m->delta,
                        $m->order?->code ?? '',
                        $m->reason ?? '',
                        $m->note ?? '',
                    ]) === false) {
                        return false;
                    }
                }
            });
    }

    private function stock(callable $emit): void
    {
        Product::query()
            ->with('stock')
            ->chunkById(500, function ($chunk) use ($emit) {
                foreach ($chunk as $p) {
                    $qty = $p->stock?->quantity ?? 0;
                    $status = $qty <= 0 ? 'Habis' : ($qty <= $p->min_stock ? 'Menipis' : 'Aman');

                    if ($emit([$p->sku, $p->name, $p->category, $qty, $p->min_stock, $status, $p->price, $qty * $p->price]) === false) {
                        return false;
                    }
                }
            });
    }
}
