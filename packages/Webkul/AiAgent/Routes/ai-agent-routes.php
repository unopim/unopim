<?php

use Illuminate\Support\Facades\Route;
use Webkul\AiAgent\Http\Controllers\AgentController;
use Webkul\AiAgent\Http\Controllers\ChangesetController;
use Webkul\AiAgent\Http\Controllers\ChatController;
use Webkul\AiAgent\Http\Controllers\ConversationController;
use Webkul\AiAgent\Http\Controllers\CredentialController;
use Webkul\AiAgent\Http\Controllers\DashboardController;
use Webkul\AiAgent\Http\Controllers\ExecutionController;
use Webkul\AiAgent\Http\Controllers\ExportController;
use Webkul\AiAgent\Http\Controllers\GenerateController;
use Webkul\AiAgent\Http\Controllers\ProposalController;

// Route middleware: ['admin'] only — NOT ['web', 'admin']
Route::group(['middleware' => ['admin'], 'prefix' => config('app.admin_url')], function (): void {

    Route::prefix('ai-agent')->name('ai-agent.')->group(function (): void {

        // ── AI Settings (redirects to Magic AI configuration) ─
        Route::get('settings', fn () => to_route('admin.configuration.edit', ['general', 'magic_ai']))
            ->name('settings');

        // ── Agents ───────────────────────────────────────────
        Route::get('agents', [AgentController::class, 'index'])
            ->name('agents.index');

        Route::get('agents/create', [AgentController::class, 'create'])
            ->name('agents.create');

        Route::post('agents', [AgentController::class, 'store'])
            ->name('agents.store');

        Route::get('agents/get', [AgentController::class, 'get'])
            ->name('agents.get');

        Route::get('agents/{id}/edit', [AgentController::class, 'edit'])
            ->name('agents.edit')
            ->whereNumber('id');

        Route::put('agents/{id}', [AgentController::class, 'update'])
            ->name('agents.update')
            ->whereNumber('id');

        Route::delete('agents/{id}', [AgentController::class, 'destroy'])
            ->name('agents.destroy')
            ->whereNumber('id');

        Route::get('credentials', [CredentialController::class, 'index'])
            ->name('credentials.index');

        Route::get('credentials/create', [CredentialController::class, 'create'])
            ->name('credentials.create');

        Route::post('credentials', [CredentialController::class, 'store'])
            ->name('credentials.store');

        Route::get('credentials/{id}/edit', [CredentialController::class, 'edit'])
            ->name('credentials.edit')
            ->whereNumber('id');

        Route::put('credentials/{id}', [CredentialController::class, 'update'])
            ->name('credentials.update')
            ->whereNumber('id');

        Route::delete('credentials/{id}', [CredentialController::class, 'destroy'])
            ->name('credentials.destroy')
            ->whereNumber('id');

        // ── Generate (Image → Product) ─────────────────────
        Route::get('generate', [GenerateController::class, 'index'])
            ->name('generate.index');

        Route::post('generate', [GenerateController::class, 'process'])
            ->name('generate.process');

        Route::post('generate/cancel', [GenerateController::class, 'cancel'])
            ->middleware('throttle:30,1')
            ->name('generate.cancel');

        // ── Execution ────────────────────────────────────────
        Route::post('execute', [ExecutionController::class, 'execute'])
            ->name('execute');

        // ── Chat Widget ──────────────────────────────────────
        Route::post('chat', [ChatController::class, 'send'])
            ->middleware('throttle:30,1')
            ->name('chat.send');

        Route::post('chat/stream', [ChatController::class, 'stream'])
            ->middleware('throttle:30,1')
            ->name('chat.stream');

        // Async reply that survives page navigation: enqueue, then poll by id.
        Route::post('chat/send-async', [ChatController::class, 'sendAsync'])
            ->middleware('throttle:30,1')
            ->name('chat.send-async');

        Route::get('chat/reply/{id}', [ChatController::class, 'replyStatus'])
            ->whereUuid('id')
            ->middleware('throttle:240,1')
            ->name('chat.reply');

        Route::post('chat/reply/{id}/cancel', [ChatController::class, 'cancelReply'])
            ->whereUuid('id')
            ->middleware('throttle:30,1')
            ->name('chat.reply.cancel');

        Route::post('chat/cancel', [ChatController::class, 'cancel'])
            ->middleware('throttle:30,1')
            ->name('chat.cancel');

        Route::post('proposals/{id}/approve', [ProposalController::class, 'approve'])
            ->whereUuid('id')
            ->middleware('throttle:30,1')
            ->name('proposals.approve');

        Route::post('proposals/{id}/reject', [ProposalController::class, 'reject'])
            ->whereUuid('id')
            ->middleware('throttle:30,1')
            ->name('proposals.reject');

        Route::post('chat/rate', [ChatController::class, 'rate'])
            ->middleware('throttle:60,1')
            ->name('chat.rate');

        Route::get('chat/magic-ai-config', [ChatController::class, 'magicAiConfig'])
            ->name('chat.magic-ai-config');

        Route::get('exports/{file}', [ExportController::class, 'download'])
            ->where('file', '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\\.(csv|xlsx)')
            ->name('exports.download');

        // ── Conversations (persistent sessions) ────────────
        Route::get('conversations', [ConversationController::class, 'index'])
            ->name('conversations.index');

        Route::get('conversations/{id}', [ConversationController::class, 'show'])
            ->name('conversations.show')
            ->whereNumber('id');

        Route::post('conversations', [ConversationController::class, 'store'])
            ->name('conversations.store');

        Route::delete('conversations/{id}', [ConversationController::class, 'destroy'])
            ->name('conversations.destroy')
            ->whereNumber('id');

        // ── Dashboard & Analytics ──────────────────────────
        Route::middleware('throttle:60,1')->group(function (): void {
            Route::get('dashboard/analytics', [DashboardController::class, 'analytics'])
                ->name('dashboard.analytics');

            Route::get('dashboard/audit-trail', [DashboardController::class, 'auditTrail'])
                ->name('dashboard.audit-trail');

            Route::get('changesets', [ChangesetController::class, 'index'])
                ->name('changesets.index');

            Route::post('dashboard/rollback/{id}', [DashboardController::class, 'rollback'])
                ->name('dashboard.rollback')
                ->whereNumber('id');

            Route::get('dashboard/notifications', [DashboardController::class, 'notifications'])
                ->name('dashboard.notifications');

            Route::post('dashboard/notifications/{id}/dismiss', [DashboardController::class, 'dismissNotification'])
                ->name('dashboard.notifications.dismiss')
                ->whereNumber('id');
        });

    });

});
