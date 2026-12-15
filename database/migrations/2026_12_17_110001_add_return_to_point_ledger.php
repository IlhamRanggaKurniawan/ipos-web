<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_point_ledger', function (Blueprint $table) {
            $table->foreignId('sale_return_id')->nullable()->constrained('sale_returns')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('customer_point_ledger', fn (Blueprint $t) => $t->dropConstrainedForeignId('sale_return_id'));
    }
};
