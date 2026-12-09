<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opening_stocks', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->decimal('qty', 18, 4);
            $table->decimal('unit_cost', 18, 4);
            $table->date('as_of');
            $table->auditStamps();
        });
        DB::statement('CREATE UNIQUE INDEX opening_stocks_unique ON opening_stocks (company_id, item_id, department_id) WHERE deleted_at IS NULL');
        DB::statement('ALTER TABLE opening_stocks ADD CONSTRAINT opening_stocks_check CHECK (qty > 0 AND unit_cost >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('opening_stocks');
    }
};