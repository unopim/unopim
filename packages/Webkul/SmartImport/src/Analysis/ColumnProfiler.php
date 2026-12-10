<?php

namespace Webkul\SmartImport\Analysis;

use Webkul\SmartImport\Recipe\SourceRow;

class ColumnProfiler
{
    /**
     * Distinct values remembered per column, bounding memory on large files.
     */
    protected const int TRACKED_VALUES = 500;

    protected const int SAMPLES = 5;

    protected const int SAMPLE_LENGTH = 120;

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
        $lists = array_fill_keys($columns, 0);
        $entries = array_fill_keys($columns, []);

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
                }

                $parts = str_contains($value, ',') ? array_filter(array_map(trim(...), explode(',', $value)), fn (string $part): bool => $part !== '') : [$value];

                if (count($parts) > 1) {
                    $lists[$column]++;
                }

                foreach ($parts as $part) {
                    if (count($entries[$column]) >= self::TRACKED_VALUES) {
                        break;
                    }

                    $entries[$column][hash('xxh3', mb_strtolower($part))] = true;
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

        return array_map(fn (string $column): ColumnProfile => new ColumnProfile(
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
            $lists[$column],
            count($entries[$column]),
        ), $columns);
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
