<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Toko marketplace simulasi (bukan terhubung ke Shopee/Tokopedia/TikTok asli)
        Schema::create('marketplaces', function (Blueprint $table) {
            $table->smallIncrements('id');
            $table->string('code', 20)->unique(); // shopee, tokopedia, tiktok
            $table->string('name', 50);
            $table->boolean('is_active')->default(true);
        });

        // Salinan stok pusat di tiap toko simulasi
        Schema::create('marketplace_listings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->smallInteger('marketplace_id');
            $table->integer('synced_qty')->default(0);
            $table->boolean('is_listed')->default(true);
            $table->timestamp('synced_at')->nullable();

            $table->foreign('marketplace_id')->references('id')->on('marketplaces')->restrictOnDelete();
            $table->unique(['product_id', 'marketplace_id']);
        });

        DB::statement('ALTER TABLE marketplace_listings ADD CONSTRAINT listing_qty_nonnegative CHECK (synced_qty >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_listings');
        Schema::dropIfExists('marketplaces');
    }
};
