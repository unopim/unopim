<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deleted_attribute_option_values', function (Blueprint $table): void {
            $table->unsignedInteger('option_id')->primary();
            $table->unsignedInteger('attribute_id');
            $table->string('code');
            $table->index(['attribute_id', 'code'], 'deleted_attribute_option_values_attribute_code_idx');
            $table->foreign('attribute_id', 'deleted_attribute_option_values_attribute_fk')
                ->references('id')->on('attributes')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deleted_attribute_option_values');
    }
};
