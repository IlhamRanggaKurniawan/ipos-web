<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('item_serials', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->string('serial', 100);
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->string('status', 10)->default('in_stock');
            $table->timestamps();
            $table->index(['company_id', 'item_id', 'department_id', 'status']);
        });
        DB::statement("ALTER TABLE item_serials ADD CONSTRAINT item_serials_status_check CHECK (status IN ('in_stock','sold','returned'))");
        DB::statement('CREATE UNIQUE INDEX item_serials_company_item_serial_unique ON item_serials (company_id, item_id, lower(serial))');

        Schema::create('item_serial_events', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->foreignId('serial_id')->constrained('item_serials')->cascadeOnDelete();
            $table->string('type', 12);
            $table->string('source_type', 30);
            $table->unsignedBigInteger('source_id');
            $table->unsignedBigInteger('line_id')->nullable();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['company_id', 'source_type', 'source_id']);
        });
        DB::statement("ALTER TABLE item_serial_events ADD CONSTRAINT item_serial_events_type_check CHECK (type IN ('receive','issue','return_in','return_out'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('item_serial_events');
        Schema::dropIfExists('item_serials');
    }
};
