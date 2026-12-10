<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payable_payments', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('number', 50);
            $table->date('date');
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->string('payment_method', 12);
            $table->foreignId('bank_id')->nullable()->constrained('banks')->restrictOnDelete();
            $table->decimal('total', 18, 2)->default(0);
            $table->text('memo')->nullable();
            $table->auditStamps();
            $table->unique(['company_id', 'number']);
            $table->index(['company_id', 'supplier_id', 'date']);
        });
        DB::statement("ALTER TABLE payable_payments ADD CONSTRAINT payable_payments_method_check CHECK (payment_method IN ('cash','debit','credit_card'))");
        DB::statement("ALTER TABLE payable_payments ADD CONSTRAINT payable_payments_bank_check CHECK (payment_method NOT IN ('debit','credit_card') OR bank_id IS NOT NULL)");
        DB::statement('ALTER TABLE payable_payments ADD CONSTRAINT payable_payments_total_check CHECK (total >= 0)');

        Schema::create('payable_payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('payment_id')->constrained('payable_payments')->cascadeOnDelete();
            $table->foreignId('payable_id')->constrained('payables')->restrictOnDelete();
            $table->decimal('amount', 18, 2);
            $table->unique(['payment_id', 'payable_id']);
        });
        DB::statement('ALTER TABLE payable_payment_allocations ADD CONSTRAINT payable_payment_allocations_check CHECK (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('payable_payment_allocations');
        Schema::dropIfExists('payable_payments');
    }
};