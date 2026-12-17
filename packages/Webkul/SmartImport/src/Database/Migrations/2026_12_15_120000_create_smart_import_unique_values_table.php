<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('smart_import_unique_values', function (Blueprint $table): void {
            $table->foreignId('run_id')->constrained('smart_import_runs')->cascadeOnDelete();
            $table->char('value_hash', 64);
            $table->string('sku');
            $table->primary(['run_id', 'value_hash', 'sku'], 'smart_import_unique_values_pk');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('smart_import_unique_values');
    }
};
