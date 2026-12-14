<?php

use Webkul\SmartImport\Catalog\FieldNormaliser;
use Webkul\SmartImport\Contracts\CellTransform;
use Webkul\SmartImport\Exceptions\CannotTransformException;
use Webkul\SmartImport\Exceptions\InvalidRecipeException;
use Webkul\SmartImport\Recipe\ConvertedRow;
use Webkul\SmartImport\Recipe\OperationRegistry;
use Webkul\SmartImport\Recipe\RecipeEngine;
use Webkul\SmartImport\Recipe\RecipeFactory;
use Webkul\SmartImport\Recipe\SourceRow;

/**
 * @return list<ConvertedRow>
 */
function smartImportConvert(array $definition, array ...$rows): array
{
    $recipe = resolve(RecipeFactory::class)->make(['version' => 1, 'targets' => [], ...$definition]);

    $source = array_map(fn (array $values, int $index): SourceRow => new SourceRow($index + 2, $values), $rows, array_keys($rows));

    return iterator_to_array(resolve(RecipeEngine::class)->convert($recipe, $source), false);
}

function smartImportTransform(string $name, string $value, array $options = []): string
{
    return resolve(OperationRegistry::class)->transform($name)->apply($value, $options);
}

it('maps columns to fields and keeps the source row number', function (): void {
    [$row] = smartImportConvert(
        ['targets' => [['from' => 'Artikelnr', 'to' => 'sku'], ['from' => 'Title FR', 'to' => 'name', 'locale' => 'fr_FR']]],
        ['Artikelnr' => ' A1 ', 'Title FR' => 'Chemise'],
    );

    expect($row->number)->toBe(2)
        ->and($row->value('sku'))->toBe('A1')
        ->and($row->fields[1])->toBe(['to' => 'name', 'locale' => 'fr_FR', 'channel' => null, 'currency' => null, 'value' => 'Chemise'])
        ->and($row->problems)->toBe([]);
});

it('reports two sources that disagree on one field', function (string $second, array $problems): void {
    [$row] = smartImportConvert(
        ['targets' => [['from' => 'SHAPE', 'to' => 'shape'], ['from' => 'Form', 'to' => 'shape']]],
        ['SHAPE' => 'Gordo', 'Form' => $second],
    );

    expect($row->problems)->toBe($problems);
})->with([
    'different'  => ['Robusto', [['code' => 'contradiction', 'column' => 'Form']]],
    'same'       => ['gordo', []],
    'left blank' => ['', []],
]);

it('reports a mapped column the file no longer has', function (): void {
    [$row] = smartImportConvert(['targets' => [['from' => 'Gone', 'to' => 'name']]], ['sku' => 'A1']);

    expect($row->problems)->toBe([['code' => 'column_missing', 'column' => 'Gone']]);
});

it('reports a value it cannot read instead of guessing', function (): void {
    [$row] = smartImportConvert(
        ['targets' => [['from' => 'Price', 'to' => 'price', 'currency' => 'EUR', 'transforms' => [['name' => 'number']]]]],
        ['Price' => 'on request'],
    );

    expect($row->fields)->toBe([])
        ->and($row->problems)->toBe([['code' => 'unclear_value', 'column' => 'Price']]);
});

it('reads a number the file stored as one without doubting its decimal mark', function (): void {
    $recipe = resolve(RecipeFactory::class)->make(['version' => 1, 'targets' => [['from' => 'Cost', 'to' => 'cost', 'transforms' => [['name' => 'number']]]]]);

    $rows = iterator_to_array(resolve(RecipeEngine::class)->convert($recipe, [
        new SourceRow(2, ['Cost' => '23.306'], numbers: ['Cost' => true]),
        new SourceRow(3, ['Cost' => '23.306']),
    ]), false);

    expect($rows[0]->value('cost'))->toBe('23.306')
        ->and($rows[0]->problems)->toBe([])
        ->and($rows[1]->problems)->toBe([['code' => 'unclear_value', 'column' => 'Cost']]);
});

it('replaces source values with option codes', function (): void {
    [$row] = smartImportConvert(
        ['targets' => [['from' => 'Colour', 'to' => 'color']], 'values' => ['color' => ['Navy Blu' => 'navy_blue']]],
        ['Colour' => 'Navy Blu'],
    );

    expect($row->value('color'))->toBe('navy_blue');
});

