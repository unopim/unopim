<?php

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Webkul\AiAgent\Chat\AgentRunner;
use Webkul\AiAgent\Chat\ChatContext;
use Webkul\AiAgent\Chat\Contracts\PimTool;
use Webkul\AiAgent\Chat\GovernedWriteTool;
use Webkul\AiAgent\Chat\MessageDisplay;
use Webkul\AiAgent\Chat\ToolRegistry;
use Webkul\AiAgent\Enums\ApprovalMode;
use Webkul\AiAgent\Events\AiChangeApproved;
use Webkul\AiAgent\Events\AiChangeProposed;
use Webkul\AiAgent\Events\AiChangeRejected;
use Webkul\AiAgent\Models\Proposal;
use Webkul\Core\Models\CoreConfig;
use Webkul\MagicAI\Models\MagicAIPlatform;
use Webkul\Product\Models\Product;
use Webkul\User\Models\Admin;
use Webkul\User\Models\Role;

beforeEach(function (): void {
    CoreConfig::query()->updateOrCreate(
        ['code' => 'general.magic_ai.agentic_pim.enabled', 'channel_code' => null, 'locale_code' => null],
        ['value' => '1'],
    );

    MagicAIPlatform::query()->delete();

    $this->platform = MagicAIPlatform::create([
        'label'      => 'OpenAI',
        'provider'   => 'openai',
        'api_key'    => 'sk-test',
        'models'     => 'gpt-4o-mini',
        'status'     => true,
        'is_default' => true,
    ]);

    $this->calls = new ArrayObject;

    app(ToolRegistry::class)
        ->register(approvalTestTool('approval_test_write', $this->calls), ['name' => 'approval_test_write', 'write' => true, 'permission' => 'catalog.products.edit'])
        ->register(approvalTestTool('approval_test_read', $this->calls), ['name' => 'approval_test_read', 'write' => false, 'permission' => 'catalog.products']);
});

afterEach(function (): void {
    app(ToolRegistry::class)->disable('approval_test_write');
    app(ToolRegistry::class)->disable('approval_test_read');
});

/**
 * Create a tool that records approved calls.
 */
function approvalTestTool(string $name, ArrayObject $calls): PimTool
{
    return $name === 'approval_test_read' ? approvalReadTool($name, $calls) : new class($name, $calls) implements PimTool
    {
        /**
         * Bind the fixture dependencies.
         */
        public function __construct(private string $toolName, private ArrayObject $calls) {}

        /**
         * Bind the test tool to this chat.
         */
        public function register(ChatContext $context): Tool
        {
            $calls = $this->calls;
            $toolName = $this->toolName;

            return new class($toolName, $calls) implements Tool
            {
                /**
                 * Bind the fixture dependencies.
                 */
                public function __construct(private string $toolName, private ArrayObject $calls) {}

                /**
                 * Return the registered tool name.
                 */
                public function name(): string
                {
                    return $this->toolName;
                }

                /**
                 * Describe the test tool.
                 */
                public function description(): string
                {
                    return 'Approval test tool';
                }

                /**
                 * Declare the test tool arguments.
                 */
                public function schema(JsonSchema $schema): array
                {
                    return [];
                }

                /**
                 * Run the fixture tool.
                 */
                public function handle(Request $request): string
                {
                    $this->calls->append([$this->toolName, $request->all()]);

                    if ($request['mark'] ?? false) {
                        foreach (Product::query()->whereIn('sku', explode(',', $request['skus']))->get() as $product) {
                            $values = $product->values;
                            $values['common']['ai_marker'] = 'changed';
                            DB::table('products')->where('id', $product->id)->update(['values' => json_encode($values)]);
                        }
                    }

                    return json_encode(['result' => ['status' => 'ok', 'updated' => $request['updated'] ?? 1]]);
                }
            };
        }
    };
}

/**
 * Create a read-only tool for the approval tests.
 */
