<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\Tools\Request;
use Webkul\AiAgent\Chat\ChatContext;
use Webkul\AiAgent\Chat\Tools\UpdateProduct;
use Webkul\AiAgent\Jobs\TranslateProductValuesJob;
use Webkul\Attribute\Models\Attribute;
use Webkul\Core\Models\Channel;
use Webkul\Core\Models\Locale;
use Webkul\Product\Models\Product;

/**
 * Runs `update_product` against a real product to prove where locale-scoped
 * values land: the explicit `locale` argument, the conversation locale as
 * fallback, and locale maps, each checked against the active locales.
 */
beforeEach(function (): void {
    Queue::fake();

    $this->editPermissions = ['catalog', 'catalog.products', 'catalog.products.edit'];

    Locale::whereIn('code', ['en_US', 'de_DE'])->update(['status' => 1]);

    $this->inactiveLocale = Locale::where('status', 0)->value('code');

    $this->product = Product::factory()->simple()->create();

    $this->localeAttribute = Attribute::factory()->create([
        'type'              => 'textarea',
        'value_per_locale'  => true,
        'value_per_channel' => false,
    ]);

    $familyGroupId = DB::table('attribute_family_group_mappings')
        ->where('attribute_family_id', $this->product->attribute_family_id)
        ->value('id');

    DB::table('attribute_group_mappings')->insert([
        'attribute_id'              => $this->localeAttribute->id,
        'attribute_family_group_id' => $familyGroupId,
        'position'                  => 999,
    ]);

    $this->channelLocaleAttribute = Attribute::factory()->create([
        'type'              => 'textarea',
        'value_per_locale'  => true,
        'value_per_channel' => true,
    ]);

    DB::table('attribute_group_mappings')->insert([
        'attribute_id'              => $this->channelLocaleAttribute->id,
        'attribute_family_group_id' => $familyGroupId,
        'position'                  => 1000,
    ]);
});

/**
 * Run the update_product tool with the given arguments and decode its JSON answer.
 *
 * @param  array<string, mixed>  $arguments
 * @return array<string, mixed>
 */
function runUpdateProductLocaleTool(ChatContext $context, array $arguments): array
{
    return json_decode(
        app(UpdateProduct::class)->register($context)->handle(new Request($arguments)),
        true,
        512,
        JSON_THROW_ON_ERROR
    );
}

it('writes a per-locale value to the explicitly requested locale and leaves en_US alone', function (): void {
    $code = $this->localeAttribute->code;

    $this->product->forceFill(['values' => ['locale_specific' => ['en_US' => [$code => 'English copy']]]])->save();

    $result = runUpdateProductLocaleTool(aiAgentToolContext($this->editPermissions), [
        'sku'          => $this->product->sku,
        'changes_json' => json_encode([$code => 'Deutscher Text']),
        'locale'       => 'de_DE',
    ]);

    $values = $this->product->fresh()->values;

    expect($result['result']['updated'])->toBe(1)
        ->and($values['locale_specific']['de_DE'][$code])->toBe('Deutscher Text')
        ->and($values['locale_specific']['en_US'][$code])->toBe('English copy');
});

it('writes to the page locale without queueing translation when it is not the default locale', function (): void {
    $code = $this->localeAttribute->code;

    $this->product->forceFill(['values' => ['locale_specific' => ['en_US' => [$code => 'English copy']]]])->save();

    runUpdateProductLocaleTool(aiAgentToolContext($this->editPermissions, 'de_DE', localeFromPage: true), [
        'sku'          => $this->product->sku,
        'changes_json' => json_encode([$code => 'Deutscher Text']),
    ]);

    $values = $this->product->fresh()->values;

    expect($values['locale_specific']['de_DE'][$code])->toBe('Deutscher Text')
        ->and($values['locale_specific']['en_US'][$code])->toBe('English copy');

    Queue::assertNotPushed(TranslateProductValuesJob::class);
});

it('does not queue translation for an edit made on an en_US page', function (): void {
    $code = $this->localeAttribute->code;

    runUpdateProductLocaleTool(aiAgentToolContext($this->editPermissions, 'en_US', localeFromPage: true), [
        'sku'          => $this->product->sku,
        'changes_json' => json_encode([$code => 'English text']),
    ]);

    expect($this->product->fresh()->values['locale_specific']['en_US'][$code])->toBe('English text');

    Queue::assertNotPushed(TranslateProductValuesJob::class);
});

