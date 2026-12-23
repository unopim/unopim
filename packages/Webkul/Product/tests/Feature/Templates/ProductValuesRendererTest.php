<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Webkul\Product\Contracts\ProductValuesRenderer;
use Webkul\Product\Models\Product;
use Webkul\Product\Tests\Concerns\InteractsWithTemplates;

uses(InteractsWithTemplates::class);

beforeEach(function (): void {
    $this->onlineChannel = $this->templateChannel(['EUR'], ['en_US', 'de_DE']);
    $this->storeChannel = $this->templateChannel(['EUR'], ['de_DE']);
    $this->defaultChannel = core()->getDefaultChannelCode();
    $this->defaultLocale = core()->getDefaultLocaleCodeFromDefaultChannel();

    $this->variableAttribute('rv_name', 'text', ['value_per_locale' => 1]);
    $this->variableAttribute('rv_tagline', 'text', ['value_per_channel' => 1]);
    $this->variableAttribute('rv_color');
    $this->variableAttribute('rv_plain', 'textarea');
    $this->templateAttribute('rv_description');
    $this->templateAttribute('rv_headline', ['value_per_locale' => 1]);
    $this->templateAttribute('rv_banner', ['value_per_channel' => 1]);
    $this->templateAttribute('rv_caption', ['value_per_locale' => 1, 'value_per_channel' => 1]);

    $this->values = [
        'common' => [
            'rv_description' => '{{ rv_name }} / {{ rv_tagline }}',
            'rv_plain'       => '{{ rv_name }} stays text',
            'rv_color'       => 'Red',
        ],
        'locale_specific' => [
            $this->defaultLocale => ['rv_name' => 'Sunglasses', 'rv_headline' => '{{ rv_name | upper }}'],
            'de_DE'              => ['rv_name' => 'Sonnenbrillen', 'rv_headline' => '{{ rv_name | upper }}'],
        ],
        'channel_specific' => [
            $this->defaultChannel       => ['rv_tagline' => 'Everywhere'],
            $this->onlineChannel->code  => ['rv_tagline' => 'Online', 'rv_banner' => '{{ rv_tagline }} ({{ rv_name }})'],
            $this->storeChannel->code   => ['rv_tagline' => 'In store', 'rv_banner' => '{{ rv_tagline }} ({{ rv_name }})'],
        ],
        'channel_locale_specific' => [
            $this->onlineChannel->code => [
                'de_DE' => ['rv_caption' => '{{ rv_name }} @ {{ rv_tagline }}'],
            ],
        ],
    ];

    $this->valuesRenderer = app(ProductValuesRenderer::class);
});

it('renders only the scopes visible in the channel and locale', function (): void {
    $rendered = $this->valuesRenderer->renderScope($this->values, $this->onlineChannel->code, 'de_DE');

    expect($rendered['common'])->toBe([
        'rv_description' => 'Sonnenbrillen / Online',
        'rv_plain'       => '{{ rv_name }} stays text',
        'rv_color'       => 'Red',
    ])
        ->and($rendered['locale_specific']['de_DE']['rv_headline'])->toBe('SONNENBRILLEN')
        ->and($rendered['locale_specific'][$this->defaultLocale]['rv_headline'])->toBe('{{ rv_name | upper }}')
        ->and($rendered['channel_specific'][$this->onlineChannel->code]['rv_banner'])->toBe('Online (Sonnenbrillen)')
        ->and($rendered['channel_specific'][$this->storeChannel->code]['rv_banner'])->toBe('{{ rv_tagline }} ({{ rv_name }})')
        ->and($rendered['channel_locale_specific'][$this->onlineChannel->code]['de_DE']['rv_caption'])->toBe('Sonnenbrillen @ Online');
});

it('renders the default channel and its default locale when no scope is given', function (): void {
    $rendered = $this->valuesRenderer->renderScope($this->values);

    expect($rendered['common']['rv_description'])->toBe('Sunglasses / Everywhere');
});

it('renders the locale of the channel when only the channel is given', function (): void {
    $rendered = $this->valuesRenderer->renderScope($this->values, $this->storeChannel->code);

    expect($rendered['common']['rv_description'])->toBe('Sonnenbrillen / In store')
        ->and($rendered['channel_specific'][$this->storeChannel->code]['rv_banner'])->toBe('In store (Sonnenbrillen)');
});

