<?php

use Illuminate\Support\Facades\DB;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Core\Models\Locale;
use Webkul\Product\Models\Product;
use Webkul\Product\Tests\Concerns\InteractsWithTemplates;

uses(InteractsWithTemplates::class);

beforeEach(function (): void {
    $this->headers = $this->getAuthenticationHeaders();

    $this->channel = $this->templateChannel(['EUR'], ['en_US', 'de_DE']);
    $this->defaultLocale = core()->getDefaultLocaleCodeFromDefaultChannel();

    $this->variableAttribute('tpl_api_brand');
    $this->variableAttribute('tpl_api_name', 'text', ['value_per_locale' => 1]);
    $this->variableAttribute('tpl_api_tagline', 'text', ['value_per_channel' => 1]);
    $this->templateAttribute('tpl_api_title');
    $this->templateAttribute('tpl_api_headline', ['value_per_locale' => 1]);
    $this->templateAttribute('tpl_api_banner', ['value_per_channel' => 1]);

    $this->values = [
        'common' => [
            'tpl_api_brand' => 'Acme',
            'tpl_api_title' => '{{ tpl_api_name }} by {{ tpl_api_brand | upper }}',
        ],
        'locale_specific' => [
            $this->defaultLocale => ['tpl_api_name' => 'Sunglasses', 'tpl_api_headline' => '{{ tpl_api_name | upper }}'],
            'de_DE'              => ['tpl_api_name' => 'Sonnenbrille', 'tpl_api_headline' => '{{ tpl_api_name | upper }}'],
        ],
        'channel_specific' => [
            $this->channel->code => ['tpl_api_tagline' => 'Online', 'tpl_api_banner' => '{{ tpl_api_tagline }}: {{ tpl_api_name }}'],
        ],
    ];
});

it('returns rendered templates of every scope and keeps the stored sources', function (): void {
    $product = Product::factory()->simple()->create(['values' => $this->values]);

    $stored = $product->fresh()->values;

    $this->withHeaders($this->headers)
        ->json('GET', route('admin.api.products.get', ['code' => $product->sku]))
        ->assertOk()
        ->assertJsonPath('values.common.tpl_api_title', 'Sunglasses by ACME')
        ->assertJsonPath('values.common.tpl_api_brand', 'Acme')
        ->assertJsonPath('values.locale_specific.de_DE.tpl_api_headline', 'SONNENBRILLE')
        ->assertJsonPath('values.locale_specific.'.$this->defaultLocale.'.tpl_api_headline', 'SUNGLASSES')
        ->assertJsonPath('values.channel_specific.'.$this->channel->code.'.tpl_api_banner', 'Online: Sunglasses');

    expect($product->fresh()->values)->toBe($stored);
});

it('returns the stored template sources when rendering is turned off', function (string $flag): void {
    $product = Product::factory()->simple()->create(['values' => $this->values]);

    $this->withHeaders($this->headers)
        ->json('GET', route('admin.api.products.get', ['code' => $product->sku, 'render_templates' => $flag]))
        ->assertOk()
        ->assertJsonPath('values.common.tpl_api_title', '{{ tpl_api_name }} by {{ tpl_api_brand | upper }}')
        ->assertJsonPath('values.locale_specific.de_DE.tpl_api_headline', '{{ tpl_api_name | upper }}')
        ->assertJsonPath('values.channel_specific.'.$this->channel->code.'.tpl_api_banner', '{{ tpl_api_tagline }}: {{ tpl_api_name }}');
})->with(['0', 'false']);

it('renders templates when rendering is turned on explicitly', function (string $flag): void {
    $product = Product::factory()->simple()->create(['values' => $this->values]);

    $this->withHeaders($this->headers)
        ->json('GET', route('admin.api.products.get', ['code' => $product->sku, 'render_templates' => $flag]))
        ->assertOk()
        ->assertJsonPath('values.common.tpl_api_title', 'Sunglasses by ACME');
})->with(['1', 'true']);

it('renders templates in the product listing', function (): void {
    $product = Product::factory()->simple()->create(['values' => $this->values]);

    $this->withHeaders($this->headers)
        ->json('GET', route('admin.api.products.index', [
            'filters' => json_encode(['sku' => [['operator' => '=', 'value' => $product->sku]]]),
        ]))
        ->assertOk()
        ->assertJsonPath('data.0.sku', $product->sku)
        ->assertJsonPath('data.0.values.common.tpl_api_title', 'Sunglasses by ACME')
        ->assertJsonPath('data.0.values.channel_specific.'.$this->channel->code.'.tpl_api_banner', 'Online: Sunglasses');
});

it('renders a template inherited from the parent with the values of the variant', function (): void {
    $parent = Product::factory()->configurable()->create(['sku' => 'TPL-API-PARENT', 'values' => ['common' => [
        'sku'           => 'TPL-API-PARENT',
        'tpl_api_brand' => 'Acme',
        'tpl_api_title' => '{{ tpl_api_brand }} {{ sku }}',
    ]]]);

    $variant = Product::factory()->simple()->create([
        'sku'       => 'TPL-API-RED',
        'parent_id' => $parent->id,
        'values'    => ['common' => ['sku' => 'TPL-API-RED']],
    ]);

    $this->withHeaders($this->headers)
        ->json('GET', route('admin.api.products.get', ['code' => $variant->sku]))
        ->assertOk()
        ->assertJsonPath('values.common.tpl_api_title', 'Acme TPL-API-RED');

    $this->withHeaders($this->headers)
        ->json('GET', route('admin.api.configurable_products.get', ['code' => $parent->sku]))
        ->assertOk()
        ->assertJsonPath('values.common.tpl_api_title', 'Acme TPL-API-PARENT');

    expect($variant->fresh()->values['common'])->not->toHaveKey('tpl_api_title')
        ->and($parent->fresh()->values['common']['tpl_api_title'])->toBe('{{ tpl_api_brand }} {{ sku }}');
});

