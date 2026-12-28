<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('smart_import_runs', function (Blueprint $table): void {
            $table->timestamp('staged_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('smart_import_runs', function (Blueprint $table): void {
            $table->dropColumn('staged_at');
        });
    }
};