it('renders every scope in the channel and locale that scope resolves to', function (): void {
    $rendered = $this->valuesRenderer->renderAllScopes($this->values);

    expect($rendered['common']['rv_description'])->toBe('Sunglasses / Everywhere')
        ->and($rendered['common']['rv_plain'])->toBe('{{ rv_name }} stays text')
        ->and($rendered['locale_specific'][$this->defaultLocale]['rv_headline'])->toBe('SUNGLASSES')
        ->and($rendered['locale_specific']['de_DE']['rv_headline'])->toBe('SONNENBRILLEN')
        ->and($rendered['channel_specific'][$this->onlineChannel->code]['rv_banner'])->toBe('Online (Sunglasses)')
        ->and($rendered['channel_specific'][$this->storeChannel->code]['rv_banner'])->toBe('In store (Sonnenbrillen)')
        ->and($rendered['channel_locale_specific'][$this->onlineChannel->code]['de_DE']['rv_caption'])->toBe('Sonnenbrillen @ Online');
});

it('fills the channel and locale a scope does not carry from the given ones', function (): void {
    $rendered = $this->valuesRenderer->renderAllScopes($this->values, $this->onlineChannel->code, 'de_DE');

    $storeOnly = $this->valuesRenderer->renderAllScopes($this->values, $this->storeChannel->code);

    expect($rendered['common']['rv_description'])->toBe('Sonnenbrillen / Online')
        ->and($rendered['locale_specific'][$this->defaultLocale]['rv_headline'])->toBe('SUNGLASSES')
        ->and($rendered['channel_specific'][$this->onlineChannel->code]['rv_banner'])->toBe('Online (Sonnenbrillen)')
        ->and($rendered['channel_specific'][$this->storeChannel->code]['rv_banner'])->toBe('In store (Sonnenbrillen)')
        ->and($rendered['channel_locale_specific'][$this->onlineChannel->code]['de_DE']['rv_caption'])->toBe('Sonnenbrillen @ Online')
        ->and($storeOnly['common']['rv_description'])->toBe('Sonnenbrillen / In store')
        ->and($storeOnly['channel_specific'][$this->onlineChannel->code]['rv_banner'])->toBe('Online (Sunglasses)');
});

it('returns the values unchanged when nothing holds a template', function (): void {
    $values = [
        'common'          => ['rv_color' => 'Red', 'rv_unknown' => '{{ rv_color }}'],
        'locale_specific' => ['de_DE' => ['rv_name' => 'Sonnenbrillen']],
    ];

    expect($this->valuesRenderer->renderScope($values, $this->onlineChannel->code, 'de_DE'))->toBe($values)
        ->and($this->valuesRenderer->renderAllScopes($values))->toBe($values);
});

it('runs no query when nothing holds a template', function (): void {
    $values = [
        'common'          => ['rv_color' => 'Red'],
        'locale_specific' => ['de_DE' => ['rv_name' => 'Sonnenbrillen']],
    ];

    DB::flushQueryLog();
    DB::enableQueryLog();

    $rendered = [
        $this->valuesRenderer->renderScope($values),
        $this->valuesRenderer->renderAllScopes($values),
        $this->valuesRenderer->renderRows([['id' => 1, 'parent_id' => null, 'values' => $values]])[1],
        $this->valuesRenderer->renderOwnScope($values, $values),
    ];

    $queries = DB::getQueryLog();

    DB::disableQueryLog();

    expect($rendered)->toBe([$values, $values, $values, $values])
        ->and($queries)->toBe([]);
});

it('renders a template inherited from the parent with the variant values', function (): void {
    $parent = Product::factory()->configurable()->create([
        'values' => ['common' => ['rv_description' => '{{ rv_color }} edition']],
    ]);

    $variant = Product::factory()->create([
        'parent_id' => $parent->id,
        'values'    => ['common' => ['sku' => $parent->sku.'-red', 'rv_color' => 'Red']],
    ]);

    expect($variant->renderedValues()['common']['rv_description'])->toBe('Red edition')
        ->and($variant->renderedValues($this->onlineChannel->code, 'de_DE')['common']['rv_description'])->toBe('Red edition')
        ->and($variant->fresh()->values['common'])->not->toHaveKey('rv_description')
        ->and($parent->fresh()->values['common']['rv_description'])->toBe('{{ rv_color }} edition');
});

