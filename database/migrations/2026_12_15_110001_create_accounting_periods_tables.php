<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_periods', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->unsignedSmallInteger('year');
            $table->unsignedSmallInteger('month');
            $table->date('period_end');
            $table->boolean('year_closed')->default(false);
            $table->foreignId('closing_journal_id')->nullable()->constrained('journals')->restrictOnDelete();
            $table->timestamp('closed_at');
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unique(['company_id', 'year', 'month']);
            $table->index(['company_id', 'period_end']);
        });
        DB::statement('ALTER TABLE accounting_periods ADD CONSTRAINT accounting_periods_check CHECK (month BETWEEN 1 AND 12 AND (NOT year_closed OR month = 12))');

        // Saldo akhir kumulatif per akun (debit - kredit) pada akhir periode; menjadi saldo awal periode berikutnya.
        Schema::create('period_balances', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('period_id')->constrained('accounting_periods')->cascadeOnDelete();
            $table->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $table->decimal('balance', 18, 2);
            $table->unique(['period_id', 'account_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('period_balances');
        Schema::dropIfExists('accounting_periods');
    }
};
