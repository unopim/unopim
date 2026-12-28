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
        Schema::create('product_rendered_values', function (Blueprint $table): void {
            $table->id();

            $table->unsignedInteger('product_id');
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();

            $table->unsignedInteger('channel_id');
            $table->foreign('channel_id')->references('id')->on('channels')->cascadeOnDelete();

            $table->unsignedInteger('locale_id');
            $table->foreign('locale_id')->references('id')->on('locales')->cascadeOnDelete();

            $table->json('values');

            $table->timestamp('stale_since')->nullable()->index();

            $table->unique(['product_id', 'channel_id', 'locale_id'], 'product_rendered_values_scope_unique');

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_rendered_values');
    }
};
