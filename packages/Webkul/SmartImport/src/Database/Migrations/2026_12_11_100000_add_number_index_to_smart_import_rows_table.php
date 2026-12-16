<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('smart_import_rows', function (Blueprint $table): void {
            $table->index(['run_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::table('smart_import_rows', function (Blueprint $table): void {
            $table->dropIndex(['run_id', 'number']);
        });
    }
};
