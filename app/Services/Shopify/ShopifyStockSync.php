<?php

namespace App\Services\Shopify;

use App\Integrations\Shopify\ShopifyApi;
use App\Integrations\Shopify\ShopifyException;
use App\Models\MarketplaceListing;
use App\Models\ShopifyConnection;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;

/**
 * Menyamakan stok satu produk dengan Shopify, lalu membuktikannya dengan membaca ulang dari Shopify.
 *
 * Tiga angka yang dibandingkan:
 *  - pusat    : stok SELARAS sekarang
 *  - shopify  : stok "tersedia" yang baru dibaca dari Shopify
 *  - harapan  : stok terakhir yang terbukti sama + pesanan/pembatalan Shopify sesudahnya. Shopify sudah
 *               memotong pesanannya sendiri, jadi inilah angka yang seharusnya ada di sana.
 *
 * shopify = pusat   → cocok, tidak ada yang dikirim.
 * shopify = harapan → selisihnya murni perubahan di SELARAS (restok/penyesuaian) → kirim angka pusat.
 * selain itu        → ada perubahan di Shopify yang tidak kita kenal → jangan menimpa, tandai konflik.
 */
class ShopifyStockSync
{
    /** Pesanan baru kadang belum muncul di daftar pesanan Shopify; beri waktu sebelum menyebutnya konflik. */
    private const GRACE_SECONDS = 60;

    private const READ_BACK_DELAYS = [0, 1, 2, 4];

    public function __construct(private ShopifyApi $api, private StockService $stock)
    {
    }

    /** @param  int|null  $remote  stok yang baru dibaca dari Shopify untuk barang ini; null = barang tidak ditemukan */
    public function sync(ShopifyConnection $connection, MarketplaceListing $listing, ?int $remote, SyncJournal $journal): void
    {
        if ($remote === null) {
            throw new ShopifyException('Barang atau lokasi stok tidak ditemukan lagi di Shopify.');
        }
        $listing->forceFill(['synced_qty' => $remote, 'synced_at' => now()])->save();
        [$central, $movementId, $expected] = $this->snapshot($listing);

        if ($remote === $central && $remote === $expected) {
            $this->confirm($listing, $central, $movementId, $journal);

            return;
        }

        if ($remote === $expected) {
            $this->push($connection, $listing, $remote, $central, $movementId, $journal);

            return;
        }

        $since = $listing->mismatch_since ?? now();
        $waiting = $since->gt(now()->subSeconds(self::GRACE_SECONDS));

        // Kedua sisi sama walau jalannya tidak kita kenal: setelah masa tunggu, terima sebagai cocok
        if (! $waiting && $remote === $central) {
            $this->confirm($listing, $central, $movementId, $journal);

            return;
        }

        $message = "Shopify {$remote}, seharusnya {$expected}. ".($waiting ? 'Menunggu data pesanan terbaru.' : 'Stok berubah di luar pesanan yang dikenal; pengiriman ditahan.');
        $becameConflict = ! $waiting && $listing->sync_status !== 'conflict';

        $listing->forceFill([
            'mismatch_since' => $since,
            'sync_status' => $waiting ? 'checking' : 'conflict',
            'sync_message' => $message,
        ])->save();

        if ($becameConflict) {
            $journal->record('conflict', 'warning', "{$listing->product->sku}: {$message}", $listing->product, central: $central, shopify: $remote);
        }
    }

    /** Keputusan Owner saat konflik: kirim angka SELARAS ke Shopify. */
    public function resolveWithCentral(ShopifyConnection $connection, MarketplaceListing $listing, SyncJournal $journal): void
    {
        [$central, $movementId] = $this->snapshot($listing);
        $remote = $this->read($connection, $listing);

        $remote === $central
            ? $this->confirm($listing, $central, $movementId, $journal)
            : $this->push($connection, $listing, $remote, $central, $movementId, $journal);
    }

