<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Koneksi ke toko Shopify asli: identitas toko, pemetaan varian, pesanan eksternal, dan riwayat sinkron. */
return new class extends Migration
{
    public function up(): void
    {
        // Akun internal "Sinkronisasi Shopify" agar audit log punya pelaku yang jelas. Tidak bisa login.
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_system')->default(false)->after('is_active');
        });

        // Satu baris per toko yang terhubung. Client secret dan token TIDAK disimpan di sini.
        Schema::create('shopify_connections', function (Blueprint $table) {
            $table->id();
            $table->smallInteger('marketplace_id')->unique();
            $table->string('shop_domain')->unique();
            $table->string('shop_name');
            $table->string('currency', 3);
            $table->string('location_id', 100);
            $table->string('location_name');
            $table->timestamp('cursor_until')->nullable(); // pesanan sudah ditarik sampai waktu ini
            $table->timestamp('last_run_at')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('monitor_seen_at')->nullable(); // detak perintah selaras:shopify-sync --watch
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->foreign('marketplace_id')->references('id')->on('marketplaces')->restrictOnDelete();
        });

        Schema::table('marketplace_listings', function (Blueprint $table) {
            $table->string('external_product_id', 100)->nullable();
            $table->string('external_variant_id', 100)->nullable();
            $table->string('external_inventory_item_id', 100)->nullable();
            $table->string('external_title')->nullable();
            $table->string('sync_status', 20)->nullable();  // pending, verified, checking, conflict, error
            $table->string('sync_message')->nullable();
            // Titik terakhir kedua sisi terbukti sama: jumlahnya dan mutasi stok terakhir saat itu
            $table->integer('confirmed_qty')->nullable();
            $table->unsignedBigInteger('confirmed_movement_id')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('mismatch_since')->nullable();
            $table->timestamp('linked_at')->nullable();     // pesanan sebelum waktu ini sudah termasuk stok pembuka

            $table->unique(['marketplace_id', 'external_variant_id']);
        });

        // Stok "tersedia" di Shopify boleh negatif (toko menjual melebihi stok), jadi hasil bacanya pun boleh
        DB::statement('ALTER TABLE marketplace_listings DROP CONSTRAINT IF EXISTS listing_qty_nonnegative');
        DB::statement("ALTER TABLE marketplace_listings ADD CONSTRAINT listing_sync_status_valid CHECK (sync_status IN ('pending', 'verified', 'checking', 'conflict', 'error'))");

        Schema::table('orders', function (Blueprint $table) {
            $table->string('external_id', 100)->nullable()->unique(); // kunci agar satu pesanan hanya masuk sekali
            $table->string('external_status')->nullable();
            $table->timestamp('external_updated_at')->nullable();
            $table->timestamp('stock_applied_at')->nullable();  // stok sudah dikurangi
            $table->timestamp('stock_released_at')->nullable(); // stok sudah dikembalikan karena batal
            $table->string('review_note')->nullable();
        });

        DB::statement('ALTER TABLE orders DROP CONSTRAINT orders_status_valid');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_status_valid CHECK (status IN ('completed', 'cancelled', 'returned', 'needs_review'))");

        // Riwayat pertukaran data dengan Shopify. Tanpa token, tanpa data pembeli.
        Schema::create('shopify_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->uuid('run_id')->index();
            $table->string('event', 30);
            $table->string('level', 10)->default('info'); // info, success, warning, error
            $table->string('message', 500);
            $table->foreignId('product_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->integer('qty_central')->nullable();
            $table->integer('qty_shopify')->nullable();
            $table->string('request_id', 100)->nullable(); // x-request-id dari Shopify
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shopify_sync_logs');
        DB::statement('ALTER TABLE orders DROP CONSTRAINT orders_status_valid');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_status_valid CHECK (status IN ('completed', 'cancelled', 'returned'))");
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn([
            'external_id', 'external_status', 'external_updated_at', 'stock_applied_at', 'stock_released_at', 'review_note',
        ]));
        DB::statement('ALTER TABLE marketplace_listings DROP CONSTRAINT IF EXISTS listing_sync_status_valid');
        Schema::table('marketplace_listings', function (Blueprint $t) {
            $t->dropUnique(['marketplace_id', 'external_variant_id']);
            $t->dropColumn([
                'external_product_id', 'external_variant_id', 'external_inventory_item_id', 'external_title', 'sync_status',
                'sync_message', 'confirmed_qty', 'confirmed_movement_id', 'confirmed_at', 'mismatch_since', 'linked_at',
            ]);
        });
        DB::statement('ALTER TABLE marketplace_listings ADD CONSTRAINT listing_qty_nonnegative CHECK (synced_qty >= 0)');
        Schema::dropIfExists('shopify_connections');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('is_system'));
    }
};