it('queues translation when the chat has no page scope and no locale is given', function (): void {
    $code = $this->localeAttribute->code;

    runUpdateProductLocaleTool(aiAgentToolContext($this->editPermissions), [
        'sku'          => $this->product->sku,
        'changes_json' => json_encode([$code => 'Default text']),
    ]);

    Queue::assertPushed(TranslateProductValuesJob::class);
});

it('does not queue translation when a locale is named explicitly', function (): void {
    runUpdateProductLocaleTool(aiAgentToolContext($this->editPermissions), [
        'sku'          => $this->product->sku,
        'changes_json' => json_encode([$this->localeAttribute->code => 'Deutscher Text']),
        'locale'       => 'de_DE',
    ]);

    Queue::assertNotPushed(TranslateProductValuesJob::class);
});

it('rejects an inactive explicit locale and leaves the product unchanged', function (): void {
    $before = $this->product->fresh()->values;

    $result = runUpdateProductLocaleTool(aiAgentToolContext($this->editPermissions), [
        'sku'          => $this->product->sku,
        'changes_json' => json_encode([$this->localeAttribute->code => 'Text']),
        'locale'       => $this->inactiveLocale,
    ]);

    expect($result['error'])->toContain($this->inactiveLocale)
        ->and($result['active_locales'])->toContain('en_US', 'de_DE')
        ->and($this->product->fresh()->values)->toEqual($before);
});

it('rejects an inactive conversation locale from the page instead of writing to it', function (): void {
    $before = $this->product->fresh()->values;

    $result = runUpdateProductLocaleTool(aiAgentToolContext($this->editPermissions, $this->inactiveLocale), [
        'sku'          => $this->product->sku,
        'changes_json' => json_encode([$this->localeAttribute->code => 'Text']),
    ]);

    expect($result['error'])->toContain($this->inactiveLocale)
        ->and($result['active_locales'])->toContain('en_US', 'de_DE')
        ->and($this->product->fresh()->values)->toEqual($before);
});

it('updates price and status when the conversation locale is inactive', function (): void {
    $priceAttribute = Attribute::factory()->create([
        'type'              => 'price',
        'value_per_locale'  => false,
        'value_per_channel' => false,
    ]);

    DB::table('attribute_group_mappings')->insert([
        'attribute_id'              => $priceAttribute->id,
        'attribute_family_group_id' => DB::table('attribute_family_group_mappings')
            ->where('attribute_family_id', $this->product->attribute_family_id)
            ->value('id'),
        'position'                  => 1001,
    ]);

    $this->product->forceFill(['status' => 0])->save();

    $result = runUpdateProductLocaleTool(aiAgentToolContext($this->editPermissions, $this->inactiveLocale), [
        'sku'          => $this->product->sku,
        'changes_json' => json_encode([$priceAttribute->code => 29.99, 'status' => 'active']),
    ]);

    $product = $this->product->fresh();

    expect($result['result']['updated'])->toBe(1)
        ->and($result['result']['errors'])->toBeNull()
        ->and((int) $product->status)->toBe(1)
        ->and($product->values['common'][$priceAttribute->code])->toContain('29.99');
});

it('writes every entry of a locale map whose keys are all active locales', function (): void {
    $code = $this->localeAttribute->code;

    runUpdateProductLocaleTool(aiAgentToolContext($this->editPermissions), [
        'sku'          => $this->product->sku,
        'changes_json' => json_encode([$code => ['en_US' => 'English', 'de_DE' => 'Deutsch']]),
    ]);

    $values = $this->product->fresh()->values;

    expect($values['locale_specific']['en_US'][$code])->toBe('English')
        ->and($values['locale_specific']['de_DE'][$code])->toBe('Deutsch');
});

it('rejects a locale map with an unknown key, names the key and writes nothing', function (): void {
    $code = $this->localeAttribute->code;

    $result = runUpdateProductLocaleTool(aiAgentToolContext($this->editPermissions), [
        'sku'          => $this->product->sku,
        'changes_json' => json_encode([$code => ['de_DE' => 'x', 'typo' => 'y']]),
    ]);

    expect($result['result']['updated'])->toBe(0)
        ->and($result['result']['errors'])->toHaveCount(1)
        ->and($result['result']['errors'][0])->toContain('typo')
        ->and($result['result']['errors'][0])->toContain('active locales')
        ->and(data_get($this->product->fresh()->values, "locale_specific.de_DE.{$code}"))->toBeNull();
});

