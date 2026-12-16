<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('attribute_families', function (Blueprint $table): void {
            $table->unsignedInteger('title_attribute_id')->nullable();
            $table->unsignedInteger('image_attribute_id')->nullable();

            $table->foreign('title_attribute_id')->references('id')->on('attributes')->nullOnDelete();
            $table->foreign('image_attribute_id')->references('id')->on('attributes')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('attribute_families', function (Blueprint $table): void {
            $table->dropForeign(['title_attribute_id']);
            $table->dropForeign(['image_attribute_id']);
            $table->dropColumn(['title_attribute_id', 'image_attribute_id']);
        });
    }
};
