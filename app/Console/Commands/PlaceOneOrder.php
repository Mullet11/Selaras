<?php

namespace App\Console\Commands;

use App\Exceptions\OrderRejectedException;
use App\Models\Marketplace;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Satu pesanan simulasi berisi 1 barang. Dipanggil paralel oleh selaras:race-test.
 * Output baris terakhir berupa JSON agar mudah dibaca proses induk.
 */
class PlaceOneOrder extends Command
{
    protected $signature = 'selaras:place-one
        {--product= : ID produk}
        {--marketplace= : ID toko simulasi}
        {--user= : ID pengguna pembuat pesanan}
        {--qty=1 : Jumlah barang}
        {--start-at= : Waktu mulai (unix timestamp, detik) agar semua proses memesan bersamaan}';

    protected $description = 'Buat satu pesanan simulasi (dipakai uji oversell)';

    public function handle(OrderService $orders): int
    {
        $marketplace = Marketplace::findOrFail((int) $this->option('marketplace'));
        $user = User::findOrFail((int) $this->option('user'));
        $items = [['product_id' => (int) $this->option('product'), 'qty' => max(1, (int) $this->option('qty'))]];

        // Tunggu sampai detik yang disepakati agar transaksi benar-benar berebut kunci yang sama
        if ($startAt = (float) $this->option('start-at')) {
            $wait = $startAt - microtime(true);
            if ($wait > 0) {
                usleep((int) ($wait * 1_000_000));
            }
        }

        try {
            $order = $orders->place($marketplace, $items, $user, (string) Str::uuid());
        } catch (OrderRejectedException $e) {
            $this->line(json_encode(['ok' => false, 'message' => 'Ditolak: '.$e->getMessage(), 'pid' => getmypid()]));

            return 2;
        }

        $this->line(json_encode(['ok' => true, 'message' => "Pesanan {$order->code} dibuat", 'pid' => getmypid()]));

        return self::SUCCESS;
    }
}