it('writes a channel and locale attribute only under channels that have the target locale', function (): void {
    $code = $this->channelLocaleAttribute->code;

    $withLocale = Channel::factory()->create();
    $withLocale->locales()->sync([Locale::where('code', 'de_DE')->value('id')]);

    $withoutLocale = Channel::factory()->create();
    $withoutLocale->locales()->sync([Locale::where('code', 'en_US')->value('id')]);

    $result = runUpdateProductLocaleTool(aiAgentToolContext($this->editPermissions), [
        'sku'          => $this->product->sku,
        'changes_json' => json_encode([$code => 'Deutscher Text']),
        'locale'       => 'de_DE',
    ]);

    $values = $this->product->fresh()->values;

    expect($result['result']['updated'])->toBe(1)
        ->and($values['channel_locale_specific'][$withLocale->code]['de_DE'][$code])->toBe('Deutscher Text')
        ->and(isset($values['channel_locale_specific'][$withoutLocale->code]))->toBeFalse();
});

it('writes a locale map entry only under channels that have that locale', function (): void {
    $code = $this->channelLocaleAttribute->code;

    $withLocale = Channel::factory()->create();
    $withLocale->locales()->sync([Locale::where('code', 'de_DE')->value('id')]);

    $withoutLocale = Channel::factory()->create();
    $withoutLocale->locales()->sync([Locale::where('code', 'en_US')->value('id')]);

    runUpdateProductLocaleTool(aiAgentToolContext($this->editPermissions), [
        'sku'          => $this->product->sku,
        'changes_json' => json_encode([$code => ['de_DE' => 'Deutsch']]),
    ]);

    $values = $this->product->fresh()->values;

    expect($values['channel_locale_specific'][$withLocale->code]['de_DE'][$code])->toBe('Deutsch')
        ->and(isset($values['channel_locale_specific'][$withoutLocale->code]['de_DE']))->toBeFalse();
});

it('reports an error instead of writing when no channel has the target locale', function (): void {
    $code = $this->channelLocaleAttribute->code;

    DB::table('channel_locales')->where('locale_id', Locale::where('code', 'de_DE')->value('id'))->delete();

    $result = runUpdateProductLocaleTool(aiAgentToolContext($this->editPermissions), [
        'sku'          => $this->product->sku,
        'changes_json' => json_encode([$code => 'Deutscher Text']),
        'locale'       => 'de_DE',
    ]);

    expect($result['result']['updated'])->toBe(0)
        ->and($result['result']['errors'][0])->toContain('not enabled on any channel')
        ->and(data_get($this->product->fresh()->values, 'channel_locale_specific'))->toBeEmpty();
});

it('reports an error for a locale map entry when no channel has that locale', function (): void {
    $code = $this->channelLocaleAttribute->code;

    DB::table('channel_locales')->where('locale_id', Locale::where('code', 'de_DE')->value('id'))->delete();

    $result = runUpdateProductLocaleTool(aiAgentToolContext($this->editPermissions), [
        'sku'          => $this->product->sku,
        'changes_json' => json_encode([$code => ['de_DE' => 'Deutsch']]),
    ]);

    expect($result['result']['updated'])->toBe(0)
        ->and($result['result']['errors'][0])->toContain('de_DE')->toContain('not enabled on any channel')
        ->and(data_get($this->product->fresh()->values, 'channel_locale_specific'))->toBeEmpty();
});

it('rejects an array for a text attribute without counting the SKU as updated', function (): void {
    $code = $this->localeAttribute->code;
    $before = $this->product->fresh()->values;

    $result = runUpdateProductLocaleTool(aiAgentToolContext($this->editPermissions), [
        'sku'          => $this->product->sku,
        'changes_json' => json_encode([$code => ['nested' => 'value']]),
    ]);

    expect($result['result']['updated'])->toBe(0)
        ->and($result['result']['errors'][0])->toContain('expected string but got array')
        ->and($this->product->fresh()->values)->toEqual($before);
});

