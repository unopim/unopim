<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('smart_import_recipes', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->char('fingerprint', 64)->index();
            $table->json('definition');
            $table->unsignedInteger('job_instances_id')->nullable();
            $table->unsignedInteger('admin_id')->nullable();
            $table->timestamps();

            $table->foreign('job_instances_id')->references('id')->on('job_instances')->nullOnDelete();
            $table->foreign('admin_id')->references('id')->on('admins')->nullOnDelete();
        });

        Schema::create('smart_import_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_id')->nullable()->constrained('smart_import_recipes')->nullOnDelete();
            $table->unsignedInteger('admin_id')->nullable();
            $table->unsignedInteger('job_track_id')->nullable();
            $table->string('file_name');
            $table->string('file_path')->nullable();
            $table->string('media_path')->nullable();
            $table->string('state', 30);
            $table->unsignedInteger('chain')->default(0);
            $table->char('fingerprint', 64)->nullable();
            $table->json('analysis')->nullable();
            $table->json('definition')->nullable();
            $table->json('totals')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->foreign('admin_id')->references('id')->on('admins')->nullOnDelete();
            $table->foreign('job_track_id')->references('id')->on('job_track')->nullOnDelete();
        });

        Schema::create('smart_import_rows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('run_id')->constrained('smart_import_runs')->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->boolean('generated')->default(false);
            $table->string('sku')->nullable();
            $table->string('sku_key')->nullable();
            $table->string('parent_sku')->nullable();
            $table->string('group_key')->nullable();
            $table->string('gtin', 20)->nullable();
            $table->string('type', 30)->default('simple');
            $table->string('scope', 100)->default('');
            $table->string('status', 20);
            $table->boolean('is_update')->default(false);
            $table->json('fields');
            $table->json('problems');
            $table->unsignedInteger('first_line')->nullable();
            $table->unsignedInteger('last_line')->nullable();

            $table->index(['run_id', 'status']);
            $table->index(['run_id', 'sku']);
            $table->index(['run_id', 'sku_key']);
            $table->index(['run_id', 'parent_sku']);
            $table->index(['run_id', 'group_key']);
            $table->index(['run_id', 'gtin']);
            $table->index(['run_id', 'first_line']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('smart_import_rows');
        Schema::dropIfExists('smart_import_runs');
        Schema::dropIfExists('smart_import_recipes');
    }
};
