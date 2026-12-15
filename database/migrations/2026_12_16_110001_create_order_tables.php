<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['sale' => ['customers', 'customer_id'], 'purchase' => ['suppliers', 'supplier_id']] as $kind => [$partyTable, $partyFk]) {
            Schema::create("{$kind}_orders", function (Blueprint $table) use ($partyTable, $partyFk) {
                $table->id();
                $table->tenant();
                $table->string('number', 50);
                $table->date('date');
                $table->foreignId($partyFk)->constrained($partyTable)->restrictOnDelete();
                $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
                $table->decimal('subtotal', 18, 2);
                $table->decimal('discount', 18, 2)->default(0);
                $table->decimal('total', 18, 2);
                $table->string('status', 10)->default('open');
                $table->text('memo')->nullable();
                $table->auditStamps();
                $table->unique(['company_id', 'number']);
                $table->index(['company_id', 'status']);
            });
            DB::statement("ALTER TABLE {$kind}_orders ADD CONSTRAINT {$kind}_orders_check CHECK (status IN ('open','invoiced') AND subtotal >= 0 AND discount >= 0 AND total >= 0)");

            Schema::create("{$kind}_order_lines", function (Blueprint $table) use ($kind) {
                $table->id();
                $table->tenant();
                $table->foreignId('order_id')->constrained("{$kind}_orders")->cascadeOnDelete();
                $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
                $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
                $table->decimal('qty', 18, 4);
                $table->decimal('price', 18, 4);
                $table->decimal('disc1', 5, 2)->default(0);
                $table->decimal('disc2', 5, 2)->default(0);
                $table->decimal('disc3', 5, 2)->default(0);
                $table->decimal('line_discount', 18, 2)->default(0);
                $table->decimal('net', 18, 2);
            });
            DB::statement("ALTER TABLE {$kind}_order_lines ADD CONSTRAINT {$kind}_order_lines_check CHECK (qty > 0 AND price >= 0 AND net >= 0)");

            // BR-09: DP = uang muka; dijurnal saat dicatat, dipakai (mengurangi tagihan) saat pesanan menjadi faktur.
            Schema::create("{$kind}_order_deposits", function (Blueprint $table) use ($kind) {
                $table->id();
                $table->tenant();
                $table->foreignId('order_id')->constrained("{$kind}_orders")->cascadeOnDelete();
                $table->date('date');
                $table->string('method', 12);
                $table->foreignId('bank_id')->nullable()->constrained('banks')->restrictOnDelete();
                $table->decimal('amount', 18, 2);
            });
            DB::statement("ALTER TABLE {$kind}_order_deposits ADD CONSTRAINT {$kind}_order_deposits_check CHECK (method IN ('cash','debit','credit_card') AND amount > 0 AND (method = 'cash' OR bank_id IS NOT NULL))");
        }

        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('order_id')->nullable()->constrained('sale_orders')->restrictOnDelete();
            $table->decimal('deposit_applied', 18, 2)->default(0);
        });
        Schema::table('purchases', function (Blueprint $table) {
            $table->foreignId('order_id')->nullable()->constrained('purchase_orders')->restrictOnDelete();
            $table->decimal('deposit_applied', 18, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('purchases', fn (Blueprint $t) => $t->dropConstrainedForeignId('order_id'));
        Schema::table('purchases', fn (Blueprint $t) => $t->dropColumn('deposit_applied'));
        Schema::table('sales', fn (Blueprint $t) => $t->dropConstrainedForeignId('order_id'));
        Schema::table('sales', fn (Blueprint $t) => $t->dropColumn('deposit_applied'));

        foreach (['purchase', 'sale'] as $kind) {
            Schema::dropIfExists("{$kind}_order_deposits");
            Schema::dropIfExists("{$kind}_order_lines");
            Schema::dropIfExists("{$kind}_orders");
        }
    }
};