it('renders the own template sources of a row with inherited values and keeps only its own keys', function (): void {
    $parent = Product::factory()->configurable()->create([
        'values' => ['common' => ['rv_color' => 'Red']],
    ]);

    $variant = Product::factory()->create([
        'parent_id' => $parent->id,
        'values'    => ['common' => ['sku' => $parent->sku.'-red', 'rv_description' => '{{ rv_color }} edition']],
    ]);

    expect($this->valuesRenderer->renderOwnRows([$variant])[$variant->id]['common'])->toBe([
        'sku'            => $parent->sku.'-red',
        'rv_description' => 'Red edition',
    ]);
});

it('renders the own template sources visible in the channel and locale against the resolved values and keeps only the own keys', function (): void {
    $ownValues = [
        'common'          => ['rv_description' => '{{ rv_name }} / {{ rv_tagline }}'],
        'locale_specific' => [
            $this->defaultLocale => ['rv_headline' => '{{ rv_name | upper }}'],
            'de_DE'              => ['rv_headline' => '{{ rv_name | upper }}'],
        ],
    ];

    $rendered = $this->valuesRenderer->renderOwnScope($ownValues, array_replace_recursive($this->values, $ownValues), $this->onlineChannel->code, 'de_DE');

    expect($rendered)->toBe([
        'common'          => ['rv_description' => 'Sonnenbrillen / Online'],
        'locale_specific' => [
            $this->defaultLocale => ['rv_headline' => '{{ rv_name | upper }}'],
            'de_DE'              => ['rv_headline' => 'SONNENBRILLEN'],
        ],
    ]);
});

it('returns the decoded own values of a row that holds no template', function (): void {
    $parent = Product::factory()->configurable()->create([
        'values' => ['common' => ['rv_color' => 'Red']],
    ]);

    $row = ['id' => 999999, 'parent_id' => $parent->id, 'values' => json_encode(['common' => ['rv_plain' => 'Plain text']])];

    expect($this->valuesRenderer->renderOwnRows([$row]))->toBe([999999 => ['common' => ['rv_plain' => 'Plain text']]]);
});

it('treats stored values that decode to a JSON scalar as empty without failing the rest of the batch', function (): void {
    $rows = [
        ['id' => 1, 'parent_id' => null, 'values' => '"plain text"'],
        ['id' => 2, 'parent_id' => null, 'values' => '42'],
        ['id' => 3, 'parent_id' => null, 'values' => json_encode(['common' => ['rv_color' => 'Red', 'rv_description' => '{{ rv_color }} lamp']])],
    ];

    $expected = [
        1 => [],
        2 => [],
        3 => ['common' => ['rv_color' => 'Red', 'rv_description' => 'Red lamp']],
    ];

    expect($this->valuesRenderer->renderRows($rows))->toBe($expected)
        ->and($this->valuesRenderer->renderOwnRows($rows))->toBe($expected);
});

it('keeps the stored sources of the rows left once a batch has spent its rendered byte budget', function (): void {
    $rows = [
        ['id' => 1, 'parent_id' => null, 'values' => ['common' => ['rv_color' => 'Red', 'rv_description' => '{{ rv_color }} lamp']]],
        ['id' => 2, 'parent_id' => null, 'values' => ['common' => ['rv_color' => 'Blue', 'rv_description' => '{{ rv_color }} lamp']]],
        ['id' => 3, 'parent_id' => null, 'values' => ['common' => ['rv_color' => 'Green', 'rv_description' => '{{ rv_color }} lamp']]],
    ];

    $descriptions = fn (array $renderedRows): array => array_map(fn (array $values): string => $values['common']['rv_description'], $renderedRows);

    expect($descriptions($this->valuesRenderer->renderRows($rows)))->toBe([1 => 'Red lamp', 2 => 'Blue lamp', 3 => 'Green lamp'])
        ->and($descriptions(app(ProductValuesRenderer::class, ['maxBatchRenderedBytes' => 12])->renderRows($rows)))->toBe([1 => 'Red lamp', 2 => 'Blue lamp', 3 => '{{ rv_color }} lamp']);
});

