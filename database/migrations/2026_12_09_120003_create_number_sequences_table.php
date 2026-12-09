<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('number_sequences', function (Blueprint $table) {
            $table->id();
            $table->tenant();
            $table->string('doc_type', 30);
            $table->foreignId('department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->string('format', 100);
            $table->unsignedSmallInteger('digits')->default(5);
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX number_sequences_unique ON number_sequences (company_id, doc_type, COALESCE(department_id, 0))');
        DB::statement('ALTER TABLE number_sequences ADD CONSTRAINT number_sequences_check CHECK (digits BETWEEN 1 AND 12 AND last_number >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('number_sequences');
    }
};