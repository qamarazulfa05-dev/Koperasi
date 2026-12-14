<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('sale_id')->nullable()->constrained('sales')->restrictOnDelete();
            $table->enum('type', ['sale', 'adjustment']);
            $table->integer('quantity_change');
            $table->unsignedInteger('stock_after');
            $table->string('note', 255)->nullable();
            $table->timestamps();

            $table->index(['product_id', 'created_at']);
            $table->index('sale_id');
        });

        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_type_valid CHECK (type IN ('sale', 'adjustment'))");
        DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_quantity_nonzero CHECK (quantity_change <> 0)');
        DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_stock_after_nonnegative CHECK (stock_after >= 0)');
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_adjustment_has_note CHECK (type = 'sale' OR (note IS NOT NULL AND CHAR_LENGTH(TRIM(note)) > 0))");
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