it('refuses recipes with unknown operations or invalid options', function (array $definition): void {
    expect(fn (): array => smartImportConvert($definition))->toThrow(InvalidRecipeException::class);
})->with([
    'unknown transform'   => [['targets' => [['from' => 'a', 'to' => 'b', 'transforms' => [['name' => 'eval']]]]]],
    'unknown step'        => [['steps' => [['name' => 'shell']]]],
    'invalid option'      => [['targets' => [['from' => 'a', 'to' => 'b', 'transforms' => [['name' => 'number', 'decimal' => 'x']]]]]],
    'missing option'      => [['steps' => [['name' => 'split', 'column' => 'a']]]],
    'target without from' => [['targets' => [['to' => 'sku']]]],
    'newer version'       => [['version' => 99]],
    'empty list mark'     => [['targets' => [['from' => 'a', 'to' => 'b', 'transforms' => [['name' => 'list', 'separator' => '|', 'before' => '']]]]]],
    'empty pair items'    => [['steps' => [['name' => 'extract_pairs', 'column' => 'a', 'labels' => ['x'], 'items' => '', 'between' => '=']]]],
    'empty pair between'  => [['steps' => [['name' => 'extract_pairs', 'column' => 'a', 'labels' => ['x'], 'items' => ',', 'between' => '']]]],
]);

it('reads numbers in any notation', function (string $value, array $options, string $expected): void {
    expect(smartImportTransform('number', $value, $options))->toBe($expected);
})->with([
    ['12', [], '12'],
    ['12,50', [], '12.50'],
    ['12.50', [], '12.50'],
    ['€ 119,95', [], '119.95'],
    ['119.95 USD', [], '119.95'],
    ['1.234,56', [], '1234.56'],
    ['1,234.56', [], '1234.56'],
    ['1 234,56', [], '1234.56'],
    ["1'234.56", [], '1234.56'],
    ['1.234.567', [], '1234567'],
    ['0,125', [], '0.125'],
    ['-5', [], '-5'],
    ['.5', [], '0.5'],
    ['1.234', ['decimal' => ','], '1234'],
    ['1.234', ['decimal' => '.'], '1.234'],
]);

it('refuses numbers it cannot be sure of', function (string $value, array $options): void {
    expect(fn (): string => smartImportTransform('number', $value, $options))->toThrow(CannotTransformException::class);
})->with([
    ['1.234', []],
    ['1,234', []],
    ['5-1/3', []],
    ['10 x 20', []],
    ['1.2.3,4', []],
    ['12.50', ['decimal' => ',']],
]);

it('reads booleans, dates and lists', function (string $name, string $value, array $options, string $expected): void {
    expect(smartImportTransform($name, $value, $options))->toBe($expected);
})->with([
    ['boolean', 'FALSE', [], 'false'],
    ['boolean', 'No', [], 'false'],
    ['boolean', 'Ja', ['true' => ['ja']], 'true'],
    ['boolean', 'True', ['negate' => true], 'false'],
    ['date', '31/12/2026', ['format' => 'd/m/Y'], '2026-12-31'],
    ['list', 'Nicaraguan|Honduran||', ['separator' => '|'], 'Nicaraguan,Honduran'],
    ['strip_trailing', 'Nicaraguan|||||', ['text' => '|'], 'Nicaraguan'],
]);

it('refuses a date that does not exist', function (): void {
    expect(fn (): string => smartImportTransform('date', '31/02/2026', ['format' => 'd/m/Y']))->toThrow(CannotTransformException::class);
});

it('fills blank cells from the row above', function (): void {
    $rows = smartImportConvert(
        ['targets' => [['from' => 'style', 'to' => 'style']], 'steps' => [['name' => 'fill_down', 'columns' => ['style']]]],
        ['style' => 'Shirt'],
        ['style' => ''],
        ['style' => 'Hat'],
        ['style' => null],
    );

    expect(array_map(fn (ConvertedRow $row): ?string => $row->value('style'), $rows))->toBe(['Shirt', 'Shirt', 'Hat', 'Hat']);
});

it('compares a column with the same fact inside a description', function (): void {
    [$row] = smartImportConvert(
        [
            'steps'   => [['name' => 'extract_pairs', 'column' => 'Bullets', 'labels' => ['Shape']]],
            'targets' => [['from' => 'SHAPE', 'to' => 'shape'], ['from' => 'Bullets › Shape', 'to' => 'shape']],
        ],
        ['SHAPE' => 'Gordo', 'Bullets' => '<ul><li><strong>Length:</strong> 5-1/2</li><li><strong>Shape:</strong> Robusto</li></ul>'],
    );

    expect($row->problems)->toBe([['code' => 'contradiction', 'column' => 'Bullets › Shape']]);
});