    /** Keputusan Owner saat konflik: pakai angka Shopify, dicatat sebagai penyesuaian stok. */
    public function resolveWithShopify(ShopifyConnection $connection, MarketplaceListing $listing, User $actor, SyncJournal $journal): void
    {
        $remote = $this->read($connection, $listing);
        if ($remote < 0) {
            throw new ShopifyException('Stok di Shopify minus, jadi tidak bisa dipakai sebagai stok pusat.');
        }

        [$central] = $this->snapshot($listing);
        if ($central !== $remote) {
            $this->stock->adjust($listing->product, $remote, 'Lainnya', 'Disamakan dengan stok di Shopify', $actor);
        }

        [$central, $movementId] = $this->snapshot($listing);
        $this->confirm($listing, $central, $movementId, $journal);
    }

    /**
     * Stok pusat, mutasi terakhir, dan angka yang diharapkan ada di Shopify, dibaca pada saat yang sama
     * (baris stok dikunci sebentar; tidak ada panggilan jaringan selama kunci dipegang).
     *
     * @return array{0: int, 1: int, 2: int}
     */
    private function snapshot(MarketplaceListing $listing): array
    {
        return DB::transaction(function () use ($listing) {
            $central = $this->stock->lock($listing->product)->quantity;
            $movements = fn () => StockMovement::where('product_id', $listing->product_id);

            $fromShopify = (int) $movements()
                ->where('id', '>', $listing->confirmed_movement_id)
                ->whereHas('order', fn ($q) => $q->where('marketplace_id', $listing->marketplace_id))
                ->sum('delta');

            return [$central, (int) $movements()->max('id'), $listing->confirmed_qty + $fromShopify];
        });
    }

    private function read(ShopifyConnection $connection, MarketplaceListing $listing): int
    {
        $remote = $this->api->available($listing->external_inventory_item_id, $connection->location_id);
        $listing->forceFill(['synced_qty' => $remote, 'synced_at' => now()])->save();

        return $remote;
    }

    private function push(ShopifyConnection $connection, MarketplaceListing $listing, int $from, int $to, int $movementId, SyncJournal $journal): void
    {
        $product = $listing->product;
        // Kunci sama untuk upaya yang sama, sehingga pengiriman ulang tidak mengubah stok dua kali
        $key = hash('sha256', implode('|', [$listing->id, $movementId, $from, $to, $listing->confirmed_at?->timestamp]));

        $this->api->setAvailable($listing->external_inventory_item_id, $connection->location_id, $from, $to, $key, "selaras://stock-movement/{$movementId}");
        $journal->record('stock_sent', 'info', "{$product->sku}: stok {$from} → {$to} dikirim ke Shopify.", $product, central: $to, shopify: $from);

        // Jawaban "berhasil" belum cukup: baca ulang sampai Shopify benar-benar menampilkan angka baru
        foreach (self::READ_BACK_DELAYS as $delay) {
            if ($delay > 0) {
                Sleep::for($delay)->seconds();
            }
            if ($this->read($connection, $listing) === $to) {
                $this->confirm($listing, $to, $movementId, $journal, sent: true);

                return;
            }
        }

        $listing->forceFill([
            'mismatch_since' => $listing->mismatch_since ?? now(),
            'sync_status' => 'checking',
            'sync_message' => "Sudah dikirim {$to}, tetapi Shopify masih menampilkan {$listing->synced_qty}.",
        ])->save();
        $journal->record('not_verified', 'warning', "{$product->sku}: {$listing->sync_message}", $product, central: $to, shopify: $listing->synced_qty);
    }

    private function confirm(MarketplaceListing $listing, int $qty, int $movementId, SyncJournal $journal, bool $sent = false): void
    {
        $changed = $sent || $listing->sync_status !== 'verified' || $movementId !== (int) $listing->confirmed_movement_id;

        if ($changed) {
            $listing->forceFill([
                'sync_status' => 'verified',
                'sync_message' => null,
                'confirmed_qty' => $qty,
                'confirmed_movement_id' => $movementId,
                'confirmed_at' => now(),
                'mismatch_since' => null,
            ])->save();

            // Bila stok berubah lagi sejak dibaca, statusnya kembali menunggu putaran berikutnya
            if ((int) StockMovement::where('product_id', $listing->product_id)->max('id') !== $movementId) {
                $listing->forceFill(['sync_status' => 'pending'])->save();
            }

            $journal->record('stock_verified', 'success', "{$listing->product->sku}: dibaca ulang dari Shopify, stok {$qty} = stok pusat {$qty}.", $listing->product, central: $qty, shopify: $qty);
        }
    }
}
