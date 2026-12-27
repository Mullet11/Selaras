<?php

use App\Enums\MovementSource;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\StockMovement;
use Symfony\Component\Process\Process;

/*
| Uji konkurensi sungguhan (tech.md §11.3): beberapa proses PHP terpisah, masing-masing dengan koneksi
| database sendiri, mengimpor pesanan pada saat yang sama. Data uji harus benar-benar di-commit,
| jadi suite ini memakai DatabaseTruncation (lihat tests/Pest.php).
*/

/**
 * @param  list<array>  $orders  satu proses per pesanan
 * @return list<string> hasil impor tiap proses, terurut
 */
function imporParalel(array $orders): array
{
    $start = (string) (microtime(true) + 3);
    $files = [];
    $processes = [];

    try {
        foreach ($orders as $order) {
            $files[] = $file = tempnam(sys_get_temp_dir(), 'pesanan');
            file_put_contents($file, serialize($order));
            $process = new Process([PHP_BINARY, base_path('tests/Support/impor-paralel.php'), $file, $start]);
            $process->setTimeout(60);
            $process->start();
            $processes[] = $process;
        }

        $results = array_map(function (Process $p) {
            $p->wait();

            return $p->isSuccessful() ? trim($p->getOutput()) : 'GAGAL: '.$p->getErrorOutput().$p->getOutput();
        }, $processes);
    } finally {
        array_map('unlink', $files);
    }
    sort($results);

    return $results;
}

test('pesanan yang sama diimpor 5 proses sekaligus: stok hanya berkurang sekali', function () {
    $product = produkDenganStok(10);
    hubungkanKeShopify($product);

    $results = imporParalel(array_fill(0, 5, dataPesananShopify('#1001', [[$product, 3]])));

    expect($results)->toBe(['imported', 'unchanged', 'unchanged', 'unchanged', 'unchanged'])
        ->and($product->stock->fresh()->quantity)->toBe(7)
        ->and(Order::count())->toBe(1)
        ->and(StockMovement::where('source', MovementSource::Order)->count())->toBe(1);
});

test('5 pesanan berbeda berebut stok terakhir: tepat 1 mengurangi stok, 4 perlu ditinjau', function () {
    $product = produkDenganStok(1);
    hubungkanKeShopify($product);

    $results = imporParalel(array_map(fn ($i) => dataPesananShopify("#100{$i}", [[$product, 1]]), range(1, 5)));

    expect($results)->toBe(['imported', 'review', 'review', 'review', 'review'])
        ->and($product->stock->fresh()->quantity)->toBe(0)
        ->and(Order::where('status', OrderStatus::Completed)->count())->toBe(1)
        ->and(Order::where('status', OrderStatus::NeedsReview)->count())->toBe(4);
});
