<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table): void {
            $table->id();
            $table->string('invoice_no', 40)->unique();
            $table->foreignId('kasir_id')->constrained('users')->restrictOnDelete();
            $table->decimal('total_amount', 12, 2);
            $table->decimal('paid_amount', 12, 2);
            $table->decimal('change_amount', 12, 2);
            $table->dateTime('sold_at');
            $table->timestamps();

            $table->index('sold_at');
        });

        DB::statement('ALTER TABLE sales ADD CONSTRAINT sales_total_amount_nonnegative CHECK (total_amount >= 0)');
        DB::statement('ALTER TABLE sales ADD CONSTRAINT sales_paid_amount_covers_total CHECK (paid_amount >= total_amount)');
        DB::statement('ALTER TABLE sales ADD CONSTRAINT sales_change_amount_nonnegative CHECK (change_amount >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('sales');
    }
};
