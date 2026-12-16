<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('smart_import_feed_claims', function (Blueprint $table): void {
            $table->string('feed', 100)->primary();
        });

        Schema::table('smart_import_runs', function (Blueprint $table): void {
            $table->index(['feed', 'feed_version']);
        });
    }

    public function down(): void
    {
        Schema::table('smart_import_runs', function (Blueprint $table): void {
            $table->dropIndex(['feed', 'feed_version']);
        });

        Schema::dropIfExists('smart_import_feed_claims');
    }
};
