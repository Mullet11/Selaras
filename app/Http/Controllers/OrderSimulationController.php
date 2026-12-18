<?php

namespace App\Http\Controllers;

use App\Exceptions\OrderRejectedException;
use App\Http\Requests\PlaceOrderRequest;
use App\Models\Marketplace;
use App\Models\Order;
use App\Models\Product;
use App\Models\Stock;
use App\Services\OrderService;
use App\Services\OversellTestRunner;
use Illuminate\Support\Facades\Gate;
use Throwable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OrderSimulationController extends Controller
{
    /** Jumlah "Hasil terakhir" yang disimpan di sesi. */
    private const RESULT_LIMIT = 5;

    public function __construct(private OrderService $orders)
    {
    }

    public function index(Request $request): Response
    {
        $this->authorize('create', Order::class);

        $products = Product::query()
            ->with(['stock', 'listings' => fn ($q) => $q->where('is_listed', true)])
            ->orderBy('name')
            ->get()
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'sku' => $p->sku,
                'category' => $p->category,
                'image_url' => $p->imageUrl(),
                'price' => $p->price,
                'quantity' => $p->stock?->quantity ?? 0,
                'listed_marketplace_ids' => $p->listings->pluck('marketplace_id')->values(),
            ]);

        return Inertia::render('Simulation/Index', [
            'marketplaces' => Marketplace::where('is_active', true)->orderBy('id')->get(['id', 'code', 'name']),
            'products' => $products,
            'results' => $request->session()->get('simulation_results', []),
            'oversellResult' => $request->user()->can('oversell-test') ? $request->session()->get('oversell_result') : null,
        ]);
    }

    public function store(PlaceOrderRequest $request): RedirectResponse
    {
        $marketplace = Marketplace::findOrFail($request->integer('marketplace_id'));
        $items = collect($request->validated('items'))
            ->map(fn ($item) => ['product_id' => (int) $item['product_id'], 'qty' => (int) $item['qty']])
            ->all();

        // Stok sebelum pesanan, untuk ditampilkan di hasil ("42 → 40")
        $before = Stock::whereIn('product_id', array_column($items, 'product_id'))->pluck('quantity', 'product_id');

        try {
            $order = $this->orders->place($marketplace, $items, $request->user(), $request->input('idempotency_key'));
        } catch (OrderRejectedException $e) {
            $message = 'Pesanan ditolak. '.$e->getMessage();
            $this->pushResult($request, false, $message, $marketplace->code);

            return back()->with('error', $message);
        }

        $changes = $order->items
            ->map(fn ($item) => "{$item->product->name} ".($before[$item->product_id] ?? '?').' → '.($before[$item->product_id] - $item->qty))
            ->join(', ');

        $message = "Pesanan {$order->code} dibuat. Stok {$changes}, ketiga toko sudah diperbarui.";
        $this->pushResult($request, true, $message, $marketplace->code, $order->code);

        return back()->with('success', "Pesanan {$order->code} dibuat.");
    }

    /**
     * Mode demo "Uji oversell" (Owner): N proses paralel memesan produk demo berstok 1.
     * Pengujiannya sungguhan (proses terpisah, transaksi terpisah), bukan animasi.
     */
    public function oversellTest(Request $request, OversellTestRunner $runner): RedirectResponse
    {
        Gate::authorize('oversell-test');

        $n = (int) $request->validate(['n' => ['required', 'integer', 'in:2,5,10']])['n'];

        try {
            $result = $runner->run($n, $request->user());
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', 'Uji oversell tidak bisa dijalankan. Stok tidak berubah. Coba lagi, atau jalankan php artisan selaras:race-test dari terminal.');
        }

        $request->session()->put('oversell_result', $result + ['at' => now()->toIso8601String()]);

        return back()->with(
            $result['passed'] ? 'success' : 'error',
            $result['passed']
                ? "Uji oversell lulus: dari {$n} pesanan bersamaan, 1 diterima dan ".($n - 1).' ditolak. Stok tidak minus.'
                : 'Uji oversell GAGAL. Lihat rinciannya di bawah.'
        );
    }

    private function pushResult(Request $request, bool $ok, string $message, string $marketplaceCode, ?string $orderCode = null): void
    {
        $results = $request->session()->get('simulation_results', []);
        array_unshift($results, [
            'ok' => $ok,
            'message' => $message,
            'at' => now()->toIso8601String(),
            'marketplace_code' => $marketplaceCode, // untuk avatar toko di "Hasil terakhir"
            'order_code' => $orderCode,
        ]);
        $request->session()->put('simulation_results', array_slice($results, 0, self::RESULT_LIMIT));
    }
}
