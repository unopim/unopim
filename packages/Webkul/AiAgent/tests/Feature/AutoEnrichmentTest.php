<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Webkul\AiAgent\DTOs\CredentialConfig;
use Webkul\AiAgent\Http\Client\AiApiClient;
use Webkul\AiAgent\Jobs\AutoEnrichProductJob;
use Webkul\AiAgent\Models\Changeset;
use Webkul\AiAgent\Services\ProductAutoEnricher;
use Webkul\Attribute\Models\Attribute;
use Webkul\Completeness\Models\CompletenessSetting;
use Webkul\Core\Models\Channel;
use Webkul\Core\Models\CoreConfig;
use Webkul\MagicAI\Models\MagicAIPlatform;
use Webkul\Notification\Events\NotificationEvent;
use Webkul\Product\Models\Product;
use Webkul\User\Models\Admin;

beforeEach(function (): void {
    MagicAIPlatform::query()->delete();

    MagicAIPlatform::create([
        'label'      => 'OpenAI',
        'provider'   => 'openai',
        'api_key'    => 'sk-test',
        'models'     => 'gpt-live-1,gpt-4o-mini',
        'status'     => true,
        'is_default' => true,
    ]);

    $this->product = Product::factory()->create();

    DB::table('products')->where('id', $this->product->id)->update([
        'values' => json_encode(['common' => ['sku' => $this->product->sku]]),
    ]);

    $this->admin = Admin::factory()->create();
    $this->aiCalls = new ArrayObject;
});

/**
 * Make the family require the given attributes on the default channel.
 *
 * @param  list<string>  $codes
 */
function requireForEnrichment(Product $product, array $codes): void
{
    $channelId = Channel::query()->where('code', 'default')->value('id');

    CompletenessSetting::query()->where('family_id', $product->attribute_family_id)->delete();

    foreach (Attribute::query()->whereIn('code', $codes)->pluck('id') as $attributeId) {
        CompletenessSetting::query()->create([
            'family_id'    => $product->attribute_family_id,
            'attribute_id' => $attributeId,
            'channel_id'   => $channelId,
        ]);
    }
}

/**
 * Answer every enrichment call with the given JSON and remember the calls.
 *
 * @param  array<string, mixed>  $reply
 */
function fakeEnrichmentReply(ArrayObject $calls, array $reply, int $tokens = 120): void
{
    $client = Mockery::mock(AiApiClient::class);
    $client->shouldReceive('configure')->andReturnUsing(function (CredentialConfig $config) use ($calls, $client): AiApiClient {
        $calls['model'] = $config->model;

        return $client;
    });
    $client->shouldReceive('chat')->andReturnUsing(function (array $messages) use ($calls, $reply, $tokens): array {
        if (isset($calls['during'])) {
            $calls['during']();
        }

        $calls['messages'] = $messages;
        $calls['count'] = ($calls['count'] ?? 0) + 1;

        return ['content' => json_encode($reply), 'tokensUsed' => $tokens, 'cachedTokens' => 0, 'raw' => []];
    });

    app()->instance(AiApiClient::class, $client);
}

/**
 * Read values persisted by the enrichment job.
 */
function storedValues(Product $product): array
{
    return json_decode((string) DB::table('products')->where('id', $product->id)->value('values'), true);
}

it('fills only the family\'s empty text attributes, each in its own scope, and builds the URL key', function (): void {
    Event::fake([NotificationEvent::class]);
    requireForEnrichment($this->product, ['name', 'description', 'url_key', 'product_number', 'price']);
    fakeEnrichmentReply($this->aiCalls, [
        'name'           => 'Organic Cotton Tee',
        'description'    => 'Soft organic cotton tee.',
        'product_number' => 'RCT-001',
        'price'          => '19.99',
        'status'         => '0',
    ]);

    $result = app(ProductAutoEnricher::class)->enrich($this->product->id, 'default', 'en_US', $this->admin->id);

    $values = storedValues($this->product);
    $prompt = $this->aiCalls['messages'][1]['content'];

    expect($result['status'])->toBe('applied')
        ->and($values['channel_locale_specific']['default']['en_US']['name'])->toBe('Organic Cotton Tee')
        ->and($values['channel_locale_specific']['default']['en_US']['description'])->toBe('Soft organic cotton tee.')
        ->and($values['common']['url_key'])->toBe('organic-cotton-tee')
        ->and($values['common'])->not->toHaveKey('product_number')
        ->and($values)->not->toHaveKey('locale_specific')
        ->and(json_encode($values))->not->toContain('19.99')
        ->and($prompt)->toContain('"name"')->toContain('"description"')
        ->and($prompt)->not->toContain('"product_number"')->not->toContain('"price"')
        ->and($this->aiCalls['model'])->toBe('gpt-4o-mini');
});

