<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agent write calls held for the admin's approval, and the audit columns that
     * tie every agent changeset back to its tool, conversation and proposal.
     */
    public function up(): void
    {
        Schema::create('ai_agent_proposals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedInteger('user_id');
            $table->string('conversation_id', 64)->nullable();
            $table->string('tool', 100);
            $table->json('arguments');
            $table->json('context');
            $table->enum('status', ['pending', 'applying', 'applied', 'rejected', 'failed', 'expired'])->default('pending');
            $table->json('result')->nullable();
            $table->unsignedBigInteger('changeset_id')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index('created_at');
            $table->foreign('user_id')->references('id')->on('admins')->cascadeOnDelete();
        });

        Schema::table('ai_agent_changesets', function (Blueprint $table): void {
            $table->string('source', 32)->nullable()->after('user_id');
            $table->string('tool', 100)->nullable()->after('source');
            $table->string('conversation_id', 64)->nullable()->after('tool');
            $table->uuid('proposal_id')->nullable()->after('conversation_id');
        });
    }

    /**
     * Drop the proposals table and the changeset audit columns.
     */
    public function down(): void
    {
        Schema::table('ai_agent_changesets', function (Blueprint $table): void {
            $table->dropColumn(['source', 'tool', 'conversation_id', 'proposal_id']);
        });

        Schema::dropIfExists('ai_agent_proposals');
    }
};
