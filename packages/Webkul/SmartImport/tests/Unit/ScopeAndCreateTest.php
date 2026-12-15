<?php

use Illuminate\Support\Facades\Event;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeOption;
use Webkul\Core\Models\Channel;
use Webkul\Core\Models\Currency;
use Webkul\Core\Models\Locale;
use Webkul\Core\Repositories\ChannelRepository;
use Webkul\Core\Repositories\CurrencyRepository;
use Webkul\Core\Repositories\LocaleRepository;
use Webkul\Product\Models\Product;
use Webkul\Product\Repositories\ProductRepository;
use Webkul\SmartImport\Analysis\ColumnProfile;
use Webkul\SmartImport\Analysis\ColumnProfiler;
use Webkul\SmartImport\Analysis\ScopeDetector;
use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Catalog\Targets;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Publishing\Outcome;
use Webkul\SmartImport\Recipe\SourceRow;
use Webkul\SmartImport\Services\AttributeCreator;
use Webkul\SmartImport\Services\ChannelScope;
use Webkul\SmartImport\Services\OptionCreator;
use Webkul\SmartImport\Sources\NameSource;

it('finds the currency of price headers and the language of the text', function (): void {
    $profiles = [
        new ColumnProfile('Name', 2, 2, ['Λουκέτο συμπαγές μπρούτζινο', 'Ψαλίδι γενικής χρήσης']),
        new ColumnProfile('Retail Price (EUR)', 2, 2, ['13.5', '10.4']),
        new ColumnProfile('Cost [€]', 2, 2, ['9', '7']),
        new ColumnProfile('Image', 1, 1, ['https://example.test/a.jpg']),
    ];

    expect(app(ScopeDetector::class)->detect($profiles))->toBe(['currency' => 'EUR', 'locale' => 'el_GR']);
});

it('guesses nothing from Latin text and headers without a currency', function (): void {
    $profiles = [new ColumnProfile('Name', 1, 1, ['Brass padlock']), new ColumnProfile('Price', 1, 1, ['3'])];

    expect(app(ScopeDetector::class)->detect($profiles))->toBe([]);
});

it('takes the currency of a file from cells only when most of a column states it', function (): void {
    $rows = [
        ...array_map(fn (int $number): SourceRow => new SourceRow($number, ['Price' => '24.00', 'Weight' => '5 kgs', 'Name' => "Top {$number}"]), range(2, 11)),
        new SourceRow(12, ['Price' => '€20', 'Weight' => '5', 'Name' => 'Gel 200']),
    ];
    $detected = app(ScopeDetector::class)->detect(app(ColumnProfiler::class)->profile(['Price', 'Weight', 'Name'], $rows));

    expect($detected)->not->toHaveKey('currency')
        ->and($detected['stated'])->toBe(['EUR']);
});

it('takes the currency of a file from a price column whose cells state it', function (): void {
    $rows = array_map(fn (int $number): SourceRow => new SourceRow($number, ['Price' => "{$number} usd"]), range(2, 6));

    expect(app(ScopeDetector::class)->detect(app(ColumnProfiler::class)->profile(['Price'], $rows)))
        ->toBe(['currency' => 'USD', 'stated' => ['USD']]);
});

it('leaves dates out of the name of a column', function (string $column, string $expected): void {
    expect(NameSource::withoutDates($column))->toBe($expected);
})->with([
    'iso date'     => ['SUPPLIER Stock (2026-12-01)', 'SUPPLIER Stock'],
    'day first'    => ['Stock 01/12/2026', 'Stock'],
    'no date'      => ['Gross Weight per Item (kg)', 'Gross Weight per Item (kg)'],
    'plain number' => ['Category Level 2', 'Category Level 2'],
]);

it('makes a yes or no attribute of words in any configured language, never of digits', function (): void {
    $creator = app(AttributeCreator::class);

    expect($creator->type(['column' => 'Discontinued', 'filled' => 2, 'distinct' => 2, 'samples' => ['Ναι', 'Όχι']], null))->toBe('boolean')
        ->and($creator->type(['column' => 'Flag', 'filled' => 2, 'distinct' => 2, 'samples' => ['1', '0']], null))->not->toBe('boolean');
});

it('names the attributes it would create without creating them', function (): void {
    $run = SmartImportRun::query()->create([
        'file_name'  => 'feed.xlsx',
        'state'      => RunState::NeedsReview,
        'definition' => ['targets' => [], 'defaults' => ['family' => 'default', 'locale' => 'en_US']],
        'analysis'   => ['columns' => [['column' => 'Stock (2026-12-01)', 'filled' => 2, 'distinct' => 2, 'samples' => ['6', '13'], 'numbers' => 2]]],
    ]);

    $plan = app(AttributeCreator::class)->preview($run, 'default', null, 'en_US');

    expect($plan[0] ?? null)->toMatchArray(['name' => 'Stock', 'type' => 'number', 'exists' => false])
        ->and(Attribute::query()->where('code', $plan[0]['code'] ?? '')->exists())->toBeFalse();
});

