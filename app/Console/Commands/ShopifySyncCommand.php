<?php

namespace App\Console\Commands;

use App\Integrations\Shopify\ShopifyException;
use App\Models\ShopifyConnection;
use App\Services\Shopify\ShopifySync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Throwable;

/** Pemantau Shopify. Biarkan terminalnya terbuka selama aplikasi dipakai. */
class ShopifySyncCommand extends Command
{
    protected $signature = 'selaras:shopify-sync
        {--watch : Terus berjalan sampai dihentikan dengan Ctrl+C}
        {--interval=8 : Jeda antarputaran dalam detik (3–300)}';

    protected $description = 'Tarik pesanan dari Shopify dan samakan stok (sekali, atau terus-menerus dengan --watch)';

    public function handle(ShopifySync $sync): int
    {
        $watch = (bool) $this->option('watch');
        $interval = min(300, max(3, (int) $this->option('interval')));

        if ($watch) {
            $this->info("Pemantau Shopify berjalan tiap {$interval} detik. Ctrl+C untuk berhenti.");
        }

        do {
            $ok = $this->once($sync, $watch);

            if ($watch) {
                Sleep::for($interval)->seconds();
            }
        } while ($watch);

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    private function once(ShopifySync $sync, bool $watch): bool
    {
        try {
            $connection = ShopifyConnection::current();
            if (! $connection) {
                $this->warn('Toko belum terhubung. Buka halaman Integrasi Shopify sebagai Owner.');

                return false;
            }

            if ($watch) {
                $connection->update(['monitor_seen_at' => now()]);
            }

            $r = $sync->run($connection);
            $this->line(now()->format('H:i:s')." dibaca {$r['read']} · baru {$r['imported']} · batal {$r['cancelled']} · ditinjau {$r['review']} · sudah ada {$r['unchanged']}");

            return true;
        } catch (ShopifyException $e) {
            $this->error(now()->format('H:i:s').' '.$e->getMessage());
        } catch (Throwable $e) {
            // Pemantau tidak boleh mati karena satu kegagalan; rinciannya ada di storage/logs
            report($e);
            $this->error(now()->format('H:i:s').' Kesalahan tak terduga, lihat storage/logs/laravel.log.');
            DB::purge(); // sambungan database yang putus dibuka ulang pada putaran berikutnya
        }

        return false;
    }
}
