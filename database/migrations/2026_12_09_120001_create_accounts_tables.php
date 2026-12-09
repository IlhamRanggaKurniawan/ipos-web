<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('code', 20);
            $table->string('name', 150);
            $table->string('type', 20);
            $table->string('normal_balance', 10);
            $table->foreignId('parent_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->boolean('is_cash')->default(false);
            $table->boolean('is_system')->default(false);
            $table->auditStamps();
        });
        DB::statement('CREATE UNIQUE INDEX accounts_company_code_unique ON accounts (company_id, code) WHERE deleted_at IS NULL');
        DB::statement("ALTER TABLE accounts ADD CONSTRAINT accounts_type_check CHECK (type IN ('asset','liability','equity','revenue','cogs','expense'))");
        DB::statement("ALTER TABLE accounts ADD CONSTRAINT accounts_normal_balance_check CHECK (normal_balance IN ('debit','credit'))");

        Schema::create('account_settings', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('key', 50);
            $table->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'key']);
        });

        Schema::table('banks', function (Blueprint $table) {
            $table->foreign('account_id')->references('id')->on('accounts')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('banks', function (Blueprint $table) {
            $table->dropForeign(['account_id']);
        });
        Schema::dropIfExists('account_settings');
        Schema::dropIfExists('accounts');
    }
};
