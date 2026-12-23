<?php

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Webkul\Attribute\Models\AttributeFamilyProxy;
use Webkul\Attribute\Models\AttributeProxy;
use Webkul\Completeness\Jobs\ProductCompletenessJob;
use Webkul\Completeness\Models\CompletenessSettingProxy;
use Webkul\Core\Models\ChannelProxy;
use Webkul\Core\Models\Locale;
use Webkul\Product\Models\Product;
use Webkul\Product\Models\ProductProxy;

beforeEach(function () {
    $this->loginAsAdmin();
});

/**
 * Ensure product completeness job processes products and saves scores
 */
it('calculates and stores completeness scores for a product', function () {
    $channel = ChannelProxy::first();
    $locale = $channel->locales()->first();

    $attribute = AttributeProxy::factory()->create([
        'type'              => 'text',
        'is_required'       => 1,
        'value_per_channel' => 1,
        'value_per_locale'  => 0,
    ]);

    $familyId = AttributeFamilyProxy::factory()->withMinimalAttributesForProductTypes()->create()->id;

    $product = ProductProxy::factory()->create([
        'attribute_family_id' => $familyId,
        'values'              => [
            'channel_specific' => [
                $channel->code => [
                    $attribute->code => 'Some Value',
                ],
            ],
        ],
    ]);

    CompletenessSettingProxy::factory()->create([
        'family_id'    => $familyId,
        'attribute_id' => $attribute->id,
        'channel_id'   => $channel->id,
    ]);

    ProductCompletenessJob::dispatchSync([$product->id]);

    $this->assertDatabaseHas('product_completeness', [
        'product_id' => $product->id,
        'channel_id' => $channel->id,
        'locale_id'  => $locale->id,
        'score'      => 100,
    ]);

    $this->assertDatabaseHas('products', [
        'id'                     => $product->id,
        'avg_completeness_score' => 100,
    ]);
});

it('calculates completeness correctly for localizable and non-localizable attributes across locales', function () {
    $channel = ChannelProxy::factory()->create(['code' => 'test_channel__']);

    if ($channel->locales()->count() !== 2) {
        $channel->locales()->attach(Locale::factory()->create(['status' => 1]));
    }

    $locales = $channel->refresh()->locales()->get();

    $locale1 = $locales[0];

    $locale2 = $locales[1];

    $nonLocalizable = AttributeProxy::factory()->create([
        'type'             => 'text',
        'is_required'      => 0,
        'value_per_locale' => 0,
        'value_per_channel'=> 0,
    ]);

    $localizable = AttributeProxy::factory()->create([
        'type'             => 'text',
        'is_required'      => 0,
        'value_per_locale' => 1,
        'value_per_channel'=> 1,
    ]);

    $familyId = AttributeFamilyProxy::factory()->withMinimalAttributesForProductTypes()->create()->id;

    $product = ProductProxy::factory()->create([
        'attribute_family_id' => $familyId,
        'values'              => [
            'channel_locale_specific' => [
                'test_channel__' => [
                    $locale1->code => [
                        $localizable->code => 'Value Locale 1',
                    ],
                    $locale2->code => [
                        // Missing value for locale 2
                    ],
                ],
            ],
            'common' => [
                $nonLocalizable->code => 'Non Localized Value',
            ],
        ],
    ]);

    foreach ([$nonLocalizable, $localizable] as $attribute) {
        CompletenessSettingProxy::factory()->create([
            'family_id'    => $familyId,
            'attribute_id' => $attribute->id,
            'channel_id'   => $channel->id,
        ]);
    }

    ProductCompletenessJob::dispatchSync([$product->id]);

    $this->assertDatabaseHas('product_completeness', [
        'product_id' => $product->id,
        'channel_id' => $channel->id,
        'locale_id'  => $locale1->id,
        'score'      => 100,
    ]);

    $this->assertDatabaseHas('product_completeness', [
        'product_id' => $product->id,
        'channel_id' => $channel->id,
        'locale_id'  => $locale2->id,
        'score'      => 50,
    ]);

    $this->assertDatabaseHas('products', [
        'id'                     => $product->id,
        'avg_completeness_score' => 75,
    ]);
});

