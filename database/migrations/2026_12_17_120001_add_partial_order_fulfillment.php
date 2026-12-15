<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['sale', 'purchase'] as $kind) {
            Schema::table("{$kind}_order_lines", fn (Blueprint $t) => $t->decimal('qty_done', 18, 4)->default(0));
            Schema::table("{$kind}_orders", fn (Blueprint $t) => $t->decimal('deposit_used', 18, 2)->default(0));
            Schema::table("{$kind}_lines", fn (Blueprint $t) => $t->foreignId('order_line_id')->nullable()->constrained("{$kind}_order_lines")->restrictOnDelete());

            DB::statement("ALTER TABLE {$kind}_orders DROP CONSTRAINT {$kind}_orders_check");
            DB::statement("ALTER TABLE {$kind}_orders ADD CONSTRAINT {$kind}_orders_check CHECK (status IN ('open','partial','invoiced') AND subtotal >= 0 AND discount >= 0 AND total >= 0 AND deposit_used >= 0)");
            DB::statement("ALTER TABLE {$kind}_order_lines ADD CONSTRAINT {$kind}_order_lines_done_check CHECK (qty_done >= 0 AND qty_done <= qty)");
        }
    }

    public function down(): void
    {
        foreach (['sale', 'purchase'] as $kind) {
            Schema::table("{$kind}_lines", fn (Blueprint $t) => $t->dropConstrainedForeignId('order_line_id'));
            DB::statement("ALTER TABLE {$kind}_order_lines DROP CONSTRAINT {$kind}_order_lines_done_check");
            DB::statement("UPDATE {$kind}_orders SET status = 'open' WHERE status = 'partial'");
            DB::statement("ALTER TABLE {$kind}_orders DROP CONSTRAINT {$kind}_orders_check");
            DB::statement("ALTER TABLE {$kind}_orders ADD CONSTRAINT {$kind}_orders_check CHECK (status IN ('open','invoiced') AND subtotal >= 0 AND discount >= 0 AND total >= 0)");
            Schema::table("{$kind}_orders", fn (Blueprint $t) => $t->dropColumn('deposit_used'));
            Schema::table("{$kind}_order_lines", fn (Blueprint $t) => $t->dropColumn('qty_done'));
        }
    }
};
