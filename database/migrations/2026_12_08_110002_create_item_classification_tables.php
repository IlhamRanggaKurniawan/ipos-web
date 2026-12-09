<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([['item_categories', 100], ['brands', 100], ['units', 50]] as [$name, $length]) {
            Schema::create($name, function (Blueprint $table) use ($length) {
                $table->id();
                $table->tenant();
                $table->string('name', $length);
                $table->auditStamps();
            });
            DB::statement("CREATE UNIQUE INDEX {$name}_company_name_unique ON {$name} (company_id, name) WHERE deleted_at IS NULL");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('units');
        Schema::dropIfExists('brands');
        Schema::dropIfExists('item_categories');
    }
};