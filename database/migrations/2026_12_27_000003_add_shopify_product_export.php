<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Antrean pembuatan produk di Shopify, dan penanda perubahan data produk yang belum dikirim. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->timestamp('shopify_queued_at')->nullable();
            $table->string('shopify_error')->nullable();
        });

        Schema::table('marketplace_listings', function (Blueprint $table) {
            // SKU, nama, kategori, atau harga berubah di SELARAS dan belum terbukti sampai di Shopify
            $table->boolean('details_pending')->default(false);
            $table->string('details_error')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn(['shopify_queued_at', 'shopify_error']));
        Schema::table('marketplace_listings', fn (Blueprint $t) => $t->dropColumn(['details_pending', 'details_error']));
    }
};
