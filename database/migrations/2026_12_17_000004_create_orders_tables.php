<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique(); // contoh: SIM-0123
            $table->smallInteger('marketplace_id');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('completed');
            $table->integer('total')->default(0);
            $table->string('idempotency_key', 64)->unique(); // cegah pesanan ganda karena klik dua kali
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->foreign('marketplace_id')->references('id')->on('marketplaces')->restrictOnDelete();
            $table->index('status');
        });

        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_status_valid CHECK (status IN ('completed', 'cancelled', 'returned'))");
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_total_nonnegative CHECK (total >= 0)');
        DB::statement('CREATE INDEX orders_marketplace_created_idx ON orders (marketplace_id, created_at DESC)');

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->integer('qty');
            $table->integer('unit_price');
        });

        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_qty_positive CHECK (qty > 0)');
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_price_nonnegative CHECK (unit_price >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
