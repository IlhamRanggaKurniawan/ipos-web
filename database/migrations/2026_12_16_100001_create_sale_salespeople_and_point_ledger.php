<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // BR-15: hingga 4 sales per faktur, bagian komisi total 100% (dijaga aksi PostSale).
        Schema::create('sale_salespeople', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->foreignId('salesperson_id')->constrained('salespersons')->restrictOnDelete();
            $table->decimal('share_pct', 5, 2);
            $table->unique(['sale_id', 'salesperson_id']);
        });
        DB::statement('ALTER TABLE sale_salespeople ADD CONSTRAINT sale_salespeople_check CHECK (share_pct > 0 AND share_pct <= 100)');

        // BR-10: buku poin; saldo = jumlah points per pelanggan.
        Schema::create('customer_point_ledger', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('sale_id')->nullable()->constrained('sales')->restrictOnDelete();
            $table->date('date');
            $table->string('type', 10);
            $table->bigInteger('points');
            $table->string('memo', 200)->nullable();
            $table->timestamps();
            $table->index(['company_id', 'customer_id']);
            $table->index(['sale_id']);
        });
        DB::statement("ALTER TABLE customer_point_ledger ADD CONSTRAINT customer_point_ledger_check CHECK (type IN ('earn','redeem','adjust') AND points <> 0)");
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_point_ledger');
        Schema::dropIfExists('sale_salespeople');
    }
};
