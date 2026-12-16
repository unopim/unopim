<?php

use Illuminate\Support\Facades\DB;
use Webkul\AiAgent\DTOs\AgentPayload;
use Webkul\AiAgent\Exceptions\PipelineException;
use Webkul\AiAgent\Http\Client\AiApiClient;
use Webkul\AiAgent\Pipelines\Stages\CallAiProviderStage;
use Webkul\AiAgent\Repositories\CredentialRepository;
use Webkul\AiAgent\Services\TokenBudget;
use Webkul\AiAgent\Services\TokenUsageRecorder;
use Webkul\Core\Models\CoreConfig;
use Webkul\User\Models\Admin;

/**
 * Set a daily token limit.
 */
function tokenBudgetConfig(string $key, int $value): void
{
    CoreConfig::query()->updateOrCreate(
        ['code' => "general.magic_ai.agentic_pim.{$key}", 'channel_code' => null, 'locale_code' => null],
        ['value' => (string) $value],
    );
}

/**
 * Record token use for the current day.
 */
function usedTokens(?int $userId, int $tokens): void
{
    DB::table('ai_agent_token_usage')->insert([
        'user_id'    => $userId, 'usage_date' => now()->toDateString(), 'tokens_used' => $tokens, 'request_count' => 1,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

beforeEach(function (): void {
    DB::table('ai_agent_token_usage')->delete();
});

it('allows every call when no budget is set', function (): void {
    tokenBudgetConfig('daily_token_budget', 0);
    tokenBudgetConfig('daily_token_budget_per_user', 0);
    usedTokens(null, 1_000_000);

    expect(app(TokenBudget::class)->exhausted(null))->toBeNull();
});

it('still applies the install budget when a per-user budget is set', function (): void {
    $admin = Admin::factory()->create();

    tokenBudgetConfig('daily_token_budget_per_user', 1000);
    tokenBudgetConfig('daily_token_budget', 500);
    usedTokens($admin->id, 100);
    usedTokens(null, 450);

    expect(app(TokenBudget::class)->exhausted($admin->id))->toBe(['used' => 550, 'budget' => 500]);
});

it('stops an admin at the per-user budget while others keep going', function (): void {
    $admin = Admin::factory()->create();

    tokenBudgetConfig('daily_token_budget_per_user', 200);
    usedTokens($admin->id, 250);

    expect(app(TokenBudget::class)->exhausted($admin->id))->toBe(['used' => 250, 'budget' => 200])
        ->and(app(TokenBudget::class)->exhausted(Admin::factory()->create()->id))->toBeNull();
});

it('stops a pipeline run before the provider is called when the budget is used up', function (): void {
    tokenBudgetConfig('daily_token_budget', 100);
    usedTokens(null, 100);

    $client = Mockery::mock(AiApiClient::class);
    $client->shouldNotReceive('chat');

    $stage = new CallAiProviderStage($client, app(CredentialRepository::class), app(TokenUsageRecorder::class));

    expect(fn (): AgentPayload => $stage->handle(new AgentPayload(agentId: 1, credentialId: 1, instruction: 'x'), fn (AgentPayload $payload): AgentPayload => $payload))
        ->toThrow(PipelineException::class, trans('ai-agent::app.common.token-budget-exhausted', ['used' => 100, 'budget' => 100]));
});
