<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Audit log pergerakan stok: hanya boleh ditambah, tidak boleh diubah/dihapus
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('source', 20);
            $table->integer('qty_before');
            $table->integer('qty_after');
            $table->integer('delta');
            $table->string('reason')->nullable(); // wajib bila source = adjustment
            $table->string('note')->nullable();
            $table->timestamp('created_at')->useCurrent(); // tanpa updated_at
        });

        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT movement_source_valid CHECK (source IN ('initial', 'restock', 'adjustment', 'order', 'cancel', 'return'))");
        DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT movement_qty_nonnegative CHECK (qty_before >= 0 AND qty_after >= 0)');
        DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT movement_delta_consistent CHECK (delta = qty_after - qty_before)');
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT adjustment_needs_reason CHECK (source <> 'adjustment' OR reason IS NOT NULL)");

        DB::statement('CREATE INDEX stock_movements_product_created_idx ON stock_movements (product_id, created_at DESC)');
        DB::statement('CREATE INDEX stock_movements_created_idx ON stock_movements (created_at DESC)');

        // Trigger: tolak UPDATE dan DELETE di level database (tech.md §5.2)
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION forbid_movement_change() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'stock_movements bersifat append-only';
            END;
            $$ LANGUAGE plpgsql
        SQL);

        DB::statement(<<<'SQL'
            CREATE TRIGGER stock_movements_immutable
                BEFORE UPDATE OR DELETE ON stock_movements
                FOR EACH ROW EXECUTE FUNCTION forbid_movement_change()
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS stock_movements_immutable ON stock_movements');
        Schema::dropIfExists('stock_movements');
        DB::statement('DROP FUNCTION IF EXISTS forbid_movement_change()');
    }
};
