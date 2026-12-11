<?php

namespace Webkul\SmartImport\Analysis;

use Webkul\SmartImport\Recipe\SourceRow;
use Webkul\SmartImport\Recipe\StatedCurrency;
use Webkul\SmartImport\Recipe\Text;

class ColumnProfiler
{
    /**
     * Distinct values remembered per column, bounding memory on large files.
     */
    protected const int TRACKED_VALUES = 500;

    protected const int SAMPLES = 5;

    /**
     * Currencies remembered per column; a price column states one or a few.
     */
    protected const int CURRENCIES = 10;

    public const int SAMPLE_LENGTH = 120;

    /**
     * Marks that separate the values of one cell, the least likely to be part of a value first.
     */
    public const array SEPARATORS = ['|', ';', ','];

    /**
     * Summarise every column over all rows.
     *
     * @param  list<string>  $columns
     * @param  iterable<SourceRow>  $rows
     * @return list<ColumnProfile>
     */
    public function profile(array $columns, iterable $rows): array
    {
        $filled = array_fill_keys($columns, 0);
        $values = array_fill_keys($columns, []);
        $samples = array_fill_keys($columns, []);
        $numbers = array_fill_keys($columns, 0);
        $plain = array_fill_keys($columns, 0);
        $marks = array_fill_keys($columns, ['.' => 0, ',' => 0]);
        $lists = array_fill_keys($columns, array_fill_keys(self::SEPARATORS, 0));
        $entries = array_fill_keys($columns, array_fill_keys(self::SEPARATORS, []));
        $listed = array_fill_keys($columns, array_fill_keys(self::SEPARATORS, 0));
        $currencies = array_fill_keys($columns, []);
        $isPrice = array_combine($columns, array_map(Text::isPriceName(...), $columns));

        foreach ($rows as $row) {
            foreach ($row->values as $column => $value) {
                $value = trim((string) $value);

                if ($value === '') {
                    continue;
                }

                $filled[$column]++;

                if ($row->isNumber((string) $column) || preg_match('/^-?\d+(\.\d+)?$/', $value) === 1) {
                    $plain[$column]++;
                }

                if ($row->isNumber((string) $column)) {
                    $numbers[$column]++;
                } elseif (($mark = $this->decimalMark($value)) !== null) {
                    $marks[$column][$mark]++;
                } elseif (($currency = StatedCurrency::ofAmount($value, anyCase: $isPrice[$column])) !== null && (isset($currencies[$column][$currency]) || count($currencies[$column]) < self::CURRENCIES)) {
                    $currencies[$column][$currency] = ($currencies[$column][$currency] ?? 0) + 1;
                }

                foreach (self::SEPARATORS as $separator) {
                    $parts = str_contains($value, $separator) ? array_filter(array_map(trim(...), explode($separator, $value, self::TRACKED_VALUES + 1)), fn (string $part): bool => $part !== '') : [$value];

                    if (count($parts) > 1) {
                        $lists[$column][$separator]++;
                    }

                    $listed[$column][$separator] += count($parts);

                    foreach ($parts as $part) {
                        if (count($entries[$column][$separator]) >= self::TRACKED_VALUES) {
                            break;
                        }

                        $entries[$column][$separator][hash('xxh3', mb_strtolower($part))] = true;
                    }
                }

                $key = hash('xxh3', $value);

                if (isset($values[$column][$key]) || count($values[$column]) >= self::TRACKED_VALUES) {
                    continue;
                }

                $values[$column][$key] = true;

                if (count($samples[$column]) < self::SAMPLES) {
                    $samples[$column][] = mb_substr($value, 0, self::SAMPLE_LENGTH);
                }
            }
        }

        return array_map(function (string $column) use ($filled, $values, $samples, $numbers, $marks, $plain, $lists, $entries, $listed, $currencies): ColumnProfile {
            $separator = array_find(self::SEPARATORS, fn (string $separator): bool => $lists[$column][$separator] > 0);

            return new ColumnProfile(
                $column,
                $filled[$column],
                count($values[$column]),
                $samples[$column],
                $numbers[$column],
                match (true) {
                    $marks[$column]['.'] > 0 && $marks[$column][','] === 0 => '.',
                    $marks[$column][','] > 0 && $marks[$column]['.'] === 0 => ',',
                    default                                                => null,
                },
                $plain[$column],
                $lists[$column][$separator ?? ','],
                count($entries[$column][$separator ?? ',']),
                $separator,
                $listed[$column][$separator ?? ','],
                $currencies[$column],
            );
        }, $columns);
    }

    /**
     * Decimal mark a number shows beyond doubt: "28.9", "0.125" and "1,234.5" show a dot, "1.234,5" a comma; "1.234" shows none,
     * because only a group of one to three digits that does not start with zero can come before a thousands separator.
     */
    protected function decimalMark(string $value): ?string
    {
        if (! preg_match('/^[+-]?\d{1,3}(?:[.,\s\x{00A0}\']?\d)*(?:[.,]\d+)?$/u', $value) || ! preg_match('/[.,]/', $value)) {
            return null;
        }

        $dot = strrpos($value, '.');
        $comma = strrpos($value, ',');

        if ($dot !== false && $comma !== false) {
            return $dot > $comma ? '.' : ',';
        }

        $mark = $dot !== false ? '.' : ',';

        return match (true) {
            substr_count($value, $mark) > 1                            => $mark === '.' ? ',' : '.',
            preg_match('/^[+-]?[1-9]\d{0,2}[.,]\d{3}$/', $value) !== 1 => $mark,
            default                                                    => null,
        };
    }
}
