<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('smart_import_runs', function (Blueprint $table): void {
            $table->timestamp('importing_since')->nullable()->after('state');
            $table->index(['state', 'importing_since']);
        });
    }

    public function down(): void
    {
        Schema::table('smart_import_runs', function (Blueprint $table): void {
            $table->dropIndex(['state', 'importing_since']);
            $table->dropColumn('importing_since');
        });
    }
};
