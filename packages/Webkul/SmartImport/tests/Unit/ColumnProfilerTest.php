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

it('splits a cell packed with values no further than it remembers them', function (): void {
    $rows = [new SourceRow(2, ['Material' => implode(',', range(1, 100000))])];

    $profile = (new ColumnProfiler)->profile(['Material'], $rows)[0];

    expect([$profile->separator, $profile->lists, $profile->entries])->toBe([',', 1, 500]);
});

it('finds the separator between the values of a cell and counts the values it gives', function (array $values, ?string $separator, int $lists, int $entries): void {
    $rows = array_map(fn (string $value, int $index): SourceRow => new SourceRow($index + 2, ['Material' => $value]), $values, array_keys($values));

    $profile = (new ColumnProfiler)->profile(['Material'], $rows)[0];

    expect([$profile->separator, $profile->lists, $profile->entries])->toBe([$separator, $lists, $entries]);
})->with([
    'commas'                   => [['Cotton, Wool', 'wool', 'Cotton,Silk', 'Silk'], ',', 2, 3],
    'pipes'                    => [['Cotton|Wool', 'Wool', 'Silk|Cotton'], '|', 2, 3],
    'semicolons'               => [['Cotton; Wool', 'Wool'], ';', 1, 2],
    'pipes beside commas'      => [['Cotton, soft|Wool', 'Wool'], '|', 1, 2],
    'empty entries at the end' => [['Cotton|||', 'Wool||'], null, 0, 2],
    'one value per cell'       => [['Cotton', 'Wool'], null, 0, 2],
]);
