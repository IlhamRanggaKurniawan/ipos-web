<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('code', 30);
            $table->string('name', 150);
            $table->text('address')->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('email', 150)->nullable();
            $table->boolean('is_active')->default(true);
            $table->auditStamps();
        });
        DB::statement('CREATE UNIQUE INDEX suppliers_company_code_unique ON suppliers (company_id, code) WHERE deleted_at IS NULL');

        Schema::create('customer_groups', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('name', 100);
            $table->unsignedSmallInteger('level')->default(1);
            $table->string('point_mode', 20)->default('none');
            $table->decimal('point_per_amount', 18, 2)->default(0);
            $table->decimal('point_value', 18, 2)->default(0);
            $table->auditStamps();
        });
        DB::statement('CREATE UNIQUE INDEX customer_groups_company_name_unique ON customer_groups (company_id, name) WHERE deleted_at IS NULL');
        DB::statement('ALTER TABLE customer_groups ADD CONSTRAINT customer_groups_level_check CHECK (level >= 1)');
        DB::statement("ALTER TABLE customer_groups ADD CONSTRAINT customer_groups_point_mode_check CHECK (point_mode IN ('none','exchange','discount'))");

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('code', 30);
            $table->string('name', 150);
            $table->foreignId('group_id')->constrained('customer_groups')->restrictOnDelete();
            $table->text('address')->nullable();
            $table->string('phone', 50)->nullable();
            $table->decimal('credit_limit', 18, 2)->default(0);
            $table->string('region', 100)->nullable();
            $table->boolean('is_active')->default(true);
            $table->auditStamps();
        });
        DB::statement('CREATE UNIQUE INDEX customers_company_code_unique ON customers (company_id, code) WHERE deleted_at IS NULL');

        Schema::create('salespersons', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('code', 30);
            $table->string('name', 100);
            $table->string('phone', 50)->nullable();
            $table->decimal('commission_pct', 5, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->auditStamps();
        });
        DB::statement('CREATE UNIQUE INDEX salespersons_company_code_unique ON salespersons (company_id, code) WHERE deleted_at IS NULL');
        DB::statement('ALTER TABLE salespersons ADD CONSTRAINT salespersons_commission_check CHECK (commission_pct BETWEEN 0 AND 100)');
    }

    public function down(): void
    {
        Schema::dropIfExists('salespersons');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('customer_groups');
        Schema::dropIfExists('suppliers');
    }
};