<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_held_carts', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('cashier_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 200)->nullable();
            $table->jsonb('payload');
            $table->timestamps();
            $table->index(['company_id', 'cashier_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_held_carts');
    }
};