it('logs one warning naming the product where a batch spent its rendered byte budget', function (): void {
    $rows = [
        ['id' => 1, 'parent_id' => null, 'values' => ['common' => ['rv_color' => 'Red', 'rv_description' => '{{ rv_color }} lamp']]],
        ['id' => 2, 'parent_id' => null, 'values' => ['common' => ['rv_color' => 'Blue', 'rv_description' => '{{ rv_color }} lamp']]],
        ['id' => 3, 'parent_id' => null, 'values' => ['common' => ['rv_color' => 'Green', 'rv_description' => '{{ rv_color }} lamp']]],
        ['id' => 4, 'parent_id' => null, 'values' => ['common' => ['rv_color' => 'White', 'rv_description' => '{{ rv_color }} lamp']]],
    ];

    Log::spy();

    $this->valuesRenderer->renderRows($rows);

    Log::shouldNotHaveReceived('warning');

    app(ProductValuesRenderer::class, ['maxBatchRenderedBytes' => 12])->renderRows($rows);

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => str_contains($message, 'batch byte budget')
        && $context === ['product_id' => 2, 'max_bytes' => 12]);
});

it('keeps the stored sources left once a page has spent its read byte budget and logs once', function (): void {
    $values = fn (string $color): array => ['common' => ['rv_color' => $color, 'rv_description' => '{{ rv_color }} lamp']];

    $remainingBytes = 12;

    Log::spy();

    $red = $this->valuesRenderer->renderScope($values('Red'), remainingBytes: $remainingBytes);
    $blue = $this->valuesRenderer->renderAllScopes($values('Blue'), remainingBytes: $remainingBytes);
    $green = $this->valuesRenderer->renderScope($values('Green'), remainingBytes: $remainingBytes);

    expect([$red['common']['rv_description'], $blue['common']['rv_description'], $green['common']['rv_description']])
        ->toBe(['Red lamp', 'Blue lamp', '{{ rv_color }} lamp'])
        ->and($this->valuesRenderer->renderScope($values('Green'))['common']['rv_description'])->toBe('Green lamp');

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message): bool => str_contains($message, 'read byte budget'));
});

it('renders a mixed batch of parents, variants and JSON string values with a query count that stays flat as rows grow', function (): void {
    $createFamily = function (int $number): array {
        $parent = Product::factory()->configurable()->create([
            'values' => ['common' => ['rv_color' => "Black {$number}", 'rv_description' => '{{ rv_color }} edition']],
        ]);

        $ownColorVariant = Product::factory()->create([
            'parent_id' => $parent->id,
            'values'    => ['common' => ['sku' => $parent->sku.'-red', 'rv_color' => "Red {$number}"]],
        ]);

        $inheritedColorVariant = Product::factory()->create([
            'parent_id' => $parent->id,
            'values'    => ['common' => ['sku' => $parent->sku.'-black']],
        ]);

        $simple = Product::factory()->create([
            'values' => ['common' => ['rv_color' => "Green {$number}", 'rv_description' => '{{ rv_color }} lamp']],
        ]);

        return [
            $parent->id                => "Black {$number} edition",
            $ownColorVariant->id       => "Red {$number} edition",
            $inheritedColorVariant->id => "Black {$number} edition",
            $simple->id                => "Green {$number} lamp",
        ];
    };

    $render = function (array $expectedDescriptions): array {
        $rows = DB::table('products')->whereIn('id', array_keys($expectedDescriptions))->get(['id', 'parent_id', 'values']);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $descriptions = array_map(
            fn (array $values): string => $values['common']['rv_description'],
            $this->valuesRenderer->renderRows($rows),
        );

        $queryCount = count(DB::getQueryLog());

        DB::disableQueryLog();

        return [$descriptions, $queryCount];
    };

    $smallBatch = $createFamily(1);

    $largeBatch = $smallBatch + $createFamily(2) + $createFamily(3) + $createFamily(4);

    $render($smallBatch);

    [$smallDescriptions, $smallQueryCount] = $render($smallBatch);

    [$largeDescriptions, $largeQueryCount] = $render($largeBatch);

    expect($smallDescriptions)->toEqual($smallBatch)
        ->and($largeDescriptions)->toEqual($largeBatch)
        ->and($largeQueryCount)->toBe($smallQueryCount);
});
