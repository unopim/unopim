<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\Data\ToolResult;
use Laravel\Ai\Tools\Request;
use Webkul\AiAgent\Chat\AgentRunner;
use Webkul\AiAgent\Chat\ChatContext;
use Webkul\AiAgent\Chat\MessageDisplay;
use Webkul\AiAgent\Chat\ToolRegistry;
use Webkul\AiAgent\Chat\Tools\EstimateTokens;
use Webkul\AiAgent\Services\BulkEnrichmentEstimator;
use Webkul\Core\Models\CoreConfig;
use Webkul\Core\Repositories\CoreConfigRepository;
use Webkul\MagicAI\Models\MagicAIPlatform;
use Webkul\Product\Models\Product;
use Webkul\User\Models\Admin;
use Webkul\User\Models\Role;

beforeEach(function (): void {
    Http::preventStrayRequests();
    Event::fake();
});

/**
 * Build a chat context for the estimate tool.
 */
function bulkEstimateChatContext(?Admin $user = null): ChatContext
{
    return new ChatContext(
        message: 'Write descriptions for all products',
        history: [],
        productId: null,
        productSku: null,
        productName: null,
        locale: 'en_US',
        channel: 'default',
        platform: new MagicAIPlatform(['label' => 'OpenAI', 'provider' => 'openai', 'models' => 'gpt-4o']),
        model: 'gpt-4o',
        user: $user ?? Admin::factory()->create(['role_id' => Role::factory()->create(['permission_type' => 'all'])->id]),
    );
}

/**
 * Run the estimate tool over every product and decode its JSON result.
 *
 * @return array{products?: int, sampled?: int, sampled_estimate?: bool, estimated_input_tokens?: int, max_output_tokens?: int, estimated_output_tokens?: int, estimated_total_tokens?: int, note?: string, token_estimate?: array<string, int|bool>, error?: string}
 */
function runBulkEstimateTool(int $limit, ?Admin $user = null, ?string $purpose = null): array
{
    $tool = resolve(EstimateTokens::class)->register(bulkEstimateChatContext($user));

    return json_decode((string) $tool->handle(new Request(array_filter(['filter_by' => 'all', 'limit' => $limit, 'purpose' => $purpose]))), true);
}

/**
 * Store an Agentic PIM bulk estimate setting.
 */
function setBulkEstimateConfig(string $code, string $value): void
{
    CoreConfig::query()->updateOrCreate(
        ['code' => $code, 'channel_code' => null, 'locale_code' => null],
        ['value' => $value],
    );
}

/**
 * Build the agent system prompt for the bulk estimate chat context.
 */
function bulkEstimateSystemPrompt(): string
{
    $runner = new AgentRunner(app(ToolRegistry::class));

    return (new ReflectionMethod($runner, 'buildSystemPrompt'))->invoke($runner, bulkEstimateChatContext());
}

/**
 * Wrap a payload as an estimate_tokens tool result.
 *
 * @param  array<string, mixed>  $payload
 */
function bulkEstimateToolResult(array $payload): ToolResult
{
    return new ToolResult(id: 'call_1', name: 'estimate_tokens', arguments: [], result: json_encode($payload));
}

/**
 * A well-formed estimate as the tool attaches it to the confirmation payload.
 *
 * @return array{products: int, sampled: int, sampled_estimate: bool, estimated_input_tokens: int, max_output_tokens: int}
 */
function validBulkTokenEstimate(): array
{
    return ['products' => 40, 'sampled' => 20, 'sampled_estimate' => true, 'estimated_input_tokens' => 18000, 'max_output_tokens' => 81920];
}

it('attaches a confirmation estimate when the bulk request covers more than the threshold', function (): void {
    Product::factory()->count(BulkEnrichmentEstimator::BULK_THRESHOLD + 5)->create();

    $payload = runBulkEstimateTool(BulkEnrichmentEstimator::BULK_THRESHOLD + 5);

    expect($payload['token_estimate'] ?? null)->toBeArray()
        ->and($payload['token_estimate']['products'])->toBe(BulkEnrichmentEstimator::BULK_THRESHOLD + 5)
        ->and($payload['token_estimate']['estimated_input_tokens'])->toBeGreaterThan(0)
        ->and($payload['token_estimate']['confirm'])->toBeTrue()
        ->and($payload['token_estimate']['channel'])->toBe('default')
        ->and($payload['token_estimate']['locale'])->toBe('en_US')
        ->and(BulkEnrichmentEstimator::normalize($payload['token_estimate']))->toBe($payload['token_estimate']);

    Http::assertNothingSent();
});

it('marks the estimate as informational when the agent only answers a cost question', function (): void {
    Product::factory()->count(BulkEnrichmentEstimator::BULK_THRESHOLD + 2)->create();

    $payload = runBulkEstimateTool(BulkEnrichmentEstimator::BULK_THRESHOLD + 2, purpose: 'question');

    expect($payload['token_estimate']['confirm'])->toBeFalse();
});

