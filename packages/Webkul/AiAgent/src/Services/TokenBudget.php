<?php

namespace Webkul\AiAgent\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Webkul\AiAgent\Exceptions\TokenBudgetExceededException;

/**
 * The daily token budgets every AI call checks before it reaches a provider:
 * the per-user budget for the acting admin, then the install-wide budget.
 *
 * The check runs before the call, so the call that crosses a budget still
 * completes; the next one is refused.
 */
class TokenBudget
{
    /**
     * The first budget that is used up, or null when the call may run.
     *
     * @return array{used: int, budget: int}|null
     */
    public function exhausted(?int $userId): ?array
    {
        $perUserBudget = $this->configured('daily_token_budget_per_user');

        if ($userId !== null && $perUserBudget > 0) {
            $used = $this->usedToday($userId);

            if ($used >= $perUserBudget) {
                return ['used' => $used, 'budget' => $perUserBudget];
            }
        }

        $budget = $this->configured('daily_token_budget');

        if ($budget > 0) {
            $used = $this->usedToday();

            if ($used >= $budget) {
                return ['used' => $used, 'budget' => $budget];
            }
        }

        return null;
    }

    /**
     * Refuse the call when a budget is used up.
     *
     * @throws TokenBudgetExceededException
     */
    public function ensureAvailable(?int $userId): void
    {
        if ($exhausted = $this->exhausted($userId)) {
            throw new TokenBudgetExceededException($this->message($exhausted));
        }
    }

    /**
     * The translated message for a used-up budget.
     *
     * @param  array{used: int, budget: int}  $exhausted
     */
    public function message(array $exhausted): string
    {
        return trans('ai-agent::app.common.token-budget-exhausted', $exhausted);
    }

    /**
     * Tokens used today, by one admin or by the whole install.
     */
    protected function usedToday(?int $userId = null): int
    {
        return (int) DB::table('ai_agent_token_usage')
            ->where('usage_date', now()->toDateString())
            ->when($userId !== null, fn (Builder $query): Builder => $query->where('user_id', $userId))
            ->sum('tokens_used');
    }

    /**
     * Read a non-negative token limit.
     */
    protected function configured(string $key): int
    {
        return max(0, (int) (core()->getConfigData("general.magic_ai.agentic_pim.{$key}") ?: 0));
    }
}
