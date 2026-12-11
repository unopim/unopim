<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('smart_import_runs', function (Blueprint $table): void {
            $table->string('feed', 100)->nullable()->after('admin_id');
            $table->string('feed_version', 64)->nullable()->after('feed');
            $table->index(['feed', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table('smart_import_runs', function (Blueprint $table): void {
            $table->dropIndex(['feed', 'id']);
            $table->dropColumn(['feed', 'feed_version']);
        });
    }
};
