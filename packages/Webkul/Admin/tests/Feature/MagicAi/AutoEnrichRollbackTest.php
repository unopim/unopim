<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Webkul\AiAgent\DTOs\ImageProductContext;
use Webkul\AiAgent\Jobs\AutoEnrichProductJob;
use Webkul\AiAgent\Services\EnrichmentService;
use Webkul\MagicAI\Repository\MagicAIPlatformRepository;
use Webkul\Product\Models\Product;
use Webkul\User\Models\Admin;
use Webkul\User\Models\Role;

beforeEach(function (): void {
    Http::preventStrayRequests();

    $this->actingAs(Admin::factory()->create([
        'role_id' => Role::factory()->create(['permission_type' => 'all'])->id,
    ]), 'admin');
});

/**
 * Run the auto-enrich job against a fake AI platform that returns the given fields, calling $duringGeneration while it responds.
 *
 * @param  array<string, string>  $generated
 */
function runAutoEnrich(Product $product, array $generated, ?Closure $duringGeneration = null): void
{
    $platformRepository = Mockery::mock(MagicAIPlatformRepository::class);
    $platformRepository->shouldReceive('getActiveDefault')->andReturn((object) [
        'id'         => 1,
        'label'      => 'Fake',
        'provider'   => 'openai',
        'api_url'    => 'https://api.openai.com/v1',
        'api_key'    => 'sk-test',
        'model_list' => ['gpt-4o-mini'],
    ]);

    $enrichmentService = Mockery::mock(EnrichmentService::class);
    $enrichmentService->shouldReceive('enrich')->once()->andReturnUsing(function () use ($generated, $duringGeneration): ImageProductContext {
        $duringGeneration?->__invoke();

        return new ImageProductContext(enrichment: $generated);
    });

    (new AutoEnrichProductJob($product->id, 'en_US', 'default'))->handle($enrichmentService, $platformRepository);
}

/**
 * Read the product's stored values straight from the database.
 */
function storedProductValues(int $productId): array
{
    return json_decode((string) DB::table('products')->where('id', $productId)->value('values'), true);
}

/**
 * Roll back the latest auto-enrich changeset through the dashboard route.
 */
function rollBackLatestAutoEnrich(): TestResponse
{
    return test()->postJson(route('ai-agent.dashboard.rollback', DB::table('ai_agent_changesets')->latest('id')->value('id')))
        ->assertOk()
        ->assertJsonPath('affected', 1);
}

it('stores the values from before the change in the auto-enrich changeset', function (): void {
    $product = Product::factory()->simple()->withInitialValues()->create();

    runAutoEnrich($product, ['name' => 'AI name', 'description' => '<p>AI description</p>']);

    $changes = json_decode((string) DB::table('ai_agent_changesets')->latest('id')->value('changes'), true);

    expect($changes['product_id'])->toBe($product->id)
        ->and($changes['previous_values'])->toEqual([
            'channel' => 'default',
            'locale'  => 'en_US',
            'values'  => ['name' => null, 'description' => null],
        ]);
});

it('restores the product values when the auto-enrich changeset is rolled back', function (): void {
    $product = Product::factory()->simple()->withInitialValues()->create();

    $before = storedProductValues($product->id);

    runAutoEnrich($product, ['name' => 'AI name', 'description' => '<p>AI description</p>']);

    expect(storedProductValues($product->id)['channel_locale_specific']['default']['en_US']['name'])->toBe('AI name');

    $changesetId = DB::table('ai_agent_changesets')->latest('id')->value('id');

    $this->postJson(route('ai-agent.dashboard.rollback', $changesetId))
        ->assertOk()
        ->assertJsonPath('affected', 1)
        ->assertJsonPath('restored', ['name', 'description'])
        ->assertJsonPath('skipped', []);

    expect(storedProductValues($product->id))->toBe($before)
        ->and(DB::table('ai_agent_changesets')->where('id', $changesetId)->value('status'))->toBe('rolled_back');
});

it('keeps edits made after the enrichment when the changeset is rolled back', function (): void {
    $product = Product::factory()->simple()->withInitialValues()->create();

    runAutoEnrich($product, ['name' => 'AI name', 'description' => '<p>AI description</p>']);

    $values = storedProductValues($product->id);
    $values['common']['color'] = 'red';
    $values['channel_locale_specific']['default']['fr_FR']['name'] = 'Nom manuel';
    DB::table('products')->where('id', $product->id)->update(['values' => json_encode($values)]);

    rollBackLatestAutoEnrich();

    $after = storedProductValues($product->id);

    expect($after['common']['color'])->toBe('red')
        ->and($after['channel_locale_specific']['default']['fr_FR']['name'])->toBe('Nom manuel')
        ->and($after['channel_locale_specific']['default'])->not->toHaveKey('en_US');
});

it('keeps the existing name when only the description was generated', function (): void {
    $product = Product::factory()->simple()->withInitialValues()->create();

    $values = storedProductValues($product->id);
    $values['channel_locale_specific']['default']['en_US']['name'] = 'Existing name';
    DB::table('products')->where('id', $product->id)->update(['values' => json_encode($values)]);

    runAutoEnrich($product, ['description' => '<p>AI description</p>']);

    $changes = json_decode((string) DB::table('ai_agent_changesets')->latest('id')->value('changes'), true);

    expect($changes['previous_values']['values'])->toBe(['description' => null]);

    rollBackLatestAutoEnrich();

    expect(storedProductValues($product->id)['channel_locale_specific']['default']['en_US'])->toBe(['name' => 'Existing name']);
});