it('attaches no estimate card when the bulk estimate setting is off', function (): void {
    setBulkEstimateConfig(BulkEnrichmentEstimator::ENABLED_CONFIG, '0');
    Product::factory()->count(BulkEnrichmentEstimator::BULK_THRESHOLD + 5)->create();

    $payload = runBulkEstimateTool(BulkEnrichmentEstimator::BULK_THRESHOLD + 5);

    expect($payload)->toHaveKey('estimated_total_tokens')
        ->and($payload)->not->toHaveKey('token_estimate');
});

it('uses the configured threshold instead of the default', function (int $threshold, int $products, bool $attached): void {
    setBulkEstimateConfig(BulkEnrichmentEstimator::THRESHOLD_CONFIG, (string) $threshold);
    Product::factory()->count($products)->create();

    $payload = runBulkEstimateTool($products);

    expect(array_key_exists('token_estimate', $payload))->toBe($attached);
})->with([
    'raised above the selection'  => [20, 15, false],
    'lowered below the selection' => [3, 5, true],
    'equal to the selection'      => [5, 5, false],
]);

it('falls back to the default threshold when the setting is empty', function (): void {
    setBulkEstimateConfig(BulkEnrichmentEstimator::THRESHOLD_CONFIG, '');

    expect(BulkEnrichmentEstimator::threshold())->toBe(BulkEnrichmentEstimator::BULK_THRESHOLD)
        ->and(BulkEnrichmentEstimator::enabled())->toBeTrue();
});

it('keeps a stored threshold within the settings range', function (string $stored, int $threshold): void {
    setBulkEstimateConfig(BulkEnrichmentEstimator::THRESHOLD_CONFIG, $stored);

    expect(BulkEnrichmentEstimator::threshold())->toBe($threshold);
})->with([
    'above the maximum' => ['5000', BulkEnrichmentEstimator::MAX_THRESHOLD],
    'negative'          => ['-3', 1],
]);

it('adds the cost rule with the configured threshold to the agent prompt', function (): void {
    setBulkEstimateConfig(BulkEnrichmentEstimator::THRESHOLD_CONFIG, '25');

    expect(bulkEstimateSystemPrompt())->toContain('- COST: Before asking confirmation for bulk AI content generation/enrichment over more than 25 products, call estimate_tokens')
        ->and(bulkEstimateSystemPrompt())->toContain('do not repeat the token numbers or ask for yes/no');
});

it('leaves the cost rule out of the agent prompt when the setting is off', function (): void {
    setBulkEstimateConfig(BulkEnrichmentEstimator::ENABLED_CONFIG, '0');

    expect(bulkEstimateSystemPrompt())->not->toContain('- COST:');
});

it('rejects an estimate with an unsafe scope or a non boolean confirm flag', function (array $extra): void {
    expect(BulkEnrichmentEstimator::normalize(validBulkTokenEstimate() + $extra))->toBeNull();
})->with([
    'markup channel'    => [['channel' => '<b>x</b>']],
    'non string locale' => [['locale' => 12]],
    'string confirm'    => [['confirm' => 'yes']],
]);

it('keeps the optional confirm flag and scope of a valid estimate', function (): void {
    $estimate = validBulkTokenEstimate() + ['confirm' => true, 'channel' => 'default', 'locale' => 'en_US'];

    expect(BulkEnrichmentEstimator::normalize($estimate))->toBe($estimate);
});

it('does not attach a confirmation estimate for a small request', function (): void {
    Product::factory()->count(3)->create();

    $payload = runBulkEstimateTool(3);

    expect($payload)->toHaveKeys(['products', 'sampled', 'estimated_input_tokens', 'estimated_output_tokens', 'estimated_total_tokens', 'note'])
        ->and($payload['estimated_output_tokens'])->toBe($payload['max_output_tokens'])
        ->and($payload['estimated_total_tokens'])->toBe($payload['estimated_input_tokens'] + $payload['estimated_output_tokens'])
        ->and($payload)->not->toHaveKey('token_estimate');
});

it('denies the estimate without catalog access', function (): void {
    $role = Role::factory()->create(['permission_type' => 'custom', 'permissions' => ['dashboard']]);
    $user = Admin::factory()->create(['role_id' => $role->id]);

    $payload = runBulkEstimateTool(50, $user);

    expect($payload['error'])->toContain('Permission denied')
        ->and($payload)->not->toHaveKey('token_estimate');
});

it('omits the confirmation estimate when the user cannot edit products', function (): void {
    Product::factory()->count(BulkEnrichmentEstimator::BULK_THRESHOLD + 5)->create();

    $role = Role::factory()->create(['permission_type' => 'custom', 'permissions' => ['catalog', 'catalog.products']]);
    $user = Admin::factory()->create(['role_id' => $role->id]);

    $payload = runBulkEstimateTool(BulkEnrichmentEstimator::BULK_THRESHOLD + 5, $user);

    expect($payload)->toHaveKey('products')
        ->and($payload)->not->toHaveKey('token_estimate');
});

