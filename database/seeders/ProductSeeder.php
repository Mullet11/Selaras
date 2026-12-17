<?php

namespace Database\Seeders;

use App\Enums\MovementSource;
use App\Enums\Role;
use App\Models\Marketplace;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ProductSeeder extends Seeder
{
    /**
     * ±50 produk dummy toko kelontong, lengkap dengan stok, listing di 3 toko simulasi,
     * dan satu baris audit 'initial' per produk.
     *
     * Catatan: seeder menulis stok langsung (bukan lewat StockService) karena ini data awal,
     * tetapi tetap mencatat stock_movements agar audit log lengkap sejak awal.
     */
    public function run(): void
    {
        // Angka acak yang sama setiap kali seeder dijalankan (data demo konsisten)
        mt_srand(2026);

        $owner = User::where('role', Role::Owner)->firstOrFail();
        $marketplaces = Marketplace::all();

        DB::transaction(function () use ($owner, $marketplaces) {
            foreach ($this->products() as $i => [$prefix, $category, $name, $price]) {
                $product = Product::create([
                    'sku' => sprintf('%s-%03d', $prefix, $i + 1),
                    'name' => $name,
                    'category' => $category,
                    'price' => $price,
                    'min_stock' => 5,
                ]);

                $quantity = $this->initialQuantity($i);

                $product->stock()->create(['quantity' => $quantity]);

                foreach ($marketplaces as $marketplace) {
                    $product->listings()->create([
                        'marketplace_id' => $marketplace->id,
                        'synced_qty' => $quantity,
                        'is_listed' => true,
                        'synced_at' => now(),
                    ]);
                }

                StockMovement::create([
                    'product_id' => $product->id,
                    'user_id' => $owner->id,
                    'source' => MovementSource::Initial,
                    'qty_before' => 0,
                    'qty_after' => $quantity,
                    'delta' => $quantity,
                    'note' => 'Stok awal (data dummy seeder)',
                ]);
            }
        });
    }

    /** Sebagian kecil produk dibuat habis/menipis agar status di dasbor terlihat saat demo. */
    private function initialQuantity(int $index): int
    {
        return match (true) {
            $index % 17 === 0 => 0,                 // habis
            $index % 7 === 0 => mt_rand(1, 5),      // menipis (≤ min_stock)
            default => mt_rand(8, 120),             // aman
        };
    }

    /** @return list<array{string, string, string, int}> [prefix SKU, kategori, nama, harga Rupiah] */
    private function products(): array
    {
        return [
            ['SBK', 'Sembako', 'Beras pulen 5 kg', 72000],
            ['SBK', 'Sembako', 'Beras medium 10 kg', 128000],
            ['SBK', 'Sembako', 'Gula pasir 1 kg', 17500],
            ['SBK', 'Sembako', 'Minyak goreng 2 L', 36000],
            ['SBK', 'Sembako', 'Minyak goreng 1 L', 18500],
            ['SBK', 'Sembako', 'Tepung terigu 1 kg', 13000],
            ['SBK', 'Sembako', 'Telur ayam 1 kg', 29000],
            ['SBK', 'Sembako', 'Garam dapur 250 g', 4000],
            ['SBK', 'Sembako', 'Mi instan goreng', 3500],
            ['SBK', 'Sembako', 'Mi instan kuah ayam bawang', 3200],
            ['SBK', 'Sembako', 'Susu kental manis 370 g', 12500],
            ['SBK', 'Sembako', 'Kacang hijau 500 g', 14000],
            ['MNM', 'Minuman', 'Air mineral 600 ml', 3500],
            ['MNM', 'Minuman', 'Air mineral galon isi ulang', 7000],
            ['MNM', 'Minuman', 'Teh celup isi 25', 8500],
            ['MNM', 'Minuman', 'Kopi bubuk 165 g', 15000],
            ['MNM', 'Minuman', 'Kopi sachet 3-in-1 isi 10', 14500],
            ['MNM', 'Minuman', 'Teh kotak 200 ml', 4000],
            ['MNM', 'Minuman', 'Minuman jeruk 350 ml', 6000],
            ['MNM', 'Minuman', 'Susu UHT cokelat 200 ml', 6500],
            ['SNK', 'Makanan ringan', 'Keripik singkong pedas', 10000],
            ['SNK', 'Makanan ringan', 'Biskuit kelapa', 9000],
            ['SNK', 'Makanan ringan', 'Wafer cokelat', 7500],
            ['SNK', 'Makanan ringan', 'Kacang atom 250 g', 12000],
            ['SNK', 'Makanan ringan', 'Amplang ikan 200 g', 25000],
            ['SNK', 'Makanan ringan', 'Kerupuk udang 250 g', 18000],
            ['SNK', 'Makanan ringan', 'Roti tawar', 15000],
            ['SNK', 'Makanan ringan', 'Permen jahe isi 50', 9500],
            ['BMB', 'Bumbu dapur', 'Kecap manis 520 ml', 22000],
            ['BMB', 'Bumbu dapur', 'Saus sambal 335 ml', 13500],
            ['BMB', 'Bumbu dapur', 'Penyedap rasa 250 g', 11000],
            ['BMB', 'Bumbu dapur', 'Bawang merah 250 g', 11500],
            ['BMB', 'Bumbu dapur', 'Bawang putih 250 g', 10000],
            ['BMB', 'Bumbu dapur', 'Merica bubuk sachet', 2000],
            ['BMB', 'Bumbu dapur', 'Santan instan 65 ml', 4000],
            ['BMB', 'Bumbu dapur', 'Terasi udang 100 g', 8000],
            ['RMH', 'Kebutuhan rumah', 'Sabun cuci piring 800 ml', 16000],
            ['RMH', 'Kebutuhan rumah', 'Deterjen bubuk 1 kg', 24000],
            ['RMH', 'Kebutuhan rumah', 'Pewangi pakaian 900 ml', 18000],
            ['RMH', 'Kebutuhan rumah', 'Tisu wajah 250 lembar', 14000],
            ['RMH', 'Kebutuhan rumah', 'Obat nyamuk bakar isi 10', 7500],
            ['RMH', 'Kebutuhan rumah', 'Gas LPG 3 kg (isi ulang)', 23000],
            ['RMH', 'Kebutuhan rumah', 'Korek api gas', 3000],
            ['RMH', 'Kebutuhan rumah', 'Kantong plastik isi 50', 8000],
            ['PRW', 'Perawatan diri', 'Sabun mandi batang', 4500],
            ['PRW', 'Perawatan diri', 'Sampo sachet isi 12', 11000],
            ['PRW', 'Perawatan diri', 'Pasta gigi 190 g', 13500],
            ['PRW', 'Perawatan diri', 'Sikat gigi', 7000],
            ['PRW', 'Perawatan diri', 'Minyak kayu putih 60 ml', 23000],
            ['PRW', 'Perawatan diri', 'Bedak bayi 100 g', 12000],
        ];
    }
}