function approvalReadTool(string $name, ArrayObject $calls): PimTool
{
    return new class($name, $calls) implements PimTool
    {
        /**
         * Bind the fixture dependencies.
         */
        public function __construct(private string $toolName, private ArrayObject $calls) {}

        /**
         * Bind the test tool to this chat.
         */
        public function register(ChatContext $context): Tool
        {
            $calls = $this->calls;
            $toolName = $this->toolName;

            return new class($toolName, $calls) implements Tool
            {
                /**
                 * Bind the fixture dependencies.
                 */
                public function __construct(private string $toolName, private ArrayObject $calls) {}

                /**
                 * Return the registered tool name.
                 */
                public function name(): string
                {
                    return $this->toolName;
                }

                /**
                 * Describe the test tool.
                 */
                public function description(): string
                {
                    return 'Approval test tool';
                }

                /**
                 * Declare the test tool arguments.
                 */
                public function schema(JsonSchema $schema): array
                {
                    return [];
                }

                /**
                 * Run the fixture tool.
                 */
                public function handle(Request $request): string
                {
                    $this->calls->append([$this->toolName, $request->all()]);

                    return json_encode(['result' => ['status' => 'ok', 'updated' => 1]]);
                }
            };
        }
    };
}

/**
 * Set the approval policy for this test.
 */
function approvalMode(string $mode): void
{
    CoreConfig::query()->updateOrCreate(
        ['code' => 'general.magic_ai.agentic_pim.approval_mode', 'channel_code' => null, 'locale_code' => null],
        ['value' => $mode],
    );
}

/**
 * Create an admin with the requested tool permissions.
 */
function approvalAdmin(array $permissions = [], string $type = 'custom'): Admin
{
    return Admin::factory()->create([
        'role_id' => Role::factory()->create(['permission_type' => $type, 'permissions' => $permissions])->id,
    ]);
}

/**
 * Build a chat context for the acting admin.
 */
function approvalContext(Admin $admin, ?string $conversationId = 'session_1'): ChatContext
{
    return new ChatContext(
        message: 'change it',
        history: [],
        productId: null,
        productSku: null,
        productName: null,
        locale: 'en_US',
        channel: 'default',
        platform: MagicAIPlatform::query()->firstOrFail(),
        model: 'gpt-4o-mini',
        user: $admin,
        conversationId: $conversationId,
    );
}

/**
 * Resolve the named tool through the registry.
 */
function builtTool(ChatContext $context, string $name): ?Tool
{
    foreach (app(ToolRegistry::class)->build($context) as $tool) {
        if ($tool->name() === $name) {
            return $tool;
        }
    }

    return null;
}

it('reads the approval mode from configuration and falls back to auto', function (?string $stored, ApprovalMode $expected): void {
    if ($stored !== null) {
        approvalMode($stored);
    }

    expect(approvalContext(approvalAdmin(type: 'all'))->approvalMode())->toBe($expected);
})->with([
    [null, ApprovalMode::Auto],
    ['auto', ApprovalMode::Auto],
    ['review', ApprovalMode::Review],
    ['suggest', ApprovalMode::Suggest],
    ['unknown', ApprovalMode::Auto],
]);

it('does not offer write tools to the model in suggest mode', function (): void {
    approvalMode('suggest');

    $context = approvalContext(approvalAdmin(type: 'all'));

    expect(builtTool($context, 'approval_test_write'))->toBeNull()
        ->and(builtTool($context, 'approval_test_read'))->not->toBeNull();
});

it('queues a write as a pending proposal in review mode without running it', function (): void {
    Event::fake([AiChangeProposed::class]);
    approvalMode('review');

    $admin = approvalAdmin(type: 'all');
    $payload = json_decode((string) builtTool(approvalContext($admin), 'approval_test_write')->handle(new Request(['sku' => 'SKU-1', 'changes_json' => '{"name":"New"}'])), true);

    $proposal = Proposal::query()->sole();

    expect($this->calls)->toHaveCount(0)
        ->and($proposal->status)->toBe(Proposal::STATUS_PENDING)
        ->and($proposal->user_id)->toBe($admin->id)
        ->and($proposal->conversation_id)->toBe('session_1')
        ->and($proposal->tool)->toBe('approval_test_write')
        ->and($proposal->arguments)->toBe(['sku' => 'SKU-1', 'changes_json' => '{"name":"New"}'])
        ->and($payload['mutated'])->toBeFalse()
        ->and($payload['proposal']['id'])->toBe($proposal->id)
        ->and($payload['result']['status'])->toBe('awaiting_approval');

    Event::assertDispatched(AiChangeProposed::class, fn (AiChangeProposed $event): bool => $event->proposal->is($proposal));
});