it('records the change with the previous values so it can be rolled back', function (): void {
    Event::fake([NotificationEvent::class]);
    requireForEnrichment($this->product, ['name']);
    fakeEnrichmentReply($this->aiCalls, ['name' => 'Organic Cotton Tee']);

    app(ProductAutoEnricher::class)->enrich($this->product->id, 'default', 'en_US', $this->admin->id);

    $changeset = Changeset::query()->where('source', Changeset::SOURCE_AUTO_ENRICHMENT)->sole();

    expect($changeset->user_id)->toBe($this->admin->id)
        ->and($changeset->getAttribute('changes')['products'][0]['product_id'])->toBe($this->product->id)
        ->and($changeset->getAttribute('changes')['products'][0]['previous_values'])->toBe(['common' => ['sku' => $this->product->sku]])
        ->and($changeset->description)->toBe(trans('ai-agent::app.changesets.auto-enrichment', ['sku' => $this->product->sku, 'fields' => 'name']));
});

it('records the tokens and tells the admin what is still missing', function (): void {
    Event::fake([NotificationEvent::class]);
    requireForEnrichment($this->product, ['name', 'price']);
    fakeEnrichmentReply($this->aiCalls, ['name' => 'Organic Cotton Tee'], tokens: 321);

    app(ProductAutoEnricher::class)->enrich($this->product->id, 'default', 'en_US', $this->admin->id);

    $priceLabel = Attribute::query()->where('code', 'price')->first()->name ?: 'price';

    expect((int) DB::table('ai_agent_token_usage')->where('user_id', $this->admin->id)->sum('tokens_used'))->toBe(321);

    Event::assertDispatched(NotificationEvent::class, fn (NotificationEvent $event): bool => $event->notificationData['user_ids'] === [$this->admin->id]
        && $event->notificationData['route'] === 'admin.catalog.products.edit'
        && $event->notificationData['route_params'] === ['id' => $this->product->id]
        && $event->notificationData['description'] === trans('ai-agent::app.auto-enrichment.applied-needs', [
            'sku' => $this->product->sku, 'count' => 1, 'fields' => $priceLabel,
        ]));
});

it('falls back to the default content fields when the family has no completeness settings', function (): void {
    Event::fake([NotificationEvent::class]);
    CompletenessSetting::query()->where('family_id', $this->product->attribute_family_id)->delete();
    fakeEnrichmentReply($this->aiCalls, ['meta_title' => 'Tee', 'product_number' => 'X-1']);

    app(ProductAutoEnricher::class)->enrich($this->product->id, 'default', 'en_US', $this->admin->id);

    expect(storedValues($this->product)['channel_locale_specific']['default']['en_US']['meta_title'])->toBe('Tee')
        ->and(storedValues($this->product)['common'])->not->toHaveKey('product_number');
});