it('rejects a select value without a matching option and does not count the SKU as updated', function (): void {
    $selectAttribute = Attribute::factory()->create([
        'type'              => 'select',
        'value_per_locale'  => false,
        'value_per_channel' => false,
    ]);

    DB::table('attribute_group_mappings')->insert([
        'attribute_id'              => $selectAttribute->id,
        'attribute_family_group_id' => DB::table('attribute_family_group_mappings')
            ->where('attribute_family_id', $this->product->attribute_family_id)
            ->value('id'),
        'position'                  => 1002,
    ]);

    $before = $this->product->fresh()->values;

    $result = runUpdateProductLocaleTool(aiAgentToolContext($this->editPermissions), [
        'sku'          => $this->product->sku,
        'changes_json' => json_encode([$selectAttribute->code => '!!!']),
    ]);

    expect($result['result']['updated'])->toBe(0)
        ->and($result['result']['errors'][0])->toContain("No matching option for {$selectAttribute->code}")
        ->and($this->product->fresh()->values)->toEqual($before);
});

it('reports an unknown SKU as zero updated', function (): void {
    $result = runUpdateProductLocaleTool(aiAgentToolContext($this->editPermissions), [
        'sku'          => 'MISSING-SKU-593',
        'changes_json' => json_encode([$this->localeAttribute->code => 'Text']),
    ]);

    expect($result['result']['updated'])->toBe(0)
        ->and($result['result']['errors'][0])->toContain('SKU not found: MISSING-SKU-593');
});

it('saves and counts one SKU once when one change applies and another is rejected', function (): void {
    $goodCode = $this->localeAttribute->code;
    $rejectedCode = $this->channelLocaleAttribute->code;

    $result = runUpdateProductLocaleTool(aiAgentToolContext($this->editPermissions), [
        'sku'          => $this->product->sku,
        'changes_json' => json_encode([
            $goodCode     => 'Good text',
            $rejectedCode => ['de_DE' => 'Deutsch', 'typo' => 'bad'],
        ]),
    ]);

    $values = $this->product->fresh()->values;

    expect($result['result']['updated'])->toBe(1)
        ->and($result['result']['errors'][0])->toContain('typo')
        ->and(data_get($values, "locale_specific.en_US.{$goodCode}"))->toBe('Good text')
        ->and(data_get($values, 'channel_locale_specific'))->toBeNull();
});

it('does not count a SKU as updated when every locale map entry is skipped', function (): void {
    $code = $this->localeAttribute->code;

    $this->product->forceFill(['values' => ['locale_specific' => ['en_US' => [$code => 'English copy']]]])->save();
    $before = $this->product->fresh()->values;

    $result = runUpdateProductLocaleTool(aiAgentToolContext($this->editPermissions), [
        'sku'          => $this->product->sku,
        'changes_json' => json_encode([$code => ['en_US' => '', 'de_DE' => '0']]),
    ]);

    expect($result['result']['updated'])->toBe(0)
        ->and($result['result']['errors'])->toBe(["No changes applied to SKU {$this->product->sku}"])
        ->and($this->product->fresh()->values)->toEqual($before);
});

it('explains a skipped locale map on an attribute that is not per locale', function (): void {
    $before = $this->product->fresh()->values;

    $result = runUpdateProductLocaleTool(aiAgentToolContext($this->editPermissions), [
        'sku'          => $this->product->sku,
        'changes_json' => json_encode(['brand' => ['en_US' => 'Nike']]),
    ]);

    expect($result['result']['updated'])->toBe(0)
        ->and($result['result']['errors'])->toBe(["No changes applied to SKU {$this->product->sku}"])
        ->and($this->product->fresh()->values)->toEqual($before);
});

it('explains an array for an attribute outside the family', function (): void {
    $before = $this->product->fresh()->values;

    $result = runUpdateProductLocaleTool(aiAgentToolContext($this->editPermissions), [
        'sku'          => $this->product->sku,
        'changes_json' => json_encode(['outside_family' => ['en_US' => 'Value']]),
    ]);

    expect($result['result']['updated'])->toBe(0)
        ->and($result['result']['errors'])->toBe(["No changes applied to SKU {$this->product->sku}"])
        ->and($this->product->fresh()->values)->toEqual($before);
});
