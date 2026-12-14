<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_returns', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('number', 50);
            $table->date('date');
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->foreignId('sale_id')->constrained('sales')->restrictOnDelete();
            $table->string('refund_method', 10);
            $table->foreignId('bank_id')->nullable()->constrained('banks')->restrictOnDelete();
            $table->decimal('total', 18, 2)->default(0);
            $table->decimal('cogs_total', 18, 2)->default(0);
            $table->text('memo')->nullable();
            $table->auditStamps();
            $table->unique(['company_id', 'number']);
            $table->index(['company_id', 'sale_id']);
        });
        DB::statement("ALTER TABLE sale_returns ADD CONSTRAINT sale_returns_method_check CHECK (refund_method IN ('cash','bank','receivable'))");
        DB::statement("ALTER TABLE sale_returns ADD CONSTRAINT sale_returns_bank_check CHECK (refund_method <> 'bank' OR bank_id IS NOT NULL)");

        Schema::create('sale_return_lines', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('return_id')->constrained('sale_returns')->cascadeOnDelete();
            $table->foreignId('sale_line_id')->constrained('sale_lines')->restrictOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('qty', 18, 4);
            $table->decimal('qty_base', 18, 4);
            $table->decimal('amount', 18, 2);
            $table->decimal('cogs', 18, 2)->default(0);
        });
        DB::statement('ALTER TABLE sale_return_lines ADD CONSTRAINT sale_return_lines_check CHECK (qty > 0 AND qty_base > 0 AND amount >= 0 AND cogs >= 0)');

        Schema::create('receivable_payments', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('number', 50);
            $table->date('date');
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->string('payment_method', 12);
            $table->foreignId('bank_id')->nullable()->constrained('banks')->restrictOnDelete();
            $table->decimal('total', 18, 2)->default(0);
            $table->text('memo')->nullable();
            $table->auditStamps();
            $table->unique(['company_id', 'number']);
            $table->index(['company_id', 'customer_id', 'date']);
        });
        DB::statement("ALTER TABLE receivable_payments ADD CONSTRAINT receivable_payments_check CHECK (payment_method IN ('cash','debit','credit_card') AND (payment_method = 'cash' OR bank_id IS NOT NULL) AND total >= 0)");

        Schema::create('receivable_payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('payment_id')->constrained('receivable_payments')->cascadeOnDelete();
            $table->foreignId('receivable_id')->constrained('receivables')->restrictOnDelete();
            $table->decimal('amount', 18, 2);
            $table->unique(['payment_id', 'receivable_id']);
        });
        DB::statement('ALTER TABLE receivable_payment_allocations ADD CONSTRAINT receivable_payment_allocations_check CHECK (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('receivable_payment_allocations');
        Schema::dropIfExists('receivable_payments');
        Schema::dropIfExists('sale_return_lines');
        Schema::dropIfExists('sale_returns');
    }
};