it('skips the call and tells the admin when the daily token budget is used up', function (): void {
    Event::fake([NotificationEvent::class]);
    requireForEnrichment($this->product, ['name']);
    fakeEnrichmentReply($this->aiCalls, ['name' => 'Organic Cotton Tee']);

    CoreConfig::query()->updateOrCreate(
        ['code' => 'general.magic_ai.agentic_pim.daily_token_budget', 'channel_code' => null, 'locale_code' => null],
        ['value' => '100'],
    );
    DB::table('ai_agent_token_usage')->insert([
        'user_id'    => null, 'usage_date' => now()->toDateString(), 'tokens_used' => 150, 'request_count' => 1,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $result = app(ProductAutoEnricher::class)->enrich($this->product->id, 'default', 'en_US', $this->admin->id);

    expect($result['status'])->toBe('budget')
        ->and($this->aiCalls['count'] ?? 0)->toBe(0)
        ->and(storedValues($this->product))->toBe(['common' => ['sku' => $this->product->sku]]);

    Event::assertDispatched(NotificationEvent::class, fn (NotificationEvent $event): bool => $event->notificationData['description'] === trans('ai-agent::app.auto-enrichment.budget-exhausted', ['sku' => $this->product->sku, 'count' => 0, 'fields' => '']));
});

it('gives the URL key a suffix when another product already uses it', function (): void {
    Event::fake([NotificationEvent::class]);
    requireForEnrichment($this->product, ['name', 'url_key']);
    fakeEnrichmentReply($this->aiCalls, ['name' => 'Organic Cotton Tee']);

    $other = Product::factory()->create();
    DB::table('products')->where('id', $other->id)->update([
        'values' => json_encode(['common' => ['sku' => $other->sku, 'url_key' => 'organic-cotton-tee']]),
    ]);

    app(ProductAutoEnricher::class)->enrich($this->product->id, 'default', 'en_US', $this->admin->id);

    expect(storedValues($this->product)['common']['url_key'])->toBe('organic-cotton-tee-2');
});

it('does nothing and sends nothing when the required text is already filled', function (): void {
    Event::fake([NotificationEvent::class]);
    requireForEnrichment($this->product, ['name']);
    fakeEnrichmentReply($this->aiCalls, ['name' => 'Other']);

    DB::table('products')->where('id', $this->product->id)->update(['values' => json_encode([
        'common'                  => ['sku' => $this->product->sku],
        'channel_locale_specific' => ['default' => ['en_US' => ['name' => 'Existing']]],
    ])]);

    $result = app(ProductAutoEnricher::class)->enrich($this->product->id, 'default', 'en_US', $this->admin->id);

    expect($result['status'])->toBe('nothing')
        ->and($this->aiCalls['count'] ?? 0)->toBe(0);

    Event::assertNotDispatched(NotificationEvent::class);
});

it('reports a failed call to the admin without writing anything', function (): void {
    Event::fake([NotificationEvent::class]);
    requireForEnrichment($this->product, ['name']);

    $client = Mockery::mock(AiApiClient::class);
    $client->shouldReceive('configure')->andReturnSelf();
    $client->shouldReceive('chat')->andThrow(new RuntimeException('provider down'));
    app()->instance(AiApiClient::class, $client);

    $result = app(ProductAutoEnricher::class)->enrich($this->product->id, 'default', 'en_US', $this->admin->id);

    expect($result['status'])->toBe('failed')
        ->and(storedValues($this->product))->toBe(['common' => ['sku' => $this->product->sku]]);

    Event::assertDispatched(NotificationEvent::class, fn (NotificationEvent $event): bool => $event->notificationData['description'] === trans('ai-agent::app.auto-enrichment.failed', ['sku' => $this->product->sku, 'count' => 0, 'fields' => '']));
});

it('passes the creating admin to the job when a product is created', function (): void {
    CoreConfig::query()->updateOrCreate(
        ['code' => 'general.magic_ai.agentic_pim.auto_enrichment', 'channel_code' => null, 'locale_code' => null],
        ['value' => '1'],
    );
    Queue::fake();

    $this->actingAs($this->admin, 'admin');

    $product = Product::factory()->create();
    event('catalog.product.create.after', $product);

    Queue::assertPushed(AutoEnrichProductJob::class, function (AutoEnrichProductJob $job) use ($product): bool {
        $read = fn (string $property): mixed => (new ReflectionProperty($job, $property))->getValue($job);

        return $read('productId') === $product->id && $read('userId') === $this->admin->id;
    });
});

it('sends the SKU and other identifiers as context without generating them', function (): void {
    Event::fake([NotificationEvent::class]);
    requireForEnrichment($this->product, ['name']);
    fakeEnrichmentReply($this->aiCalls, ['name' => 'Organic Cotton Tee']);

    app(ProductAutoEnricher::class)->enrich($this->product->id, 'default', 'en_US', $this->admin->id);

    expect($this->aiCalls['messages'][1]['content'])->toContain($this->product->sku);
});

it('tells the admin to add details when the model returns nothing usable', function (): void {
    Event::fake([NotificationEvent::class]);
    requireForEnrichment($this->product, ['name', 'description']);
    fakeEnrichmentReply($this->aiCalls, ['name' => '', 'description' => '  ']);

    $result = app(ProductAutoEnricher::class)->enrich($this->product->id, 'default', 'en_US', $this->admin->id);

    expect($result['status'])->toBe('empty')
        ->and(Changeset::query()->where('source', Changeset::SOURCE_AUTO_ENRICHMENT)->count())->toBe(0);

    Event::assertDispatched(NotificationEvent::class, fn (NotificationEvent $event): bool => $event->notificationData['description'] === trans('ai-agent::app.auto-enrichment.not-enough-data', ['sku' => $this->product->sku, 'count' => 0, 'fields' => '']));
});

it('preserves edits made while the provider is generating text', function (): void {
    Event::fake([NotificationEvent::class]);
    requireForEnrichment($this->product, ['name', 'description']);
    $this->aiCalls['during'] = function (): void {
        $values = storedValues($this->product);
        $values['channel_locale_specific']['default']['en_US']['name'] = 'Manual';
        $values['common']['marker'] = 'Later edit';
        DB::table('products')->where('id', $this->product->id)->update(['values' => json_encode($values)]);
    };
    fakeEnrichmentReply($this->aiCalls, ['name' => 'Generated', 'description' => 'New description']);

    $result = app(ProductAutoEnricher::class)->enrich($this->product->id, 'default', 'en_US', $this->admin->id);
    $values = storedValues($this->product);
    expect($values['channel_locale_specific']['default']['en_US']['name'])->toBe('Manual')
        ->and($values['common']['marker'])->toBe('Later edit')
        ->and($result['applied'])->toBe(['description']);
});

it('skips queued enrichment when the creator becomes inactive', function (): void {
    CoreConfig::query()->updateOrCreate(
        ['code' => 'general.magic_ai.agentic_pim.auto_enrichment', 'channel_code' => null, 'locale_code' => null],
        ['value' => '1'],
    );
    $job = new AutoEnrichProductJob($this->product->id, userId: $this->admin->id);
    $this->admin->forceFill(['status' => false])->save();
    $service = Mockery::mock(ProductAutoEnricher::class);
    $service->shouldNotReceive('enrich');

    $job->handle($service);

    expect(Changeset::query()->count())->toBe(0);
});