it('splits a column, leaving the remainder in the last part', function (): void {
    [$row] = smartImportConvert(
        [
            'steps'   => [['name' => 'split', 'column' => 'size', 'separator' => 'x', 'into' => ['length', 'rest']]],
            'targets' => [['from' => 'length', 'to' => 'length'], ['from' => 'rest', 'to' => 'rest']],
        ],
        ['size' => '10 x 20 x 30'],
    );

    expect($row->value('length'))->toBe('10')->and($row->value('rest'))->toBe('20 x 30');
});

it('uses operations registered by other packages', function (): void {
    $transform = new class implements CellTransform
    {
        public function rules(): array
        {
            return [];
        }

        public function apply(string $value, array $options): string
        {
            return strtoupper($value);
        }
    };

    config(['smart_import.transforms.upper' => $transform::class]);

    app()->instance($transform::class, $transform);

    expect(smartImportTransform('upper', 'a1'))->toBe('A1');
});

it('strips invisible blanks around values', function (): void {
    [$row] = smartImportConvert(['targets' => [['from' => 'a', 'to' => 'sku']]], ['a' => "\u{200B}\u{00A0}A1\u{FEFF} "]);

    expect($row->value('sku'))->toBe('A1');
});

it('marks an amount stating another currency for the catalog to check', function (string $price, ?string $stated): void {
    [$row] = smartImportConvert([
        'targets'  => [['from' => 'p', 'to' => 'price', 'transforms' => [['name' => 'number']]]],
        'defaults' => ['currency' => 'EUR'],
    ], ['p' => $price]);

    expect($row->problems)->toBe([])
        ->and($row->fields[0]['stated'] ?? false)->toBe($stated !== null)
        ->and($row->fields[0]['currency'])->toBe($stated);
})->with([
    ['12,50 €', null],
    ['EUR 12.50', null],
    ['12.50', null],
    ['$12.50', 'USD'],
    ['12.50 USD', 'USD'],
]);

function smartImportNormalise(array $defaults, string $to, string $value): ConvertedRow
{
    $recipe = resolve(RecipeFactory::class)->make([
        'version'  => 1,
        'targets'  => [['from' => 'p', 'to' => $to, 'transforms' => [['name' => 'number']]]],
        'defaults' => ['family' => 'default', 'locale' => 'en_US', ...$defaults],
    ]);

    [$row] = iterator_to_array(resolve(RecipeEngine::class)->convert($recipe, [new SourceRow(2, ['p' => $value])]), false);

    return resolve(FieldNormaliser::class)->normalise($recipe, $row);
}

it('saves an amount stating another currency of the channel as that currency', function (): void {
    $channel = core()->getDefaultChannel();
    $stated = $channel->currencies->first()->code;

    $row = smartImportNormalise(['currency' => $stated === 'EUR' ? 'GBP' : 'EUR', 'channel' => $channel->code], 'price', '24 '.strtolower($stated));

    expect($row->problems)->toBe([])
        ->and($row->fields[0])->not->toHaveKey('stated')
        ->and([$row->fields[0]['currency'], $row->fields[0]['value']])->toBe([$stated, '24']);
});

it('holds an amount stating a currency the channel does not have', function (): void {
    $channel = core()->getDefaultChannel();
    $missing = array_values(array_diff(['INR', 'JPY', 'TRY', 'KRW', 'VND'], $channel->currencies->pluck('code')->all()))[0];

    $row = smartImportNormalise(['currency' => $channel->currencies->first()->code, 'channel' => $channel->code], 'price', "24 {$missing}");

    expect($row->problems)->toBe([['code' => 'currency_differs', 'column' => 'price', 'value' => $missing]])
        ->and($row->fields)->toBe([]);
});

it('calls a number stating a currency where no price is wanted unclear, never saving the number alone', function (): void {
    $channel = core()->getDefaultChannel();

    $row = smartImportNormalise(['currency' => $channel->currencies->first()->code, 'channel' => $channel->code], 'name', '5 kgs');

    expect($row->problems)->toBe([['code' => 'unclear_value', 'column' => 'name']])
        ->and($row->fields)->toBe([]);
});
