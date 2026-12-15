<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Saldo awal akun (selain akun kendali piutang/hutang/persediaan dan akun modal awal).
        Schema::create('opening_balances', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $table->decimal('debit', 18, 2)->default(0);
            $table->decimal('credit', 18, 2)->default(0);
            $table->date('as_of');
            $table->auditStamps();
        });
        DB::statement('CREATE UNIQUE INDEX opening_balances_unique ON opening_balances (company_id, account_id) WHERE deleted_at IS NULL');
        DB::statement('ALTER TABLE opening_balances ADD CONSTRAINT opening_balances_check CHECK (debit >= 0 AND credit >= 0 AND (debit > 0) <> (credit > 0))');

        // Hutang/piutang awal per supplier/pelanggan; menjadi baris payables/receivables tanpa dokumen pembelian/penjualan.
        foreach (['opening_payables' => 'suppliers', 'opening_receivables' => 'customers'] as $name => $party) {
            Schema::create($name, function (Blueprint $table) use ($party) {
                $table->id();
                $table->tenant();
                $table->string('number', 50);
                $table->date('date');
                $table->date('due_date');
                $table->foreignId(rtrim($party, 's') === 'supplier' ? 'supplier_id' : 'customer_id')->constrained($party)->restrictOnDelete();
                $table->string('reference', 100)->nullable();
                $table->decimal('amount', 18, 2);
                $table->text('memo')->nullable();
                $table->auditStamps();
                $table->unique(['company_id', 'number']);
            });
            DB::statement("ALTER TABLE {$name} ADD CONSTRAINT {$name}_check CHECK (amount > 0 AND due_date >= date)");
        }

        Schema::table('payables', function (Blueprint $table) {
            $table->foreignId('opening_payable_id')->nullable()->unique()->constrained('opening_payables')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE payables ALTER COLUMN purchase_id DROP NOT NULL');
        DB::statement('ALTER TABLE payables ADD CONSTRAINT payables_source_check CHECK ((purchase_id IS NULL) <> (opening_payable_id IS NULL))');

        Schema::table('receivables', function (Blueprint $table) {
            $table->foreignId('opening_receivable_id')->nullable()->unique()->constrained('opening_receivables')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE receivables ALTER COLUMN sale_id DROP NOT NULL');
        DB::statement('ALTER TABLE receivables ADD CONSTRAINT receivables_source_check CHECK ((sale_id IS NULL) <> (opening_receivable_id IS NULL))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE receivables DROP CONSTRAINT receivables_source_check');
        DB::statement('DELETE FROM receivables WHERE sale_id IS NULL');
        Schema::table('receivables', fn (Blueprint $t) => $t->dropConstrainedForeignId('opening_receivable_id'));
        DB::statement('ALTER TABLE receivables ALTER COLUMN sale_id SET NOT NULL');

        DB::statement('ALTER TABLE payables DROP CONSTRAINT payables_source_check');
        DB::statement('DELETE FROM payables WHERE purchase_id IS NULL');
        Schema::table('payables', fn (Blueprint $t) => $t->dropConstrainedForeignId('opening_payable_id'));
        DB::statement('ALTER TABLE payables ALTER COLUMN purchase_id SET NOT NULL');

        Schema::dropIfExists('opening_receivables');
        Schema::dropIfExists('opening_payables');
        Schema::dropIfExists('opening_balances');
    }
};