it('carries the estimate into the blocking chat reply payload', function (): void {
    $response = (new AgentResponse('invocation', 'Shall I proceed?', new TextUsage, new Meta))
        ->withToolCallsAndResults(collect(), collect([bulkEstimateToolResult(['token_estimate' => validBulkTokenEstimate()])]));

    $runner = new AgentRunner(app(ToolRegistry::class));
    $result = [];

    (new ReflectionMethod($runner, 'extractActionResults'))->invokeArgs($runner, [$response, &$result]);

    expect($result['token_estimate'])->toBe(validBulkTokenEstimate());
});

it('carries the estimate into the streamed chat reply payload', function (): void {
    $stream = (object) ['events' => [(object) ['toolResult' => bulkEstimateToolResult(['token_estimate' => validBulkTokenEstimate()])]]];

    $runner = new AgentRunner(app(ToolRegistry::class));
    $result = [];

    (new ReflectionMethod($runner, 'extractStreamActionResults'))->invokeArgs($runner, [$stream, &$result]);

    expect($result['token_estimate'])->toBe(validBulkTokenEstimate());
});

it('ignores a malformed estimate in a tool payload', function (): void {
    $runner = new AgentRunner(app(ToolRegistry::class));
    $result = [];

    (new ReflectionMethod($runner, 'mergeActionPayload'))->invokeArgs($runner, [['token_estimate' => ['products' => 'many']], &$result]);

    expect($result)->not->toHaveKey('token_estimate');
});

it('keeps a valid estimate when a conversation message is saved', function (): void {
    $display = app(MessageDisplay::class)->normalize(['role' => 'assistant', 'content' => 'Shall I proceed?', 'token_estimate' => validBulkTokenEstimate()]);

    expect($display['token_estimate'])->toBe(validBulkTokenEstimate());
});

it('rejects a malformed estimate when a conversation message is saved', function (): void {
    app(MessageDisplay::class)->normalize(['role' => 'assistant', 'content' => 'Shall I proceed?', 'token_estimate' => ['products' => '<b>']]);
})->throws(ValidationException::class);

it('renders the estimate card as an info notice with its own buttons and no feedback row', function (): void {
    $template = (string) file_get_contents(base_path('packages/Webkul/AiAgent/Resources/views/components/chat-widget.blade.php'));

    $card = strpos($template, 'v-if="msg.token_estimate" class="ap-estimate" role="note"');
    $cardButtons = strpos($template, 'v-if="estimateNeedsDecision(msg, idx)" class="ap-confirm-row"');
    $legacyButtons = strpos($template, 'v-if="needsConfirmation(msg, idx)" class="ap-confirm-row"');
    $feedback = strpos($template, 'v-if="!msg.isStreaming && !msg.isRedirect && !msg.token_estimate" class="flex items-center gap-0.5 ap-msg-actions"');

    expect($card)->not->toBeFalse()
        ->and($cardButtons)->toBeGreaterThan($card)
        ->and($legacyButtons)->toBeGreaterThan($cardButtons)
        ->and($feedback)->toBeGreaterThan($legacyButtons)
        ->and($template)->toContain('<details class="ap-estimate-details">')
        ->and($template)->toContain("tokenEstimateConfirm: `@lang('ai-agent::app.widget.token-estimate.confirm')`")
        ->and($template)->not->toMatch('/\.ap-(estimate|confirm)[^{]*\{[^}]*#[0-9a-fA-F]{3,6}/')
        ->and(trans('ai-agent::app.widget.token-estimate.confirm'))->toBe('Generate');

    foreach (['title', 'action', 'products', 'usage', 'total', 'details', 'breakdown', 'sampled', 'measured', 'no-cost', 'confirm', 'cancel', 'confirmed', 'cancelled'] as $key) {
        expect(trans('ai-agent::app.widget.token-estimate.'.$key))->not->toBe('ai-agent::app.widget.token-estimate.'.$key);
    }
});

it('gives the settings form the switch on and the threshold at 10 with numeric limits when nothing is stored', function (): void {
    CoreConfig::query()->whereIn('code', [BulkEnrichmentEstimator::ENABLED_CONFIG, BulkEnrichmentEstimator::THRESHOLD_CONFIG])->delete();

    $repository = app(CoreConfigRepository::class);
    $switch = core()->getConfigField(BulkEnrichmentEstimator::ENABLED_CONFIG);
    $threshold = core()->getConfigField(BulkEnrichmentEstimator::THRESHOLD_CONFIG);

    expect(core()->getConfigData(BulkEnrichmentEstimator::ENABLED_CONFIG) ?? $repository->getDefaultValue($switch))->toBe('1')
        ->and(core()->getConfigData(BulkEnrichmentEstimator::THRESHOLD_CONFIG) ?? $repository->getDefaultValue($threshold))->toBe('10')
        ->and($repository->getValidations($threshold))->toBe('integer|min_value:1|max_value:1000')
        ->and(BulkEnrichmentEstimator::enabled())->toBeTrue()
        ->and(BulkEnrichmentEstimator::threshold())->toBe(BulkEnrichmentEstimator::BULK_THRESHOLD);
});
