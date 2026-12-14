<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->string('product_name_snapshot', 150);
            $table->decimal('unit_price_snapshot', 12, 2);
            $table->unsignedInteger('quantity');
            $table->decimal('subtotal', 12, 2);
            $table->timestamps();

            $table->unique(['sale_id', 'product_id']);
        });

        DB::statement('ALTER TABLE sale_items ADD CONSTRAINT sale_items_unit_price_nonnegative CHECK (unit_price_snapshot >= 0)');
        DB::statement('ALTER TABLE sale_items ADD CONSTRAINT sale_items_quantity_positive CHECK (quantity > 0)');
        DB::statement('ALTER TABLE sale_items ADD CONSTRAINT sale_items_subtotal_nonnegative CHECK (subtotal >= 0)');
        DB::statement('ALTER TABLE sale_items ADD CONSTRAINT sale_items_subtotal_matches CHECK (subtotal = unit_price_snapshot * quantity)');
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_items');
    }
};