it('shows a proposed write as an approval card, not as a tool result', function (): void {
    approvalMode('review');

    $raw = (string) builtTool(approvalContext(approvalAdmin(type: 'all')), 'approval_test_write')->handle(new Request(['sku' => 'SKU-1', 'changes_json' => '{"name":"New"}']));
    $runner = new AgentRunner(app(ToolRegistry::class));
    $result = [];

    (new ReflectionMethod($runner, 'mergeActionPayload'))->invokeArgs($runner, [json_decode($raw, true), &$result]);

    expect($result)->not->toHaveKey('result')
        ->and($result['proposals'])->toHaveCount(1)
        ->and($result['proposals'][0]['id'])->toBe(Proposal::query()->sole()->id);
});

it('runs read tools immediately in review mode', function (): void {
    approvalMode('review');

    builtTool(approvalContext(approvalAdmin(type: 'all')), 'approval_test_read')->handle(new Request(['sku' => 'SKU-1']));

    expect($this->calls)->toHaveCount(1)
        ->and(Proposal::query()->count())->toBe(0);
});

it('runs writes and records an audited changeset with previous values in auto mode', function (): void {
    approvalMode('auto');

    $admin = approvalAdmin(type: 'all');
    $product = seedRequiredProductValues(Product::factory()->simple()->create());
    $before = $product->fresh()->values;

    builtTool(approvalContext($admin), 'approval_test_write')->handle(new Request(['sku' => $product->sku]));

    $changeset = DB::table('ai_agent_changesets')->sole();
    $changes = json_decode((string) $changeset->changes, true);

    expect($this->calls)->toHaveCount(1)
        ->and($changeset->user_id)->toBe($admin->id)
        ->and($changeset->source)->toBe('chat')
        ->and($changeset->tool)->toBe('approval_test_write')
        ->and($changeset->conversation_id)->toBe('session_1')
        ->and($changeset->status)->toBe('applied')
        ->and($changes['products'])->toEqual([['product_id' => $product->id, 'sku' => $product->sku, 'previous_values' => $before, 'applied_values' => $before]]);
});

it('records nothing when the write tool reports an error', function (): void {
    approvalMode('auto');

    app(ToolRegistry::class)->disable('approval_test_write');

    app(ToolRegistry::class)->register(new class implements PimTool
    {
        /**
         * Bind the test tool to this chat.
         */
        public function register(ChatContext $context): Tool
        {
            return new class implements Tool
            {
                /**
                 * Return the registered tool name.
                 */
                public function name(): string
                {
                    return 'approval_test_write';
                }

                /**
                 * Describe the test tool.
                 */
                public function description(): string
                {
                    return 'fails';
                }

                /**
                 * Declare the test tool arguments.
                 */
                public function schema(JsonSchema $schema): array
                {
                    return [];
                }

                /**
                 * Run the fixture tool.
                 */
                public function handle(Request $request): string
                {
                    return json_encode(['error' => 'Permission denied']);
                }
            };
        }
    }, ['name' => 'approval_test_write', 'write' => true]);

    builtTool(approvalContext(approvalAdmin(type: 'all')), 'approval_test_write')->handle(new Request(['sku' => 'SKU-1']));

    expect(DB::table('ai_agent_changesets')->count())->toBe(0);
});

it('applies an approved proposal once and records it', function (): void {
    Event::fake([AiChangeApproved::class]);
    approvalMode('review');

    $admin = approvalAdmin(type: 'all');
    builtTool(approvalContext($admin), 'approval_test_write')->handle(new Request(['sku' => 'SKU-1']));
    $proposal = Proposal::query()->sole();

    $this->actingAs($admin, 'admin')
        ->postJson(route('ai-agent.proposals.approve', $proposal->id))
        ->assertOk()
        ->assertJsonPath('status', Proposal::STATUS_APPLIED)
        ->assertJsonPath('mutated', true);

    $this->postJson(route('ai-agent.proposals.approve', $proposal->id))->assertStatus(409)->assertJsonPath('status', 'applied');

    $changeset = DB::table('ai_agent_changesets')->sole();

    expect($this->calls->getArrayCopy())->toBe([['approval_test_write', ['sku' => 'SKU-1']]])
        ->and($proposal->fresh()->status)->toBe(Proposal::STATUS_APPLIED)
        ->and($proposal->fresh()->decided_at)->not->toBeNull()
        ->and($changeset->proposal_id)->toBe($proposal->id);

    Event::assertDispatchedTimes(AiChangeApproved::class, 1);
});

