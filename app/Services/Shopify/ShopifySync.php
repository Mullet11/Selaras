<?php

namespace App\Services\Shopify;

use App\Integrations\Shopify\ShopifyApi;
use App\Integrations\Shopify\ShopifyException;
use App\Models\MarketplaceListing;
use App\Models\Order;
use App\Models\ShopifyConnection;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;

/** Satu putaran sinkron: tarik pesanan, samakan dan verifikasi stok, lalu kirim data produk dari SELARAS. */
class ShopifySync
{
    /** Pesanan dibaca ulang sekian menit ke belakang, karena daftar pesanan Shopify bisa terlambat. */
    private const OVERLAP_MINUTES = 10;

    /** Nomor kunci PostgreSQL untuk sinkronisasi ini; angkanya bebas, asal tidak dipakai kunci lain. */
    private const LOCK = 7_460_001;

    private const LOCK_ATTEMPTS = 30; // tiap 0,5 detik

    public function __construct(
        private ShopifyApi $api,
        private ShopifyOrderImporter $importer,
        private ShopifyStockSync $stockSync,
        private ShopifyProductExport $export,
    ) {
    }

    /**
     * @param  User|null  $actor  pengguna yang menekan tombol; null bila dijalankan pemantau otomatis
     * @return array{read: int, imported: int, cancelled: int, review: int, unchanged: int, skipped: int}
     *
     * @throws ShopifyException
     */
    public function run(ShopifyConnection $connection, ?User $actor = null): array
    {
        return $this->exclusively(function () use ($connection, $actor) {
            $journal = new SyncJournal($this->api->client, $actor);
            $connection->update(['last_run_at' => now()]);

            try {
                $result = $this->pullOrders($connection, $journal);
                $this->syncStock($connection, $journal);
                $this->export->pushDetails($connection, $journal);
                $this->export->createQueued($connection, $journal);
            } catch (ShopifyException $e) {
                // Gangguan yang sama cukup dicatat sekali, bukan setiap putaran
                if ($connection->last_error !== $e->getMessage()) {
                    $journal->record('error', 'error', $e->getMessage());
                }
                $connection->update(['last_error' => $e->getMessage()]);

                throw $e;
            }

            if ($connection->last_error !== null) {
                $journal->record('recovered', 'success', 'Koneksi ke Shopify pulih.');
            }
            $connection->update(['last_success_at' => now(), 'last_error' => null]);

            if ($actor) {
                $new = $result['imported'] + $result['cancelled'] + $result['review'];
                $journal->record('manual_run', 'info', "Tarik manual: {$result['read']} pesanan dibaca, {$new} perubahan, {$result['unchanged']} sudah pernah masuk dan tidak dihitung lagi.");
            }

            return $result;
        });
    }

    /**
     * Hanya satu proses yang boleh menarik atau mengirim pada satu waktu. Kuncinya milik sambungan database,
     * jadi langsung lepas bila prosesnya mati (mis. pemantau dihentikan dengan Ctrl+C di tengah putaran).
     */
    public function exclusively(callable $work): mixed
    {
        for ($attempt = 1; ! DB::scalar('select pg_try_advisory_lock(?)', [self::LOCK]); $attempt++) {
            if ($attempt >= self::LOCK_ATTEMPTS) {
                throw new ShopifyException('Sinkronisasi lain masih berjalan. Coba lagi sebentar.');
            }
            Sleep::for(500)->milliseconds();
        }

        try {
            return $work();
        } finally {
            DB::scalar('select pg_advisory_unlock(?)', [self::LOCK]);
        }
    }

    private function pullOrders(ShopifyConnection $connection, SyncJournal $journal): array
    {
        $orders = collect($this->api->ordersUpdatedSince($connection->cursor_until->copy()->subMinutes(self::OVERLAP_MINUTES)));
        $until = $this->api->client->serverTime();

        // Pesanan yang tertahan karena stok kurang dicoba lagi, walau tidak berubah di Shopify
        $held = Order::where('marketplace_id', $connection->marketplace_id)
            ->whereNull('stock_applied_at')
            ->whereNull('cancelled_at')
            ->whereNotIn('external_id', $orders->pluck('id'))
            ->pluck('external_id')
            ->all();
        if ($held !== []) {
            $orders = $orders->concat($this->api->ordersByIds($held));
        }

        $result = ['read' => $orders->count(), 'imported' => 0, 'cancelled' => 0, 'review' => 0, 'unchanged' => 0, 'skipped' => 0];
        foreach ($orders as $order) {
            $result[$this->importer->import($connection, $order, $journal)]++;
        }

        // Penanda waktu maju hanya setelah semua halaman terbaca dan semua pesanan tersimpan
        $connection->update(['cursor_until' => $until]);

        return $result;
    }

    private function syncStock(ShopifyConnection $connection, SyncJournal $journal): void
    {
        $failure = null;

        $listings = MarketplaceListing::with('product')
            ->where('marketplace_id', $connection->marketplace_id)
            ->whereNotNull('external_variant_id')
            ->orderBy('id')
            ->get();

        // Dibaca sekaligus agar satu putaran tetap singkat walau produknya banyak
        $remote = $this->api->availableMany($listings->pluck('external_inventory_item_id')->all(), $connection->location_id);

        foreach ($listings as $listing) {
            try {
                $this->stockSync->sync($connection, $listing, $remote[$listing->external_inventory_item_id] ?? null, $journal);
            } catch (ShopifyException $e) {
                $listing->forceFill(['sync_status' => 'error', 'sync_message' => mb_substr($e->getMessage(), 0, 255)])->save();
                $failure = $e;
            }
        }

        if ($failure) {
            throw $failure;
        }
    }
}
