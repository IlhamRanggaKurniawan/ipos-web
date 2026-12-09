<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_adjustments', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('number', 50);
            $table->date('date');
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->string('type', 3);
            $table->text('memo')->nullable();
            $table->auditStamps();
            $table->unique(['company_id', 'number']);
        });
        DB::statement("ALTER TABLE stock_adjustments ADD CONSTRAINT stock_adjustments_type_check CHECK (type IN ('in','out'))");

        Schema::create('stock_adjustment_lines', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('adjustment_id')->constrained('stock_adjustments')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('qty', 18, 4);
            $table->decimal('qty_base', 18, 4);
            $table->decimal('unit_cost', 18, 4)->default(0);
            $table->decimal('value', 18, 2)->default(0);
        });
        DB::statement('ALTER TABLE stock_adjustment_lines ADD CONSTRAINT stock_adjustment_lines_check CHECK (qty > 0 AND qty_base > 0)');

        Schema::create('stock_opnames', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('number', 50);
            $table->date('date');
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->text('memo')->nullable();
            $table->auditStamps();
            $table->unique(['company_id', 'number']);
        });

        Schema::create('stock_opname_lines', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('opname_id')->constrained('stock_opnames')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('qty_input', 18, 4);
            $table->decimal('system_qty', 18, 4);
            $table->decimal('physical_qty', 18, 4);
            $table->decimal('diff', 18, 4);
            $table->decimal('unit_cost', 18, 4)->default(0);
            $table->decimal('value', 18, 2)->default(0);
        });
        DB::statement('ALTER TABLE stock_opname_lines ADD CONSTRAINT stock_opname_lines_check CHECK (qty_input >= 0 AND physical_qty >= 0)');

        Schema::create('stock_transfers', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('number', 50);
            $table->date('date');
            $table->foreignId('from_department_id')->constrained('departments')->restrictOnDelete();
            $table->foreignId('to_department_id')->constrained('departments')->restrictOnDelete();
            $table->text('memo')->nullable();
            $table->auditStamps();
            $table->unique(['company_id', 'number']);
        });
        DB::statement('ALTER TABLE stock_transfers ADD CONSTRAINT stock_transfers_check CHECK (from_department_id <> to_department_id)');

        Schema::create('stock_transfer_lines', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('transfer_id')->constrained('stock_transfers')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('qty', 18, 4);
            $table->decimal('qty_base', 18, 4);
            $table->decimal('value', 18, 2)->default(0);
        });
        DB::statement('ALTER TABLE stock_transfer_lines ADD CONSTRAINT stock_transfer_lines_check CHECK (qty > 0 AND qty_base > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_transfer_lines');
        Schema::dropIfExists('stock_transfers');
        Schema::dropIfExists('stock_opname_lines');
        Schema::dropIfExists('stock_opnames');
        Schema::dropIfExists('stock_adjustment_lines');
        Schema::dropIfExists('stock_adjustments');
    }
};