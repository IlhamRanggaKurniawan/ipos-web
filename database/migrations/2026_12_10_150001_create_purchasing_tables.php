<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('number', 50);
            $table->date('date');
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->string('supplier_invoice', 50)->nullable();
            $table->decimal('subtotal', 18, 2)->default(0);
            $table->decimal('discount', 18, 2)->default(0);
            $table->decimal('total', 18, 2)->default(0);
            $table->string('payment_method', 12);
            $table->foreignId('bank_id')->nullable()->constrained('banks')->restrictOnDelete();
            $table->date('due_date')->nullable();
            $table->text('memo')->nullable();
            $table->auditStamps();
            $table->unique(['company_id', 'number']);
            $table->index(['company_id', 'supplier_id', 'date']);
        });
        DB::statement("ALTER TABLE purchases ADD CONSTRAINT purchases_method_check CHECK (payment_method IN ('cash','credit','debit','credit_card'))");
        DB::statement('ALTER TABLE purchases ADD CONSTRAINT purchases_amount_check CHECK (subtotal >= 0 AND discount >= 0 AND total >= 0)');
        DB::statement("ALTER TABLE purchases ADD CONSTRAINT purchases_credit_check CHECK (payment_method <> 'credit' OR due_date IS NOT NULL)");
        DB::statement("ALTER TABLE purchases ADD CONSTRAINT purchases_bank_check CHECK (payment_method NOT IN ('debit','credit_card') OR bank_id IS NOT NULL)");

        Schema::create('purchase_lines', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('purchase_id')->constrained('purchases')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('qty', 18, 4);
            $table->decimal('qty_base', 18, 4);
            $table->decimal('price', 18, 4);
            $table->decimal('disc1', 5, 2)->default(0);
            $table->decimal('disc2', 5, 2)->default(0);
            $table->decimal('disc3', 5, 2)->default(0);
            $table->decimal('net', 18, 2);
            $table->decimal('cost', 18, 2);
            $table->decimal('unit_cost', 18, 4);
        });
        DB::statement('ALTER TABLE purchase_lines ADD CONSTRAINT purchase_lines_check CHECK (qty > 0 AND qty_base > 0 AND price >= 0 AND net >= 0 AND cost >= 0 AND disc1 BETWEEN 0 AND 100 AND disc2 BETWEEN 0 AND 100 AND disc3 BETWEEN 0 AND 100)');

        Schema::create('payables', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('purchase_id')->unique()->constrained('purchases')->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->date('due_date');
            $table->decimal('amount', 18, 2);
            $table->decimal('paid', 18, 2)->default(0);
            $table->decimal('returned', 18, 2)->default(0);
            $table->timestamps();
            $table->index(['company_id', 'supplier_id', 'due_date']);
        });
        DB::statement('ALTER TABLE payables ADD CONSTRAINT payables_check CHECK (amount > 0 AND paid >= 0 AND returned >= 0 AND paid + returned <= amount)');

        Schema::create('purchase_returns', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('number', 50);
            $table->date('date');
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->foreignId('purchase_id')->nullable()->constrained('purchases')->restrictOnDelete();
            $table->string('refund_method', 10);
            $table->foreignId('bank_id')->nullable()->constrained('banks')->restrictOnDelete();
            $table->decimal('total', 18, 2)->default(0);
            $table->text('memo')->nullable();
            $table->auditStamps();
            $table->unique(['company_id', 'number']);
        });
        DB::statement("ALTER TABLE purchase_returns ADD CONSTRAINT purchase_returns_method_check CHECK (refund_method IN ('cash','bank','payable'))");
        DB::statement("ALTER TABLE purchase_returns ADD CONSTRAINT purchase_returns_bank_check CHECK (refund_method <> 'bank' OR bank_id IS NOT NULL)");
        DB::statement("ALTER TABLE purchase_returns ADD CONSTRAINT purchase_returns_payable_check CHECK (refund_method <> 'payable' OR purchase_id IS NOT NULL)");

        Schema::create('purchase_return_lines', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('return_id')->constrained('purchase_returns')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('purchase_line_id')->nullable()->constrained('purchase_lines')->restrictOnDelete();
            $table->decimal('qty', 18, 4);
            $table->decimal('qty_base', 18, 4);
            $table->decimal('unit_cost', 18, 4)->default(0);
            $table->decimal('value', 18, 2)->default(0);
        });
        DB::statement('ALTER TABLE purchase_return_lines ADD CONSTRAINT purchase_return_lines_check CHECK (qty > 0 AND qty_base > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_return_lines');
        Schema::dropIfExists('purchase_returns');
        Schema::dropIfExists('payables');
        Schema::dropIfExists('purchase_lines');
        Schema::dropIfExists('purchases');
    }
};  