it('rejects a proposal without running it', function (): void {
    Event::fake([AiChangeRejected::class]);
    approvalMode('review');

    $admin = approvalAdmin(type: 'all');
    builtTool(approvalContext($admin), 'approval_test_write')->handle(new Request(['sku' => 'SKU-1']));
    $proposal = Proposal::query()->sole();

    $this->actingAs($admin, 'admin')
        ->postJson(route('ai-agent.proposals.reject', $proposal->id))
        ->assertOk()
        ->assertJsonPath('status', Proposal::STATUS_REJECTED);

    $this->postJson(route('ai-agent.proposals.approve', $proposal->id))->assertStatus(409)->assertJsonPath('status', 'rejected');

    expect($this->calls)->toHaveCount(0);

    Event::assertDispatched(AiChangeRejected::class);
});

it('hides another admin\'s proposal', function (string $action): void {
    approvalMode('review');

    builtTool(approvalContext(approvalAdmin(type: 'all')), 'approval_test_write')->handle(new Request(['sku' => 'SKU-1']));
    $proposal = Proposal::query()->sole();

    $this->actingAs(approvalAdmin(type: 'all'), 'admin')
        ->postJson(route("ai-agent.proposals.{$action}", $proposal->id))
        ->assertNotFound();

    expect($this->calls)->toHaveCount(0)
        ->and($proposal->fresh()->status)->toBe(Proposal::STATUS_PENDING);
})->with(['approve', 'reject']);

it('fails closed when the admin lost the tool permission after proposing', function (): void {
    approvalMode('review');

    $admin = approvalAdmin(['ai-agent', 'catalog.products', 'catalog.products.edit']);
    builtTool(approvalContext($admin), 'approval_test_write')->handle(new Request(['sku' => 'SKU-1']));
    $proposal = Proposal::query()->sole();

    $admin->role->update(['permissions' => ['ai-agent', 'catalog.products']]);

    $this->actingAs($admin->fresh(), 'admin')
        ->postJson(route('ai-agent.proposals.approve', $proposal->id))
        ->assertForbidden();

    expect($this->calls)->toHaveCount(0)
        ->and($proposal->fresh()->status)->toBe(Proposal::STATUS_PENDING);
});

it('refuses an expired proposal', function (): void {
    approvalMode('review');

    $admin = approvalAdmin(type: 'all');
    builtTool(approvalContext($admin), 'approval_test_write')->handle(new Request(['sku' => 'SKU-1']));
    $proposal = Proposal::query()->sole();
    $proposal->forceFill(['created_at' => now()->subHours(25)])->save();

    $this->actingAs($admin, 'admin')
        ->postJson(route('ai-agent.proposals.approve', $proposal->id))
        ->assertStatus(410)->assertJsonPath('status', 'expired');

    expect($this->calls)->toHaveCount(0)
        ->and($proposal->fresh()->status)->toBe(Proposal::STATUS_EXPIRED);
});

it('guards every agent chat route in the ACL', function (string $route): void {
    $keys = collect(config('acl'))->where('route', $route)->pluck('key');

    expect($keys)->toContain('ai-agent');
})->with(['ai-agent.proposals.approve', 'ai-agent.proposals.reject', 'ai-agent.chat.send-async', 'ai-agent.chat.reply', 'ai-agent.chat.reply.cancel']);

it('denies the proposal routes to an admin without chat access', function (): void {
    $proposal = Proposal::query()->create([
        'user_id'   => ($admin = approvalAdmin(['catalog.products']))->id,
        'tool'      => 'approval_test_write',
        'arguments' => [],
        'context'   => [],
        'status'    => Proposal::STATUS_PENDING,
    ]);

    $this->actingAs($admin, 'admin')
        ->postJson(route('ai-agent.proposals.approve', $proposal->id))
        ->assertForbidden();
});