it('keeps an ai value someone edited after the enrichment', function (): void {
    $product = Product::factory()->simple()->withInitialValues()->create();

    runAutoEnrich($product, ['name' => 'AI name', 'description' => '<p>AI description</p>']);

    $values = storedProductValues($product->id);
    $values['channel_locale_specific']['default']['en_US']['name'] = 'Edited by hand';
    DB::table('products')->where('id', $product->id)->update(['values' => json_encode($values)]);

    rollBackLatestAutoEnrich()
        ->assertJsonPath('restored', ['description'])
        ->assertJsonPath('skipped', ['name']);

    expect(storedProductValues($product->id)['channel_locale_specific']['default']['en_US'])->toBe(['name' => 'Edited by hand']);
});

it('puts back an existing empty description when the changeset is rolled back', function (): void {
    $product = Product::factory()->simple()->withInitialValues()->create();

    $values = storedProductValues($product->id);
    $values['channel_locale_specific']['default']['en_US']['description'] = '';
    DB::table('products')->where('id', $product->id)->update(['values' => json_encode($values)]);

    runAutoEnrich($product, ['description' => '<p>AI description</p>']);

    expect(storedProductValues($product->id)['channel_locale_specific']['default']['en_US']['description'])->toBe('<p>AI description</p>');

    rollBackLatestAutoEnrich()->assertJsonPath('restored', ['description']);

    expect(storedProductValues($product->id)['channel_locale_specific']['default']['en_US'])->toBe(['description' => '']);
});

it('rolls back descriptions wrapped in paragraphs by the editor when an unrelated field was saved', function (): void {
    $product = Product::factory()->simple()->withInitialValues()->create();

    runAutoEnrich($product, [
        'description'       => 'AI description',
        'short_description' => 'AI short description',
    ]);

    $values = storedProductValues($product->id);
    $values['channel_locale_specific']['default']['en_US']['description'] = '<p>AI description</p>';
    $values['channel_locale_specific']['default']['en_US']['short_description'] = '<p>AI short description</p>';
    $values['channel_locale_specific']['default']['en_US']['url_key'] = 'changed-url-key';
    $values['channel_locale_specific']['default']['en_US']['price'] = ['USD' => '99'];
    DB::table('products')->where('id', $product->id)->update(['values' => json_encode($values)]);

    rollBackLatestAutoEnrich()
        ->assertJsonPath('restored', ['description', 'short_description'])
        ->assertJsonPath('skipped', []);

    $after = storedProductValues($product->id)['channel_locale_specific']['default']['en_US'];

    expect($after)->not->toHaveKey('description')
        ->and($after)->not->toHaveKey('short_description')
        ->and($after['url_key'])->toBe('changed-url-key')
        ->and($after['price'])->toBe(['USD' => '99']);
});

it('keeps a description with deliberate formatting edits instead of rolling it back', function (): void {
    $product = Product::factory()->simple()->withInitialValues()->create();

    runAutoEnrich($product, ['name' => 'AI name', 'description' => 'AI description']);

    $values = storedProductValues($product->id);
    $values['channel_locale_specific']['default']['en_US']['description'] = '<p><strong>AI description</strong></p>';
    DB::table('products')->where('id', $product->id)->update(['values' => json_encode($values)]);

    rollBackLatestAutoEnrich()
        ->assertJsonPath('restored', ['name'])
        ->assertJsonPath('skipped', ['description']);

    expect(storedProductValues($product->id)['channel_locale_specific']['default']['en_US']['description'])->toBe('<p><strong>AI description</strong></p>');
});

it('keeps an edit saved while the provider was generating', function (): void {
    $product = Product::factory()->simple()->withInitialValues()->create();

    runAutoEnrich($product, ['description' => '<p>AI description</p>'], function () use ($product): void {
        $values = storedProductValues($product->id);
        $values['common']['color'] = 'red';
        $values['channel_locale_specific']['default']['en_US']['name'] = 'Saved meanwhile';
        DB::table('products')->where('id', $product->id)->update(['values' => json_encode($values)]);
    });

    $after = storedProductValues($product->id);

    expect($after['common']['color'])->toBe('red')
        ->and($after['channel_locale_specific']['default']['en_US'])->toBe([
            'name'        => 'Saved meanwhile',
            'description' => '<p>AI description</p>',
        ]);
});

it('returns a translated message when the changeset is missing or already rolled back', function (): void {
    $this->postJson(route('ai-agent.dashboard.rollback', PHP_INT_MAX))
        ->assertNotFound()
        ->assertJsonPath('message', trans('ai-agent::app.common.rollback-not-found'));
});

it('refuses the rollback and keeps the changeset applied when nothing can be restored', function (Closure $breakChangeset): void {
    $product = Product::factory()->simple()->withInitialValues()->create();

    runAutoEnrich($product, ['name' => 'AI name']);

    $changesetId = DB::table('ai_agent_changesets')->latest('id')->value('id');

    $breakChangeset($product, $changesetId);

    $this->postJson(route('ai-agent.dashboard.rollback', $changesetId))
        ->assertUnprocessable()
        ->assertJsonPath('message', trans('ai-agent::app.common.rollback-nothing-restored'));

    expect(DB::table('ai_agent_changesets')->where('id', $changesetId)->value('status'))->toBe('applied');
})->with([
    'product deleted' => [function (Product $product): void {
        DB::table('products')->where('id', $product->id)->delete();
    }],
    'changeset without stored values' => [function (Product $product, int $changesetId): void {
        $changes = json_decode((string) DB::table('ai_agent_changesets')->where('id', $changesetId)->value('changes'), true);
        unset($changes['previous_values']);
        DB::table('ai_agent_changesets')->where('id', $changesetId)->update(['changes' => json_encode($changes)]);
    }],
]);
