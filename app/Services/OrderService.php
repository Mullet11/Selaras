<?php

namespace App\Services;

use App\Enums\MovementSource;
use App\Enums\OrderStatus;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\OrderRejectedException;
use App\Models\Marketplace;
use App\Models\MarketplaceListing;
use App\Models\Order;
use App\Models\Product;
use App\Models\Stock;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Pesanan simulasi: dibuat atomik dan tidak pernah oversell (tech.md §6). */
class OrderService
{
    public function __construct(private StockService $stock)
    {
    }

    /**
     * Buat pesanan dari satu toko simulasi.
     *
     * @param  list<array{product_id: int, qty: int}>  $items
     *
     * @throws OrderRejectedException bila stok kurang atau produk tidak tayang di toko itu
     */
    public function place(Marketplace $marketplace, array $items, User $user, string $idempotencyKey): Order
    {
        try {
            return DB::transaction(fn () => $this->placeInTransaction($marketplace, $items, $user, $idempotencyKey));
        } catch (UniqueConstraintViolationException $e) {
            // Dua request dengan kunci yang sama datang bersamaan: kembalikan pesanan yang sudah tersimpan
            return Order::where('idempotency_key', $idempotencyKey)->first() ?? throw $e;
        }
    }

    /** @param  list<array{product_id: int, qty: int}>  $items */
    private function placeInTransaction(Marketplace $marketplace, array $items, User $user, string $idempotencyKey): Order
    {
        // Klik ganda: kunci yang sama → kembalikan pesanan yang sama, tanpa mengurangi stok lagi
        if ($existing = Order::where('idempotency_key', $idempotencyKey)->first()) {
            return $existing;
        }

        // Gabungkan produk yang sama, lalu urutkan berdasarkan product_id agar urutan kunci selalu sama (cegah deadlock)
        $quantities = collect($items)
            ->groupBy('product_id')
            ->map(fn ($rows) => (int) $rows->sum('qty'))
            ->sortKeys();

        $productIds = $quantities->keys()->all();

        // SELECT ... FOR UPDATE: transaksi lain untuk produk yang sama menunggu di sini
        $stocks = Stock::whereIn('product_id', $productIds)
            ->orderBy('product_id')
            ->lockForUpdate()
            ->get()
            ->keyBy('product_id');

        $products = Product::whereIn('id', $productIds)->get()->keyBy('id');

        $listed = MarketplaceListing::where('marketplace_id', $marketplace->id)
            ->whereIn('product_id', $productIds)
            ->where('is_listed', true)
            ->pluck('product_id')
            ->all();

        // Periksa semua barang dulu; bila satu saja gagal, tidak ada yang berubah
        foreach ($quantities as $productId => $qty) {
            $product = $products->get($productId);
            $stock = $stocks->get($productId);

            if (! $product || ! $stock) {
                throw new OrderRejectedException('Produk tidak ditemukan atau sudah diarsipkan.');
            }

            if (! in_array($productId, $listed)) {
                throw new OrderRejectedException("{$product->name} tidak tayang di {$marketplace->name}.");
            }

            if ($stock->quantity < $qty) {
                throw new InsufficientStockException($product->name, $qty, $stock->quantity);
            }
        }

        // Nomor pesanan SIM-0001 diambil dari urutan id agar unik
        $id = DB::selectOne("SELECT nextval('orders_id_seq') AS id")->id;

        $order = new Order([
            'code' => 'SIM-'.str_pad((string) $id, 4, '0', STR_PAD_LEFT),
            'marketplace_id' => $marketplace->id,
            'created_by' => $user->id,
            'status' => OrderStatus::Completed,
            'total' => $quantities->reduce(fn ($sum, $qty, $productId) => $sum + $qty * $products[$productId]->price, 0),
            'idempotency_key' => $idempotencyKey,
        ]);
        $order->id = $id;
        $order->save();

        foreach ($quantities as $productId => $qty) {
            $order->items()->create([
                'product_id' => $productId,
                'qty' => $qty,
                'unit_price' => $products[$productId]->price,
            ]);

            // Kurangi stok + catat audit + sinkron ketiga toko
            $this->stock->apply($stocks[$productId], -$qty, MovementSource::Order, $user, order: $order);
        }

        return $order->load('items.product');
    }

    /** Batalkan pesanan: stok kembali ke semua toko (tech.md §6.4). */
    public function cancel(Order $order, User $user): Order
    {
        return $this->reverse($order, $user, OrderStatus::Cancelled, MovementSource::Cancel);
    }

    /** Retur pesanan: barang kembali ke gudang, stok bertambah lagi. */
    public function return(Order $order, User $user): Order
    {
        return $this->reverse($order, $user, OrderStatus::Returned, MovementSource::Return);
    }

    /**
     * Pola yang sama untuk batal dan retur: kunci baris pesanan agar tidak bisa diproses dua kali,
     * pastikan statusnya masih "Selesai", lalu kembalikan stok lewat StockService.
     *
     * @throws OrderRejectedException bila pesanan sudah dibatalkan atau diretur
     */
    private function reverse(Order $order, User $user, OrderStatus $to, MovementSource $source): Order
    {
        return DB::transaction(function () use ($order, $user, $to, $source) {
            $locked = Order::whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== OrderStatus::Completed) {
                throw new OrderRejectedException(
                    "Pesanan {$locked->code} sudah {$locked->status->label()}. Tidak bisa diproses lagi."
                );
            }

            $quantities = $locked->items()->get()
                ->groupBy('product_id')
                ->map(fn ($rows) => (int) $rows->sum('qty'))
                ->sortKeys();

            // Urutan kunci sama dengan place() (berdasarkan product_id) agar tidak deadlock
            $stocks = Stock::whereIn('product_id', $quantities->keys()->all())
                ->orderBy('product_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('product_id');

            $note = ($to === OrderStatus::Cancelled ? 'Batal pesanan ' : 'Retur pesanan ').$locked->code;

            foreach ($quantities as $productId => $qty) {
                $this->stock->apply($stocks[$productId], $qty, $source, $user, order: $locked, note: $note);
            }

            $locked->status = $to;
            $locked->cancelled_at = now();
            $locked->save();

            return $locked->load('items.product');
        });
    }
}
