<?php

namespace Webkul\AiAgent\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Webkul\AiAgent\Models\Changeset;
use Webkul\AiAgent\Repositories\ChangesetRepository;
use Webkul\AiAgent\Services\ProductValueRollback;
use Webkul\AiAgent\Services\TokenUsageRecorder;
use Webkul\Product\Repositories\ProductRepository;

/**
 * AI Agent analytics dashboard and audit trail.
 */
class DashboardController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless(bouncer()->hasPermission('ai-agent.dashboard'), 403, trans('ai-agent::app.common.unauthorized'));

            return $next($request);
        });
    }

    /**
     * Get agent usage analytics.
     */
    public function analytics(): JsonResponse
    {
        $today = now()->toDateString();
        $weekAgo = now()->subDays(7)->toDateString();
        $cachedSum = resolve(TokenUsageRecorder::class)->tracksCachedTokens() ? 'SUM(cached_tokens)' : '0';

        // Token usage today
        $todayUsage = DB::table('ai_agent_token_usage')
            ->where('usage_date', $today)
            ->selectRaw("SUM(tokens_used) as tokens, {$cachedSum} as cached_tokens, SUM(request_count) as requests")
            ->first();

        // Token usage this week
        $weekUsage = DB::table('ai_agent_token_usage')
            ->where('usage_date', '>=', $weekAgo)
            ->selectRaw("SUM(tokens_used) as tokens, {$cachedSum} as cached_tokens, SUM(request_count) as requests")
            ->first();

        // Daily breakdown (last 7 days)
        $dailyBreakdown = DB::table('ai_agent_token_usage')
            ->where('usage_date', '>=', $weekAgo)
            ->selectRaw("usage_date, SUM(tokens_used) as tokens, {$cachedSum} as cached_tokens, SUM(request_count) as requests")
            ->groupBy('usage_date')
            ->oldest('usage_date')
            ->get();

        // Recent tasks
        $recentTasks = DB::table('ai_agent_tasks')->latest()
            ->limit(10)
            ->get(['id', 'type', 'status', 'progress', 'created_at', 'completed_at']);

        // Budget info
        $budget = (int) core()->getConfigData('general.magic_ai.agentic_pim.daily_token_budget');

        return new JsonResponse([
            'today' => [
                'tokens'        => (int) ($todayUsage->tokens ?? 0),
                'cached_tokens' => (int) ($todayUsage->cached_tokens ?? 0),
                'requests'      => (int) ($todayUsage->requests ?? 0),
            ],
            'week' => [
                'tokens'        => (int) ($weekUsage->tokens ?? 0),
                'cached_tokens' => (int) ($weekUsage->cached_tokens ?? 0),
                'requests'      => (int) ($weekUsage->requests ?? 0),
            ],
            'daily_breakdown' => $dailyBreakdown,
            'budget'          => $budget > 0 ? $budget : null,
            'budget_used_pct' => $budget > 0 ? round(($todayUsage->tokens ?? 0) / $budget * 100, 1) : null,
            'recent_tasks'    => $recentTasks,
        ]);
    }

    /**
     * Get audit trail of AI agent actions.
     */
    public function auditTrail(): JsonResponse
    {
        $changesets = DB::table('ai_agent_changesets as c')
            ->leftJoin('admins as a', 'a.id', '=', 'c.user_id')
            ->select(
                'c.id', 'c.description', 'c.status', 'c.affected_count',
                'c.applied_at', 'c.rolled_back_at', 'c.created_at',
                'a.name as user_name',
            )
            ->latest('c.created_at')
            ->limit(50)
            ->get();

        return new JsonResponse(['changesets' => $changesets]);
    }

    /**
     * Restore the previous values of every product a changeset changed.
     *
     * Restoring more than one product needs the bulk edit permission, like the
     * product mass actions. Products deleted since are skipped.
     */
    public function rollback(int $id): JsonResponse
    {
        abort_unless(bouncer()->hasPermission('catalog.products.edit'), 403, trans('ai-agent::app.common.unauthorized'));

        $changesetRepository = resolve(ChangesetRepository::class);

        $changeset = $changesetRepository->findApplied($id);

        if (! $changeset instanceof Changeset) {
            return new JsonResponse(['error' => trans('ai-agent::app.changesets.not-found'), 'message' => trans('ai-agent::app.changesets.not-found')], 404);
        }

        $targets = $this->rollbackTargets((array) $changeset->getAttribute('changes'));

        if ($targets === []) {
            return new JsonResponse(['error' => trans('ai-agent::app.changesets.not-reversible'), 'message' => trans('ai-agent::app.changesets.not-reversible')], 422);
        }

        if (count($targets) > 1) {
            abort_unless(bouncer()->hasPermission('catalog.products.bulk_edit'), 403, trans('ai-agent::app.common.unauthorized'));
        }

        $productRepository = resolve(ProductRepository::class);

        $rolledBack = DB::transaction(function () use ($changesetRepository, $productRepository, $id, $targets): ?int {
            if (! $changesetRepository->markRolledBack($id)) {
                return null;
            }

            $existing = $productRepository->getModel()->newQuery()
                ->whereKey(array_keys($targets))
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'values']);

            $rollback = resolve(ProductValueRollback::class);
            $restored = [];

            foreach ($existing as $product) {
                $target = $targets[$product->id];
                $current = (array) $product->values;

                abort_unless(is_array($target['applied_values'] ?? null), 409, trans('ai-agent::app.changesets.conflict'));

                $values = $rollback->restore($target['previous_values'], $target['applied_values'], $current);

                if ($values !== $current) {
                    $restored[$product->id] = $values;
                }
            }

            foreach ($restored as $productId => $values) {
                $productRepository->updateWithValues(['values' => $values], $productId);
            }

            return count($existing);
        });

        if ($rolledBack === null) {
            return new JsonResponse(['error' => trans('ai-agent::app.changesets.not-found'), 'message' => trans('ai-agent::app.changesets.not-found')], 404);
        }

        return new JsonResponse([
            'rolled_back' => true,
            'affected'    => $rolledBack,
            'message'     => trans('ai-agent::app.changesets.rolled-back', ['count' => $rolledBack]),
        ]);
    }

    /**
     * Get pending notifications from quality scans and background agents.
     */
    public function notifications(): JsonResponse
    {
        $notifications = DB::table('ai_agent_tasks')
            ->where('type', 'notification')
            ->where('status', 'pending')->latest()
            ->limit(20)
            ->get(['id', 'config', 'result', 'priority', 'created_at'])
            ->map(function ($n): array {
                $config = json_decode((string) $n->config, true) ?? [];

                return [
                    'id'       => $n->id,
                    'title'    => $config['title'] ?? 'AI Agent Notification',
                    'message'  => $config['message'] ?? '',
                    'action'   => $config['action'] ?? null,
                    'priority' => $n->priority,
                    'created'  => $n->created_at,
                ];
            });

        return new JsonResponse(['notifications' => $notifications]);
    }

    /**
     * Dismiss a notification.
     */
    public function dismissNotification(int $id): JsonResponse
    {
        DB::table('ai_agent_tasks')
            ->where('id', $id)
            ->where('type', 'notification')
            ->update(['status' => 'completed', 'updated_at' => now()]);

        return new JsonResponse(['dismissed' => true]);
    }

    /**
     * Snapshots keyed by product id, from the chat format (`products`) or the
     * single-product auto-enrichment format (`product_id` + `previous_values`).
     *
     * @param  array<string, mixed>  $changes
     * @return array<int, array<string, mixed>>
     */
    protected function rollbackTargets(array $changes): array
    {
        $targets = [];

        foreach ((array) ($changes['products'] ?? []) as $product) {
            if (is_array($product) && isset($product['product_id']) && is_array($product['previous_values'] ?? null)) {
                $targets[(int) $product['product_id']] = $product;
            }
        }

        if (! empty($changes['product_id']) && is_array($changes['previous_values'] ?? null)) {
            $targets[(int) $changes['product_id']] = $changes;
        }

        return $targets;
    }
}
