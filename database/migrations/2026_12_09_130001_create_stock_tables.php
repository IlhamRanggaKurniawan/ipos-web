<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_balances', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->decimal('qty_base', 18, 4)->default(0);
            $table->timestamps();
            $table->unique(['company_id', 'item_id', 'department_id']);
        });
        DB::statement('ALTER TABLE stock_balances ADD CONSTRAINT stock_balances_qty_check CHECK (qty_base >= 0)'); // BR-06

        Schema::create('stock_layers', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->date('received_at');
            $table->decimal('qty_in', 18, 4);
            $table->decimal('qty_remaining', 18, 4);
            $table->decimal('unit_cost', 18, 4);
            $table->string('source_type', 50);
            $table->unsignedBigInteger('source_id');
            $table->timestamps();
        });
        DB::statement('ALTER TABLE stock_layers ADD CONSTRAINT stock_layers_qty_check CHECK (qty_in > 0 AND qty_remaining >= 0 AND qty_remaining <= qty_in AND unit_cost >= 0)'); // BR-06
        DB::statement('CREATE INDEX stock_layers_fifo ON stock_layers (company_id, item_id, department_id, received_at, id) WHERE qty_remaining > 0');

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->date('date');
            $table->string('direction', 3);
            $table->decimal('qty_base', 18, 4);
            $table->decimal('unit_cost', 18, 4);
            $table->decimal('value', 18, 2);
            $table->string('source_type', 50);
            $table->unsignedBigInteger('source_id');
            $table->unsignedBigInteger('source_line_id')->nullable();
            $table->foreignId('layer_id')->nullable()->constrained('stock_layers')->restrictOnDelete();
            $table->foreignId('reversal_of_id')->nullable()->constrained('stock_movements')->restrictOnDelete();
            $table->foreignId('reversed_by')->nullable()->constrained('stock_movements')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['company_id', 'item_id', 'department_id', 'date']);
            $table->index(['company_id', 'source_type', 'source_id']);
        });
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_check CHECK (direction IN ('in','out') AND qty_base > 0 AND unit_cost >= 0 AND value >= 0)");

        Schema::create('stock_consumptions', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('movement_id')->constrained('stock_movements')->restrictOnDelete();
            $table->foreignId('layer_id')->constrained('stock_layers')->restrictOnDelete();
            $table->decimal('qty_base', 18, 4);
            $table->decimal('unit_cost', 18, 4);
            $table->decimal('value', 18, 2);
            $table->index(['movement_id']);
        });
        DB::statement('ALTER TABLE stock_consumptions ADD CONSTRAINT stock_consumptions_check CHECK (qty_base > 0 AND value >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_consumptions');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_layers');
        Schema::dropIfExists('stock_balances');
    }
};