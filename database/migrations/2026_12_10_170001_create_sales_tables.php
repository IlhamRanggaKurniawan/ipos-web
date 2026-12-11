<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('number', 50);
            $table->date('date');
            $table->string('source', 12)->default('back_office');
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->decimal('gross_total', 18, 2)->default(0);
            $table->decimal('subtotal', 18, 2)->default(0);
            $table->decimal('discount', 18, 2)->default(0);
            $table->decimal('total', 18, 2)->default(0);
            $table->decimal('cogs_total', 18, 2)->default(0);
            $table->date('due_date')->nullable();
            $table->text('memo')->nullable();
            $table->auditStamps();
            $table->unique(['company_id', 'number']);
            $table->index(['company_id', 'customer_id', 'date']);
        });
        DB::statement("ALTER TABLE sales ADD CONSTRAINT sales_source_check CHECK (source IN ('back_office','pos'))");
        DB::statement('ALTER TABLE sales ADD CONSTRAINT sales_amount_check CHECK (gross_total >= 0 AND subtotal >= 0 AND discount >= 0 AND total >= 0 AND cogs_total >= 0)');

        Schema::create('sale_lines', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('qty', 18, 4);
            $table->decimal('qty_base', 18, 4);
            $table->decimal('price', 18, 4);
            $table->decimal('disc1', 5, 2)->default(0);
            $table->decimal('disc2', 5, 2)->default(0);
            $table->decimal('disc3', 5, 2)->default(0);
            $table->decimal('line_discount', 18, 2)->default(0);
            $table->decimal('gross', 18, 2);
            $table->decimal('net', 18, 2);
            $table->decimal('total', 18, 2);
            $table->decimal('cogs', 18, 2)->default(0);
        });
        DB::statement('ALTER TABLE sale_lines ADD CONSTRAINT sale_lines_check CHECK (qty > 0 AND qty_base > 0 AND price >= 0 AND line_discount >= 0 AND gross >= 0 AND net >= 0 AND total >= 0 AND cogs >= 0 AND disc1 BETWEEN 0 AND 100 AND disc2 BETWEEN 0 AND 100 AND disc3 BETWEEN 0 AND 100)');

        Schema::create('sale_payments', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('sale_id')->constrained('sales')->cascadeOnDelete();
            $table->string('method', 12);
            $table->foreignId('bank_id')->nullable()->constrained('banks')->restrictOnDelete();
            $table->decimal('amount', 18, 2);
        });
        DB::statement("ALTER TABLE sale_payments ADD CONSTRAINT sale_payments_check CHECK (method IN ('cash','credit','debit','credit_card') AND amount > 0 AND (method NOT IN ('debit','credit_card') OR bank_id IS NOT NULL))");

        Schema::create('receivables', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('sale_id')->unique()->constrained('sales')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->date('due_date');
            $table->decimal('amount', 18, 2);
            $table->decimal('paid', 18, 2)->default(0);
            $table->decimal('returned', 18, 2)->default(0);
            $table->timestamps();
            $table->index(['company_id', 'customer_id', 'due_date']);
        });
        DB::statement('ALTER TABLE receivables ADD CONSTRAINT receivables_check CHECK (amount > 0 AND paid >= 0 AND returned >= 0 AND paid + returned <= amount)');
    }

    public function down(): void
    {
        Schema::dropIfExists('receivables');
        Schema::dropIfExists('sale_payments');
        Schema::dropIfExists('sale_lines');
        Schema::dropIfExists('sales');
    }
};