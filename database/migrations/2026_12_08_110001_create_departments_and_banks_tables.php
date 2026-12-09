<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('code', 20);
            $table->string('name', 100);
            $table->boolean('is_store')->default(true);
            $table->auditStamps();
        });
        DB::statement('CREATE UNIQUE INDEX departments_company_code_unique ON departments (company_id, code) WHERE deleted_at IS NULL');

        Schema::create('banks', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('name', 100);
            $table->string('account_no', 50)->nullable();
            $table->unsignedBigInteger('account_id')->nullable(); // FK ke accounts ditambah di Tahap 3
            $table->auditStamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('banks');
        Schema::dropIfExists('departments');
    }
};