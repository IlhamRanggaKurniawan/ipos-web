<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('code', 50);
            $table->string('name', 200);
            $table->string('type', 20)->default('goods');
            $table->foreignId('category_id')->nullable()->constrained('item_categories')->restrictOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained('brands')->restrictOnDelete();
            $table->foreignId('base_unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('cost_price', 18, 2)->default(0);
            $table->string('sell_status', 20)->default('active');
            $table->string('price_mode', 20)->default('single');
            $table->decimal('disc1', 5, 2)->default(0);
            $table->decimal('disc2', 5, 2)->default(0);
            $table->decimal('disc3', 5, 2)->default(0);
            $table->decimal('min_stock', 18, 4)->default(0);
            $table->boolean('track_serial')->default(false);
            $table->string('image_path')->nullable();
            $table->auditStamps();
        });
        DB::statement('CREATE UNIQUE INDEX items_company_code_unique ON items (company_id, code) WHERE deleted_at IS NULL');
        DB::statement("ALTER TABLE items ADD CONSTRAINT items_type_check CHECK (type IN ('goods','service','non_inventory','assembly'))");
        DB::statement("ALTER TABLE items ADD CONSTRAINT items_sell_status_check CHECK (sell_status IN ('active','inactive'))");
        DB::statement("ALTER TABLE items ADD CONSTRAINT items_price_mode_check CHECK (price_mode IN ('single','unit','qty_tier','level'))");
        DB::statement('ALTER TABLE items ADD CONSTRAINT items_disc_check CHECK (disc1 BETWEEN 0 AND 100 AND disc2 BETWEEN 0 AND 100 AND disc3 BETWEEN 0 AND 100)');
        DB::statement('ALTER TABLE items ADD CONSTRAINT items_amount_check CHECK (cost_price >= 0 AND min_stock >= 0)');

        Schema::create('item_units', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('conversion', 18, 4)->default(1);
            $table->string('barcode', 100)->nullable();
            $table->decimal('cost_price', 18, 2)->nullable();
            $table->decimal('sell_price', 18, 2)->nullable();
            $table->timestamps();
            $table->unique(['item_id', 'unit_id']);
        });
        DB::statement('CREATE UNIQUE INDEX item_units_company_barcode_unique ON item_units (company_id, barcode) WHERE barcode IS NOT NULL');
        DB::statement('ALTER TABLE item_units ADD CONSTRAINT item_units_conversion_check CHECK (conversion > 0)');

        Schema::create('item_price_tiers', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('up_to_qty', 18, 4)->nullable(); // null = "ke atas"
            $table->decimal('price', 18, 2);
            $table->timestamps();
            $table->index(['item_id', 'unit_id']);
        });
        DB::statement('ALTER TABLE item_price_tiers ADD CONSTRAINT item_price_tiers_check CHECK (price >= 0 AND (up_to_qty IS NULL OR up_to_qty > 0))');

        Schema::create('item_level_prices', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->unsignedSmallInteger('level');
            $table->decimal('price', 18, 2);
            $table->timestamps();
            $table->unique(['item_id', 'unit_id', 'level']);
        });
        DB::statement('ALTER TABLE item_level_prices ADD CONSTRAINT item_level_prices_check CHECK (level >= 1 AND price >= 0)');

        Schema::create('item_assembly_components', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('assembly_item_id')->constrained('items')->cascadeOnDelete();
            $table->foreignId('component_item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('qty', 18, 4);
            $table->timestamps();
            $table->unique(['assembly_item_id', 'component_item_id']);
        });
        DB::statement('ALTER TABLE item_assembly_components ADD CONSTRAINT item_assembly_components_check CHECK (qty > 0 AND assembly_item_id <> component_item_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('item_assembly_components');
        Schema::dropIfExists('item_level_prices');
        Schema::dropIfExists('item_price_tiers');
        Schema::dropIfExists('item_units');
        Schema::dropIfExists('items');
    }
};