it('loads the option labels a listing page of variant templates prints with the same number of queries for two page sizes', function (): void {
    $color = $this->variableAttribute('tpl_api_color', 'select');

    $parent = Product::factory()->configurable()->create(['values' => ['common' => [
        'tpl_api_brand' => 'Acme',
        'tpl_api_title' => '{{ tpl_api_brand }} {{ tpl_api_color }}',
    ]]]);

    $family = AttributeFamily::factory()->create();

    collect(range(1, 6))->each(function (int $number) use ($color, $parent, $family): void {
        $this->attributeOption($color, "shade_{$number}", [$this->defaultLocale => "Shade {$number}"]);

        Product::factory()->simple()->create([
            'parent_id'           => $parent->id,
            'attribute_family_id' => $family->id,
            'values'              => ['common' => ['tpl_api_color' => "shade_{$number}"]],
        ]);
    });

    $listVariants = function (int $limit) use ($family): array {
        DB::flushQueryLog();

        DB::enableQueryLog();

        $response = $this->withHeaders($this->headers)
            ->json('GET', route('admin.api.products.index', [
                'limit'   => $limit,
                'filters' => json_encode(['family' => [['operator' => 'IN', 'value' => [$family->code]]]]),
            ]))
            ->assertOk();

        DB::disableQueryLog();

        return [
            collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'attribute_option'))->count(),
            $response->json('data.*.values.common.tpl_api_title'),
        ];
    };

    [$twoRowQueries, $twoRowTitles] = $listVariants(2);

    [$sixRowQueries, $sixRowTitles] = $listVariants(6);

    expect($sixRowQueries)->toBe($twoRowQueries)->toBeGreaterThan(0)
        ->and($twoRowTitles)->toHaveCount(2)
        ->and($sixRowTitles)->toHaveCount(6)->toContain('Acme Shade 1', 'Acme Shade 6');
});

it('renders the scopes without a channel or locale in the requested ones', function (): void {
    $product = Product::factory()->simple()->create(['values' => $this->values]);

    $this->withHeaders($this->headers)
        ->json('GET', route('admin.api.products.get', ['code' => $product->sku, 'channel' => $this->channel->code, 'locale' => 'de_DE']))
        ->assertOk()
        ->assertJsonPath('values.common.tpl_api_title', 'Sonnenbrille by ACME')
        ->assertJsonPath('values.locale_specific.'.$this->defaultLocale.'.tpl_api_headline', 'SUNGLASSES')
        ->assertJsonPath('values.channel_specific.'.$this->channel->code.'.tpl_api_banner', 'Online: Sonnenbrille');
});

it('renders channel and locale specific templates in their own channel and locale', function (array $scope): void {
    $this->templateAttribute('tpl_api_caption', ['value_per_locale' => 1, 'value_per_channel' => 1]);

    $product = Product::factory()->simple()->create(['values' => [
        ...$this->values,
        'channel_locale_specific' => [$this->channel->code => [
            'de_DE' => ['tpl_api_caption' => '{{ tpl_api_name }} @ {{ tpl_api_tagline }}'],
        ]],
    ]]);

    $this->withHeaders($this->headers)
        ->json('GET', route('admin.api.products.get', ['code' => $product->sku, ...$scope]))
        ->assertOk()
        ->assertJsonPath('values.channel_locale_specific.'.$this->channel->code.'.de_DE.tpl_api_caption', 'Sonnenbrille @ Online');
})->with([
    'no requested scope'                         => [fn (): array => []],
    'the default locale'                         => [fn (): array => ['locale' => $this->defaultLocale]],
    'the default channel and its default locale' => [fn (): array => ['channel' => core()->getDefaultChannelCode(), 'locale' => $this->defaultLocale]],
]);

it('rejects an unknown channel, locale or render flag', function (array $scope, string $field): void {
    $product = Product::factory()->simple()->create(['values' => $this->values]);

    $this->withHeaders($this->headers)
        ->json('GET', route('admin.api.products.get', ['code' => $product->sku, ...$scope]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    $this->withHeaders($this->headers)
        ->json('GET', route('admin.api.products.index', $scope))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'unknown channel'     => [['channel' => 'tpl_api_missing'], 'channel'],
    'unknown locale'      => [['locale' => 'xx_XX'], 'locale'],
    'unknown render flag' => [['render_templates' => 'foo'], 'render_templates'],
]);

it('rejects a locale the requested channel does not have', function (): void {
    $product = Product::factory()->simple()->create(['values' => $this->values]);

    $scope = ['channel' => $this->templateChannel(['EUR'], [$this->defaultLocale])->code, 'locale' => 'de_DE'];

    $this->withHeaders($this->headers)
        ->json('GET', route('admin.api.products.get', ['code' => $product->sku, ...$scope]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('locale')
        ->assertJsonMissingValidationErrors('channel');

    $this->withHeaders($this->headers)
        ->json('GET', route('admin.api.products.index', $scope))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('locale');
});

it('rejects an inactive locale', function (): void {
    $locale = Locale::factory()->create(['status' => 0]);

    $this->withHeaders($this->headers)
        ->json('GET', route('admin.api.products.index', ['locale' => $locale->code]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('locale');
});
