<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 30)->unique();
            $table->string('name');
            $table->string('category', 50);
            $table->integer('price');                 // Rupiah, tanpa desimal
            $table->integer('min_stock')->default(5); // batas "Menipis"
            $table->softDeletes();                    // arsip, bukan hapus permanen
            $table->timestamps();

            $table->index('name'); // untuk pencarian
        });

        DB::statement("ALTER TABLE products ADD CONSTRAINT products_sku_format CHECK (sku ~ '^[A-Z0-9-]{3,30}$')");
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_price_nonnegative CHECK (price >= 0)');
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_min_stock_nonnegative CHECK (min_stock >= 0)');

        // Stok dipisah dari produk agar yang dikunci saat pesanan hanya baris kecil ini (tech.md §5.3)
        Schema::create('stock', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->unique()->constrained()->restrictOnDelete();
            $table->integer('quantity');
            $table->integer('version')->default(0); // naik setiap kali stok berubah
            $table->timestamp('updated_at')->nullable();
        });

        // Jaring pengaman terakhir: stok tidak pernah negatif
        DB::statement('ALTER TABLE stock ADD CONSTRAINT stock_qty_nonnegative CHECK (quantity >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('stock');
        Schema::dropIfExists('products');
    }
};
