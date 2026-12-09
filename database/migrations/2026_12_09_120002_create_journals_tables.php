<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journals', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('number', 50);
            $table->date('date');
            $table->string('source_type', 50)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->text('memo')->nullable();
            $table->boolean('is_manual')->default(false);
            $table->foreignId('reversed_by')->nullable()->constrained('journals')->restrictOnDelete();
            $table->foreignId('reversal_of_id')->nullable()->constrained('journals')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'number']);
            $table->index(['company_id', 'date']);
            $table->index(['company_id', 'source_type', 'source_id']);
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('journal_id')->constrained('journals')->restrictOnDelete();
            $table->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $table->decimal('debit', 18, 2)->default(0);
            $table->decimal('credit', 18, 2)->default(0);
            $table->string('memo')->nullable();
            $table->index(['company_id', 'account_id']);
        });
        DB::statement('ALTER TABLE journal_lines ADD CONSTRAINT journal_lines_amount_check CHECK (debit >= 0 AND credit >= 0 AND (debit = 0 OR credit = 0) AND (debit + credit) > 0)');

        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION journal_lines_check_balance() RETURNS trigger AS $$
DECLARE
    jid bigint;
BEGIN
    IF TG_OP = 'DELETE' THEN
        jid := OLD.journal_id;
    ELSE
        jid := NEW.journal_id;
    END IF;

    IF (SELECT COALESCE(SUM(debit), 0) <> COALESCE(SUM(credit), 0) FROM journal_lines WHERE journal_id = jid) THEN
        RAISE EXCEPTION 'Jurnal % tidak seimbang (debit <> kredit)', jid;
    END IF;

    RETURN NULL;
END;
$$ LANGUAGE plpgsql;
SQL);

        DB::unprepared(<<<'SQL'
CREATE CONSTRAINT TRIGGER journal_lines_balanced
AFTER INSERT OR UPDATE OR DELETE ON journal_lines
DEFERRABLE INITIALLY DEFERRED
FOR EACH ROW EXECUTE FUNCTION journal_lines_check_balance();
SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS journal_lines_balanced ON journal_lines');
        DB::unprepared('DROP FUNCTION IF EXISTS journal_lines_check_balance()');
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journals');
    }
};