it('adds a missing locale, and replaces the currency of an empty catalog only when asked to', function (): void {
    $channel = Channel::query()->where('code', 'default')->firstOrFail();
    $scope = Mockery::mock(ChannelScope::class, [
        resolve(ChannelRepository::class),
        resolve(LocaleRepository::class),
        resolve(CurrencyRepository::class),
        resolve(ProductRepository::class),
        resolve(Catalog::class),
    ])->makePartial();
    $scope->shouldReceive('replacesCurrency')->andReturnTrue();
    $currency = Currency::query()->whereNotIn('code', $channel->currencies->pluck('code'))->value('code');
    $locale = Locale::query()->whereNotIn('code', $channel->locales->pluck('code'))->value('code');
    $detected = ['currency' => $currency, 'locale' => $locale];

    expect($scope->missing($detected, 'default'))->toHaveKeys(['currency', 'locale']);

    $scope->add('default', 'locale', $locale);
    $kept = $channel->currencies->pluck('code')->all();

    $scope->add('default', 'currency', $currency);

    expect($channel->fresh()->currencies->pluck('code')->sort()->values()->all())->toBe(collect([...$kept, $currency])->sort()->values()->all());

    $scope->add('default', 'currency', $currency, true);

    expect($channel->fresh()->locales->pluck('code')->all())->toContain($locale)
        ->and($channel->fresh()->currencies->pluck('code')->all())->toBe([$currency])
        ->and($scope->missing($detected, 'default'))->toBe([]);
});

it('keeps the currencies a catalog with products already prices in', function (): void {
    Product::factory()->simple()->create();

    $channel = Channel::query()->where('code', 'default')->firstOrFail();
    $before = $channel->currencies->pluck('code')->all();
    $code = Currency::query()->whereNotIn('code', $before)->value('code');

    app(ChannelScope::class)->add('default', 'currency', $code);

    expect($channel->fresh()->currencies->pluck('code')->all())->toEqualCanonicalizing([...$before, $code]);
});

it('preserves both additions when another channel update completes before the first write', function (): void {
    $channel = Channel::query()->where('code', 'default')->firstOrFail();
    $existing = $channel->currencies->pluck('code')->all();
    [$first, $second] = Currency::query()->whereNotIn('code', $existing)->orderBy('id')->limit(2)->pluck('code')->all();
    $scope = resolve(ChannelScope::class);
    $started = false;
    Event::listen('core.channel.update.before', function (int $id) use ($channel, $scope, $second, &$started): void {
        if ($id === $channel->id && ! $started) {
            $started = true;
            $scope->add('default', 'currency', $second);
        }
    });

    $scope->add('default', 'currency', $first);

    expect($channel->fresh()->currencies->pluck('code')->all())->toEqualCanonicalizing([...$existing, $first, $second]);
});

it('counts rows imported without their images', function (): void {
    $totals = ['problems' => [
        ['code' => 'media_failed', 'rows' => 3],
        ['code' => 'media_missing', 'rows' => 2],
        ['code' => 'unknown_option', 'rows' => 9],
    ]];

    expect(Outcome::mediaMissing($totals))->toBe(5)
        ->and(Outcome::mediaMissing([]))->toBe(0)
        ->and(RunState::CompletedWithWarnings->isEditable())->toBeFalse();
});

it('creates options only for attributes made from the file unless all are wanted', function (): void {
    $this->loginAsAdmin();

    $made = Attribute::factory()->create(['type' => 'select']);
    $other = Attribute::factory()->create(['type' => 'select']);

    $target = fn (Attribute $attribute): array => [
        'id'     => $attribute->code, 'label' => $attribute->code, 'kind' => 'attribute', 'type' => 'select', 'key' => $attribute->id,
        'unique' => false, 'required' => false, 'per_locale' => false, 'per_channel' => false,
    ];

    $this->mock(Targets::class)->shouldReceive('all')->andReturn([$target($made), $target($other)]);

    $options = fn (Attribute $attribute): int => AttributeOption::query()->where('attribute_id', $attribute->id)->count();
    $before = [$options($made), $options($other)];

    $run = SmartImportRun::query()->create([
        'file_name'  => 'feed.xlsx',
        'state'      => RunState::Checking,
        'definition' => ['defaults' => ['family' => 'default', 'locale' => 'en_US'], 'options' => ['created_attributes' => [$made->code]]],
    ]);

    $problem = fn (Attribute $attribute): array => ['code' => 'unknown_option', 'column' => $attribute->code, 'value' => 'Τεμάχιο'];

    $run->rows()->create(['number' => 2, 'sku' => 'A-1', 'status' => 'held', 'fields' => [], 'problems' => [$problem($made), $problem($other)]]);

    expect(app(OptionCreator::class)->createMissing($run))->toBeTrue()
        ->and($options($made))->toBe($before[0] + 1)
        ->and($options($other))->toBe($before[1]);
});

