<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_transactions', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('number', 50);
            $table->date('date');
            $table->string('type', 8);
            $table->foreignId('account_from')->constrained('accounts')->restrictOnDelete(); // dikredit
            $table->foreignId('account_to')->constrained('accounts')->restrictOnDelete();   // didebit
            $table->decimal('amount', 18, 2);
            $table->text('memo')->nullable();
            $table->auditStamps();
            $table->unique(['company_id', 'number']);
            $table->index(['company_id', 'date']);
        });
        DB::statement("ALTER TABLE cash_transactions ADD CONSTRAINT cash_transactions_check CHECK (type IN ('in','out','transfer') AND amount > 0 AND account_from <> account_to)");
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_transactions');
    }
};