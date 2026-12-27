<?php

/*
| Proses anak untuk ShopifyConcurrencyTest: mengimpor satu pesanan dengan koneksi database sendiri.
| Pemakaian: php impor-paralel.php <file data pesanan> <waktu mulai>
| Database diambil dari lingkungan phpunit.xml (selaras_test), dan ditolak bila bukan database uji.
*/

use App\Integrations\Shopify\ShopifyClient;
use App\Models\ShopifyConnection;
use App\Services\Shopify\ShopifyOrderImporter;
use App\Services\Shopify\SyncJournal;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (DB::connection()->getDatabaseName() !== 'selaras_test') {
    fwrite(STDERR, 'Bukan database uji.');
    exit(2);
}

$data = unserialize(file_get_contents($argv[1]));
$connection = ShopifyConnection::sole();
time_sleep_until(max((float) $argv[2], microtime(true) + 0.001)); // semua proses mulai bersamaan

echo $app->make(ShopifyOrderImporter::class)->import($connection, $data, new SyncJournal($app->make(ShopifyClient::class)));