it('never makes one option of a cell that lists several known options', function (): void {
    $this->loginAsAdmin();

    $attribute = Attribute::factory()->create(['type' => 'select']);

    $this->mock(Targets::class)->shouldReceive('all')->andReturn([[
        'id'     => $attribute->code, 'label' => $attribute->code, 'kind' => 'attribute', 'type' => 'select', 'key' => $attribute->id,
        'unique' => false, 'required' => false, 'per_locale' => false, 'per_channel' => false,
    ]]);

    $problem = fn (string $code, string $value): array => ['code' => $code, 'column' => $attribute->code, 'level' => 'hold', 'value' => $value, 'rows' => 1, 'examples' => ['A-1']];

    $run = SmartImportRun::query()->create([
        'file_name'  => 'feed.csv',
        'state'      => RunState::Checking,
        'definition' => ['defaults' => ['family' => 'default', 'locale' => 'en_US']],
        'totals'     => ['problems' => [$problem('several_options', 'Red, Black'), $problem('unknown_option', 'Purple')]],
    ]);

    $before = AttributeOption::query()->where('attribute_id', $attribute->id)->pluck('code')->all();

    app(OptionCreator::class)->create($run, []);

    expect(array_values(array_diff(AttributeOption::query()->where('attribute_id', $attribute->id)->pluck('code')->all(), $before)))->toBe(['purple']);
});

it('offers no locale or currency the catalog does not know', function (): void {
    expect(app(ChannelScope::class)->missing(['currency' => 'XQZ', 'locale' => 'xx_QZ'], 'default'))->toBe([]);
});

it('makes a multiselect of a column whose cells list choices from a short list', function (array $column, string $type): void {
    expect(app(AttributeCreator::class)->type(['column' => 'Zq Fabric', ...$column], null))->toBe($type);
})->with([
    'lists of a few choices'   => [['filled' => 30, 'distinct' => 9, 'lists' => 12, 'entries' => 4, 'samples' => ['Cotton, Wool', 'Silk', 'Wool, Silk']], 'multiselect'],
    'one choice per cell'      => [['filled' => 30, 'distinct' => 4, 'lists' => 0, 'entries' => 4, 'samples' => ['Cotton', 'Silk', 'Wool']], 'select'],
    'free text with commas'    => [['filled' => 30, 'distinct' => 30, 'lists' => 30, 'entries' => 60, 'samples' => ['Soft, warm and light', 'Thick, heavy weave']], 'text'],
    'too few rows to tell'     => [['filled' => 6, 'distinct' => 3, 'lists' => 3, 'entries' => 3, 'samples' => ['57% cotton, 43% polyester', '100% cotton']], 'text'],
    'lists split by pipes'     => [['filled' => 30, 'distinct' => 9, 'lists' => 12, 'entries' => 4, 'separator' => '|', 'samples' => ['Cotton|Wool', 'Silk', 'Wool|Silk']], 'multiselect'],
    'a file read before lists' => [['filled' => 30, 'distinct' => 30, 'samples' => ['Cotton, Wool', 'Silk']], 'text'],
    'a short file of lists'    => [['filled' => 4, 'distinct' => 4, 'lists' => 4, 'entries' => 3, 'listed' => 9, 'samples' => ['Wifi, GPS', 'Bluetooth, GPS', 'Wifi, Bluetooth, GPS', 'Wifi, Bluetooth']], 'multiselect'],
    'a short file of phrases'  => [['filled' => 4, 'distinct' => 4, 'lists' => 4, 'entries' => 8, 'listed' => 8, 'samples' => ['Soft, warm', 'Thick, heavy', 'Light, airy', 'Cool, dry']], 'text'],
]);

it('counts the values of list cells with their repeats', function (): void {
    $rows = array_map(fn (string $features): SourceRow => new SourceRow(1, ['Features' => $features]), ['Wifi, GPS', 'Bluetooth, GPS', 'Wifi, Bluetooth, GPS', 'Wifi, Bluetooth']);

    $profile = app(ColumnProfiler::class)->profile(['Features'], $rows)[0];

    expect($profile->lists)->toBe(4)
        ->and($profile->entries)->toBe(3)
        ->and($profile->listed)->toBe(9);
});

it('splits a multiselect column by the separator its cells show', function (): void {
    $attribute = Attribute::factory()->create(['code' => 'zq_blend', 'type' => 'multiselect']);
    $catalog = Mockery::mock(Catalog::class);
    $catalog->shouldReceive('attributes')->andReturn(['zq_blend' => $attribute]);
    $catalog->shouldReceive('mediaTypes')->andReturn([]);
    $targets = new Targets($catalog);

    expect($targets->transforms('default', 'zq_blend', null, ['Cotton|Wool'], '|'))->toBe([['name' => 'list', 'separator' => '|']])
        ->and($targets->transforms('default', 'zq_blend', null, ['Cotton, Wool'], ','))->toBe([['name' => 'strip_link']]);
});

it('reads how a list of SKUs is written from whole entries only', function (): void {
    $cut = mb_substr('AJ-NEW-04-Rob~False~~False~0~|FO-TAB-01-Rob_024_Bo~False~~False~0~|FO-CHA-05-Pas~False~~False~0~|FO-CHA-06-Tor~False~~False~0~|FO-CHA', 0, 120);

    expect(app(Targets::class)->transforms('default', 'related_products', null, [$cut]))->toBe([['name' => 'list', 'separator' => '|', 'before' => '~']]);
});
