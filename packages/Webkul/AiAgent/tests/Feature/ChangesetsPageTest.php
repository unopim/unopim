<?php

use Illuminate\Support\Facades\DB;
use Webkul\AiAgent\Models\Changeset;
use Webkul\Product\Models\Product;
use Webkul\User\Models\Admin;
use Webkul\User\Models\Role;

/**
 * Create an admin for the changeset grid.
 */
function changesetsAdmin(array $permissions): Admin
{
    return Admin::factory()->create([
        'role_id' => Role::factory()->create(['permission_type' => 'custom', 'permissions' => $permissions])->id,
    ]);
}

/**
 * Insert a changeset for the grid.
 */
function seedChangeset(string $status, string $description, ?int $userId = null): int
{
    return DB::table('ai_agent_changesets')->insertGetId([
        'user_id'        => $userId,
        'description'    => $description,
        'source'         => Changeset::SOURCE_AUTO_ENRICHMENT,
        'changes'        => json_encode(['product_id' => 1, 'previous_values' => ['common' => ['sku' => 'x']]]),
        'status'         => $status,
        'affected_count' => 1,
        'created_at'     => now(),
        'updated_at'     => now(),
    ]);
}

/**
 * Fetch the changeset grid records.
 */
function changesetsGrid(): array
{
    return test()->getJson(route('ai-agent.changesets.index'), ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()
        ->json('records');
}

beforeEach(function (): void {
    DB::table('ai_agent_changesets')->delete();
});

it('shows the AI changes page to admins with AI dashboard access', function (): void {
    $this->actingAs(changesetsAdmin(['dashboard', 'ai-agent', 'ai-agent.dashboard']), 'admin')
        ->get(route('ai-agent.changesets.index'))
        ->assertOk()
        ->assertSeeText(trans('ai-agent::app.changesets.index.title'));
});

it('refuses the AI changes page without AI dashboard access', function (): void {
    $this->actingAs(changesetsAdmin(['dashboard', 'ai-agent']), 'admin')
        ->get(route('ai-agent.changesets.index'))
        ->assertForbidden();
});

it('lists AI changes with who made them and offers undo only for applied ones', function (): void {
    $admin = changesetsAdmin(['dashboard', 'ai-agent', 'ai-agent.dashboard', 'catalog', 'catalog.products', 'catalog.products.edit']);

    $applied = seedChangeset(Changeset::STATUS_APPLIED, 'Auto-enrichment of TEE', $admin->id);
    $undone = seedChangeset(Changeset::STATUS_ROLLED_BACK, 'Earlier change');

    $this->actingAs($admin, 'admin');

    $records = collect(changesetsGrid())->keyBy('id');

    expect($records)->toHaveCount(2)
        ->and($records[$applied]['description'])->toBe('Auto-enrichment of TEE')
        ->and($records[$applied]['user_name'])->toBe($admin->name)
        ->and(collect($records[$applied]['actions'])->pluck('url'))->toContain(route('ai-agent.dashboard.rollback', $applied))
        ->and($records[$undone]['actions'])->toBe([]);
});

it('hides undo from admins who cannot edit products', function (): void {
    $id = seedChangeset(Changeset::STATUS_APPLIED, 'AI edit');

    $this->actingAs(changesetsAdmin(['dashboard', 'ai-agent', 'ai-agent.dashboard']), 'admin');

    expect(collect(changesetsGrid())->firstWhere('id', $id)['actions'])->toBe([]);
});

it('escapes change descriptions in the grid', function (): void {
    $admin = changesetsAdmin(['dashboard', 'ai-agent', 'ai-agent.dashboard']);

    $id = seedChangeset(Changeset::STATUS_APPLIED, '<img src=x onerror=alert(1)>');

    $this->actingAs($admin, 'admin');

    expect(collect(changesetsGrid())->firstWhere('id', $id)['description'])
        ->not->toContain('<img');
});

it('confirms an undo with a message the grid can show', function (): void {
    $product = Product::factory()->simple()->create();

    $id = DB::table('ai_agent_changesets')->insertGetId([
        'description'    => 'AI edit',
        'changes'        => json_encode(['product_id' => $product->id, 'applied_values' => (array) $product->fresh()->values, 'previous_values' => ['common' => ['sku' => $product->sku]]]),
        'status'         => Changeset::STATUS_APPLIED,
        'affected_count' => 1,
        'created_at'     => now(),
        'updated_at'     => now(),
    ]);

    $this->actingAs(changesetsAdmin(['dashboard', 'ai-agent', 'ai-agent.dashboard', 'catalog', 'catalog.products', 'catalog.products.edit']), 'admin')
        ->postJson(route('ai-agent.dashboard.rollback', $id))
        ->assertOk()
        ->assertJsonPath('rolled_back', true)
        ->assertJsonPath('message', trans('ai-agent::app.changesets.rolled-back', ['count' => 1]));
});

it('explains a failed undo with a message the grid can show', function (): void {
    $this->actingAs(changesetsAdmin(['dashboard', 'ai-agent', 'ai-agent.dashboard', 'catalog', 'catalog.products', 'catalog.products.edit']), 'admin')
        ->postJson(route('ai-agent.dashboard.rollback', 999999))
        ->assertNotFound()
        ->assertJsonPath('message', trans('ai-agent::app.changesets.not-found'));
});

it('leaves legacy changesets untouched when their applied values are unknown', function (): void {
    $product = Product::factory()->simple()->create()->fresh();
    $id = seedChangeset(Changeset::STATUS_APPLIED, 'Legacy edit');
    DB::table('ai_agent_changesets')->where('id', $id)->update([
        'changes' => json_encode(['product_id' => $product->id, 'previous_values' => []]),
    ]);

    $this->actingAs(changesetsAdmin(['dashboard', 'ai-agent', 'ai-agent.dashboard', 'catalog', 'catalog.products', 'catalog.products.edit']), 'admin')
        ->postJson(route('ai-agent.dashboard.rollback', $id))
        ->assertStatus(409);

    expect($product->fresh()->values)->toBe($product->values)
        ->and(DB::table('ai_agent_changesets')->where('id', $id)->value('status'))->toBe(Changeset::STATUS_APPLIED);
});