it('rolls back every product of a multi-product agent changeset only with the bulk permission', function (): void {
    approvalMode('auto');

    $first = seedRequiredProductValues(Product::factory()->simple()->create());
    $second = seedRequiredProductValues(Product::factory()->simple()->create());
    $originals = [$first->id => $first->fresh()->values, $second->id => $second->fresh()->values];

    builtTool(approvalContext(approvalAdmin(type: 'all')), 'approval_test_write')->handle(new Request(['skus' => "{$first->sku},{$second->sku}", 'mark' => true, 'updated' => 2]));

    foreach ([$first, $second] as $product) {
        $values = $product->fresh()->values;
        $values['common']['later_edit'] = 'preserved';
        $originals[$product->id]['common']['later_edit'] = 'preserved';
        DB::table('products')->where('id', $product->id)->update(['values' => json_encode($values)]);
    }

    $changesetId = DB::table('ai_agent_changesets')->value('id');

    $this->actingAs(approvalAdmin(['ai-agent', 'ai-agent.dashboard', 'catalog.products', 'catalog.products.edit']), 'admin')
        ->postJson(route('ai-agent.dashboard.rollback', $changesetId))
        ->assertForbidden();

    $this->actingAs(approvalAdmin(['ai-agent', 'ai-agent.dashboard', 'catalog.products', 'catalog.products.edit', 'catalog.products.bulk_edit']), 'admin')
        ->postJson(route('ai-agent.dashboard.rollback', $changesetId))
        ->assertOk()
        ->assertJsonPath('affected', 2);

    expect($first->fresh()->values['common'] ?? [])->not->toHaveKey('ai_marker')
        ->and($second->fresh()->values['common'] ?? [])->not->toHaveKey('ai_marker')
        ->and($first->fresh()->values)->toEqual($originals[$first->id]);
});

it('wraps every configured write tool and no read tool', function (): void {
    approvalMode('auto');

    $registry = app(ToolRegistry::class);

    foreach ($registry->build(approvalContext(approvalAdmin(type: 'all'))) as $tool) {
        expect($tool instanceof GovernedWriteTool)->toBe($registry->metadata($tool->name())['write']);
    }
});

it('keeps saved approval cards as inert display data', function (): void {
    $proposal = ['id' => (string) Str::uuid(), 'tool' => 'update_product', 'label' => 'Update product', 'arguments' => ['sku' => 'SKU-1'], 'status' => 'applied'];

    expect(app(MessageDisplay::class)->normalize(['proposals' => [$proposal + ['_busy' => true]]]))
        ->toBe(['proposals' => [$proposal]]);
});

it('rejects a malformed saved approval card', function (array $proposal): void {
    $valid = ['id' => (string) Str::uuid(), 'tool' => 'update_product', 'label' => 'Update product', 'arguments' => []];

    expect(fn (): array => app(MessageDisplay::class)->normalize(['proposals' => [array_replace($valid, $proposal)]]))
        ->toThrow(ValidationException::class);
})->with([
    'non-uuid id'       => [['id' => '1']],
    'tool name'         => [['tool' => 'Update Product!']],
    'unknown status'    => [['status' => 'approved-by-ai']],
    'prototype key'     => [['arguments' => ['__proto__' => ['x' => 1]]]],
    'arguments as text' => [['arguments' => 'sku=1']],
]);

it('rejects more than twenty saved approval cards', function (): void {
    $proposals = array_map(fn (): array => ['id' => (string) Str::uuid(), 'tool' => 'update_product', 'label' => 'Update product', 'arguments' => []], range(1, 21));

    expect(fn (): array => app(MessageDisplay::class)->normalize(['proposals' => $proposals]))->toThrow(ValidationException::class);
});

it('counts actual writes even when the SKU list exceeds the undo limit', function (): void {
    approvalMode('auto');
    builtTool(approvalContext(approvalAdmin(type: 'all')), 'approval_test_write')->handle(new Request([
        'skus'    => implode(',', range(1, 101)),
        'updated' => 92,
    ]));

    $row = DB::table('ai_agent_changesets')->sole();
    expect((int) $row->affected_count)->toBe(92)
        ->and(json_decode($row->changes, true)['snapshot_truncated'])->toBeTrue();
});

it('rejects a conflicting undo before restoring any product', function (): void {
    approvalMode('auto');
    $admin = approvalAdmin(type: 'all');
    $first = seedRequiredProductValues(Product::factory()->simple()->create());
    $second = seedRequiredProductValues(Product::factory()->simple()->create());

    builtTool(approvalContext($admin), 'approval_test_write')->handle(new Request([
        'skus' => "{$first->sku},{$second->sku}", 'mark' => true, 'updated' => 2,
    ]));
    $values = $second->fresh()->values;
    $values['common']['ai_marker'] = 'manual';
    DB::table('products')->where('id', $second->id)->update(['values' => json_encode($values)]);

    $id = DB::table('ai_agent_changesets')->value('id');
    $this->actingAs($admin, 'admin')->postJson(route('ai-agent.dashboard.rollback', $id))->assertStatus(409);
    expect($first->fresh()->values['common']['ai_marker'])->toBe('changed')
        ->and($second->fresh()->values['common']['ai_marker'])->toBe('manual')
        ->and(DB::table('ai_agent_changesets')->value('status'))->toBe('applied');
});
