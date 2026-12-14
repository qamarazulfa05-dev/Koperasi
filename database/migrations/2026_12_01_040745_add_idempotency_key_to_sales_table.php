<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table): void {
            $table->string('idempotency_key', 100)->nullable()->after('invoice_no');
            $table->unique(['kasir_id', 'idempotency_key'], 'sales_kasir_idempotency_unique');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table): void {
            $table->dropUnique('sales_kasir_idempotency_unique');
            $table->dropColumn('idempotency_key');
        });
    }
};
