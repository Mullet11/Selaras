<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Hapus seluruh simulasi marketplace lama: pesanan SIM-xxxx, tiga toko tiruan, dan kolom pendukungnya.
 * Stok pusat dikembalikan ke angka seandainya pesanan tiruan itu tidak pernah ada.
 * Produk, pengguna, restok, penyesuaian, dan semua data Shopify tidak disentuh.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Pesanan tiruan = pesanan tanpa ID dari Shopify
        $simulated = fn () => DB::table('orders')->whereNull('external_id')->select('id');

        $deltas = DB::table('stock_movements')->whereIn('order_id', $simulated())
            ->groupBy('product_id')->selectRaw('product_id, sum(delta) as total')->pluck('total', 'product_id');

        foreach ($deltas as $productId => $total) {
            if ((int) $total !== 0) {
                DB::table('stock')->where('product_id', $productId)
                    ->update(['quantity' => DB::raw('quantity - ('.(int) $total.')'), 'version' => DB::raw('version + 1'), 'updated_at' => now()]);
            }
        }

        // Audit log tetap append-only untuk aplikasi; penjaganya dilepas hanya selama migrasi ini (satu transaksi)
        DB::statement('ALTER TABLE stock_movements DISABLE TRIGGER stock_movements_immutable');
        DB::table('stock_movements')->whereIn('order_id', $simulated())->delete();
        DB::statement('ALTER TABLE stock_movements ENABLE TRIGGER stock_movements_immutable');

        DB::table('orders')->whereNull('external_id')->delete(); // order_items ikut terhapus (cascade)
        DB::table('marketplace_listings')->whereNull('external_variant_id')->delete();
        DB::table('marketplaces')->whereIn('code', ['shopee', 'tokopedia', 'tiktok'])->delete();

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('idempotency_key');
            $table->string('external_id', 100)->nullable(false)->change();
        });
        Schema::table('marketplace_listings', fn (Blueprint $table) => $table->dropColumn('is_listed'));

        DB::statement('ALTER TABLE orders DROP CONSTRAINT orders_status_valid');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_status_valid CHECK (status IN ('completed', 'cancelled', 'needs_review'))");
        DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT movement_source_valid');
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT movement_source_valid CHECK (source IN ('initial', 'restock', 'adjustment', 'order', 'cancel'))");
    }

    /** Hanya struktur tabel yang dikembalikan. Data simulasi yang sudah dihapus perlu dipulihkan dari cadangan database. */
    public function down(): void
    {
        DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT movement_source_valid');
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT movement_source_valid CHECK (source IN ('initial', 'restock', 'adjustment', 'order', 'cancel', 'return'))");
        DB::statement('ALTER TABLE orders DROP CONSTRAINT orders_status_valid');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_status_valid CHECK (status IN ('completed', 'cancelled', 'returned', 'needs_review'))");

        Schema::table('marketplace_listings', fn (Blueprint $table) => $table->boolean('is_listed')->default(true));
        Schema::table('orders', function (Blueprint $table) {
            $table->string('external_id', 100)->nullable()->change();
            $table->string('idempotency_key', 64)->nullable()->unique();
        });
        DB::table('orders')->update(['idempotency_key' => DB::raw('left(external_id, 64)')]);
        Schema::table('orders', fn (Blueprint $table) => $table->string('idempotency_key', 64)->nullable(false)->change());
    }
};