it('counts a zero attribute value as filled', function (mixed $value) {
    $channel = ChannelProxy::first();
    $locale = $channel->locales()->first();

    $attribute = AttributeProxy::factory()->create([
        'type'              => 'text',
        'is_required'       => 0,
        'value_per_channel' => 0,
        'value_per_locale'  => 0,
    ]);

    $familyId = AttributeFamilyProxy::factory()->withMinimalAttributesForProductTypes()->create()->id;

    $product = ProductProxy::factory()->create([
        'attribute_family_id' => $familyId,
        'values'              => ['common' => [$attribute->code => $value]],
    ]);

    CompletenessSettingProxy::factory()->create([
        'family_id'    => $familyId,
        'attribute_id' => $attribute->id,
        'channel_id'   => $channel->id,
    ]);

    ProductCompletenessJob::dispatchSync([$product->id]);

    $this->assertDatabaseHas('product_completeness', [
        'product_id'    => $product->id,
        'channel_id'    => $channel->id,
        'locale_id'     => $locale->id,
        'score'         => 100,
        'missing_count' => 0,
    ]);
})->with([
    'string zero'  => ['0'],
    'integer zero' => [0],
]);

it('stamps score rows and moves updated_at only when the score changes', function (): void {
    $channel = ChannelProxy::first();

    $attribute = AttributeProxy::factory()->create([
        'type'              => 'text',
        'is_required'       => 1,
        'value_per_channel' => 1,
        'value_per_locale'  => 0,
    ]);

    $familyId = AttributeFamilyProxy::factory()->withMinimalAttributesForProductTypes()->create()->id;

    $product = ProductProxy::factory()->create(['attribute_family_id' => $familyId]);

    CompletenessSettingProxy::factory()->create([
        'family_id'    => $familyId,
        'attribute_id' => $attribute->id,
        'channel_id'   => $channel->id,
    ]);

    $this->travelTo(now()->subDays(10)->startOfSecond());
    $firstRun = now();

    ProductCompletenessJob::dispatchSync([$product->id]);

    $row = fn (): ?object => DB::table('product_completeness')
        ->where('product_id', $product->id)
        ->where('channel_id', $channel->id)
        ->first();

    expect($row()->score)->toBe(0)
        ->and($row()->created_at)->not->toBeNull()
        ->and(Carbon::parse($row()->updated_at)->equalTo($firstRun))->toBeTrue();

    $this->travelBack();

    ProductCompletenessJob::dispatchSync([$product->id]);

    expect(Carbon::parse($row()->updated_at)->equalTo($firstRun))->toBeTrue();

    $product->values = ['channel_specific' => [$channel->code => [$attribute->code => 'Filled']]];
    $product->saveQuietly();

    ProductCompletenessJob::dispatchSync([$product->id]);

    expect($row()->score)->toBe(100)
        ->and(Carbon::parse($row()->updated_at)->isAfter($firstRun->copy()->addDays(9)))->toBeTrue()
        ->and(Carbon::parse($row()->created_at)->equalTo($firstRun))->toBeTrue();
});

it('announces completeness recalculation only when a product score changes', function (): void {
    $channel = ChannelProxy::first();

    $attribute = AttributeProxy::factory()->create([
        'type'              => 'text',
        'is_required'       => 1,
        'value_per_channel' => 1,
        'value_per_locale'  => 0,
    ]);

    $familyId = AttributeFamilyProxy::factory()->withMinimalAttributesForProductTypes()->create()->id;

    $product = ProductProxy::factory()->create(['attribute_family_id' => $familyId]);

    CompletenessSettingProxy::factory()->create([
        'family_id'    => $familyId,
        'attribute_id' => $attribute->id,
        'channel_id'   => $channel->id,
    ]);

    Event::fake(['completeness.product.calculate.after']);

    ProductCompletenessJob::dispatchSync([$product->id]);

    Event::assertDispatched('completeness.product.calculate.after');

    Event::fake(['completeness.product.calculate.after']);

    ProductCompletenessJob::dispatchSync([$product->id]);

    Event::assertNotDispatched('completeness.product.calculate.after');
});

it('does not announce completeness recalculation when an unconfigured channel has no rows to delete', function (): void {
    $configuredChannel = ChannelProxy::first();
    ChannelProxy::factory()->create();

    $attribute = AttributeProxy::factory()->create([
        'type'              => 'text',
        'is_required'       => 1,
        'value_per_channel' => 1,
        'value_per_locale'  => 0,
    ]);

    $familyId = AttributeFamilyProxy::factory()->withMinimalAttributesForProductTypes()->create()->id;

    $product = ProductProxy::factory()->create(['attribute_family_id' => $familyId]);

    CompletenessSettingProxy::factory()->create([
        'family_id'    => $familyId,
        'attribute_id' => $attribute->id,
        'channel_id'   => $configuredChannel->id,
    ]);

    Event::fake(['completeness.product.calculate.after']);

    ProductCompletenessJob::dispatchSync([$product->id]);

    Event::assertDispatched('completeness.product.calculate.after');

    Event::fake(['completeness.product.calculate.after']);

    ProductCompletenessJob::dispatchSync([$product->id]);

    Event::assertNotDispatched('completeness.product.calculate.after');
});
