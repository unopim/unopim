<?php

use Illuminate\Support\Str;
use Laravel\Ai\AnonymousAgent;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\ToolCall as ToolCallData;
use Laravel\Ai\Responses\StreamableAgentResponse;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\ToolCall;
use Webkul\AiAgent\Chat\AgentRunner;
use Webkul\AiAgent\Chat\ChatCancellation;
use Webkul\AiAgent\Chat\ChatContext;
use Webkul\AiAgent\Chat\ToolRegistry;
use Webkul\AiAgent\Exceptions\ChatCancelledException;
use Webkul\MagicAI\Models\MagicAIPlatform;
use Webkul\User\Models\Admin;
use Webkul\User\Models\Role;

/**
 * Create the admin requesting cancellation.
 */
function stopAdmin(array $permissions = [], string $type = 'all'): Admin
{
    return Admin::factory()->create([
        'role_id' => Role::factory()->create(['permission_type' => $type, 'permissions' => $permissions])->id,
    ]);
}

/**
 * Build a cancellable chat context.
 */
function stopContext(Admin $admin, string $requestId): ChatContext
{
    return new ChatContext(
        message: 'Rename the tee', history: [], productId: null, productSku: null, productName: null,
        locale: 'en_US', channel: 'default',
        platform: new MagicAIPlatform(['provider' => 'openai', 'api_key' => 'fixture-only']),
        model: 'fixture-model', user: $admin, requestId: $requestId,
    );
}

/**
 * A runner whose agent stream yields a tool call and records whether the
 * stream was resumed past it, which is when laravel/ai runs the tool.
 */
function stopRunner(ArrayObject $resumed): AgentRunner
{
    $stream = new StreamableAgentResponse('fixture', function () use ($resumed): Generator {
        yield new ToolCall('call-event', new ToolCallData('call-1', 'update_product', []), time());
        $resumed['tool'] = true;
        yield new TextDelta('text-1', 'reply', 'Done.', time());
    }, new Meta('openai', 'fixture-model'));

    $agent = Mockery::mock(AnonymousAgent::class);
    $agent->shouldReceive('stream')->andReturn($stream);

    return new class(resolve(ToolRegistry::class), $agent) extends AgentRunner
    {
        /**
         * Bind the fixture dependencies.
         */
        public function __construct(ToolRegistry $registry, private AnonymousAgent $fixture)
        {
            parent::__construct($registry);
        }

        /**
         * Use the fixture stream for this turn.
         */
        protected function buildAgent(ChatContext $context): AnonymousAgent
        {
            return $this->fixture;
        }
    };
}

it('records a stop request for the admin\'s own turn only', function (): void {
    $admin = stopAdmin();
    $requestId = (string) Str::uuid();

    $this->actingAs($admin, 'admin')
        ->postJson(route('ai-agent.chat.cancel'), ['request_id' => $requestId])
        ->assertOk()
        ->assertJson(['cancelled' => true]);

    $cancellation = app(ChatCancellation::class);

    expect($cancellation->requested(stopContext($admin, $requestId)))->toBeTrue()
        ->and($cancellation->requested(stopContext(stopAdmin(), $requestId)))->toBeFalse()
        ->and($cancellation->requested(stopContext($admin, (string) Str::uuid())))->toBeFalse();
});

it('rejects a stop request without a valid request id', function (array $payload): void {
    $this->actingAs(stopAdmin(), 'admin')
        ->postJson(route('ai-agent.chat.cancel'), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('request_id');
})->with([
    'missing'  => [[]],
    'not uuid' => [['request_id' => 'abc']],
]);

it('denies stopping to an admin without chat access', function (): void {
    $this->actingAs(stopAdmin(['dashboard'], 'custom'), 'admin')
        ->postJson(route('ai-agent.chat.cancel'), ['request_id' => (string) Str::uuid()])
        ->assertForbidden();
});

it('guards the stop route in the ACL', function (): void {
    expect(collect(config('acl'))->where('route', 'ai-agent.chat.cancel')->pluck('key'))->toContain('ai-agent');
});

it('ends a stopped turn before the requested tool runs', function (): void {
    $admin = stopAdmin();
    $requestId = (string) Str::uuid();
    $resumed = new ArrayObject;

    app(ChatCancellation::class)->request($admin->id, $requestId);

    expect(fn (): array => stopRunner($resumed)->generate(stopContext($admin, $requestId), fn (): null => null))
        ->toThrow(ChatCancelledException::class)
        ->and($resumed['tool'] ?? false)->toBeFalse();
});

it('runs the turn normally when nobody stopped it', function (): void {
    $admin = stopAdmin();
    $resumed = new ArrayObject;

    $result = stopRunner($resumed)->generate(stopContext($admin, (string) Str::uuid()), fn (): null => null);

    expect($resumed['tool'])->toBeTrue()
        ->and($result['reply'])->toBe('Done.');
});
