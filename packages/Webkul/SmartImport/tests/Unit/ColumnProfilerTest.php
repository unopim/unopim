<?php

use Webkul\SmartImport\Analysis\ColumnProfiler;
use Webkul\SmartImport\Recipe\SourceRow;

function smartImportDecimalOf(array $values): ?string
{
    $rows = array_map(fn (string $value, int $index): SourceRow => new SourceRow($index + 2, ['Weight' => $value]), $values, array_keys($values));

    return (new ColumnProfiler)->profile(['Weight'], $rows)[0]->decimal;
}

it('settles the decimal mark of a column from the values that show it', function (array $values, ?string $decimal): void {
    expect(smartImportDecimalOf($values))->toBe($decimal);
})->with([
    'a leading zero'             => [['12.345', '0.125'], '.'],
    'four whole digits'          => [['12.345', '1234.567'], '.'],
    'a decimal comma'            => [['12,345', '0,125'], ','],
    'fewer than three decimals'  => [['12.345', '7.5'], '.'],
    'only thousands-like values' => [['12.345', '1.250'], null],
    'both marks shown'           => [['0.125', '0,125'], null],
]);

it('counts the cells that list several values and the distinct values they hold', function (): void {
    $values = ['Cotton, Wool', 'wool', 'Cotton,Silk', 'Silk'];
    $rows = array_map(fn (string $value, int $index): SourceRow => new SourceRow($index + 2, ['Material' => $value]), $values, array_keys($values));

    $profile = (new ColumnProfiler)->profile(['Material'], $rows)[0];

    expect($profile->lists)->toBe(2)
        ->and($profile->entries)->toBe(3)
        ->and($profile->distinct)->toBe(4);
});
