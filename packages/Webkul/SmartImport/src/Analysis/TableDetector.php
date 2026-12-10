<?php

namespace Webkul\SmartImport\Analysis;

use Webkul\SmartImport\Contracts\TableReader;
use Webkul\SmartImport\Exceptions\UnreadableFileException;
use Webkul\SmartImport\Readers\RawRow;
use Webkul\SmartImport\Recipe\Text;

class TableDetector
{
    /**
     * Rows inspected at the top of each sheet.
     */
    protected const int SCANNED_ROWS = 60;

    /**
     * Find the sheet, unless given, and row holding the column names of the main table.
     *
     * @throws UnreadableFileException
     */
    public function detect(TableReader $reader, ?string $onlySheet = null): DetectedTable
    {
        $best = null;
        $bestScore = 0.0;

        foreach ($onlySheet === null ? $reader->sheets() : [$onlySheet] as $sheet) {
            $rows = $this->take($reader->rows($sheet));

            foreach ($rows as $index => $row) {
                $score = $this->score($row, array_slice($rows, $index + 1));

                if ($score > $bestScore) {
                    $bestScore = $score;
                    $best = new DetectedTable($sheet, $row->number, $this->columnNames($row));
                }
            }
        }

        return $best ?? throw UnreadableFileException::noTable();
    }

    /**
     * Read the table whose header the user picked.
     *
     * @throws UnreadableFileException
     */
    public function at(TableReader $reader, string $sheet, int $headerRow): DetectedTable
    {
        foreach ($reader->rows($sheet) as $row) {
            if ($row->number === $headerRow) {
                return new DetectedTable($sheet, $headerRow, $this->columnNames($row));
            }

            if ($row->number > $headerRow) {
                break;
            }
        }

        throw UnreadableFileException::noTable();
    }

    /**
     * Rate a row as a header: many distinct labels that look unlike data, with filled rows below.
     *
     * @param  list<RawRow>  $below
     */
    protected function score(RawRow $row, array $below): float
    {
        $labels = array_filter(array_map(fn (?string $cell): string => trim((string) $cell), $row->cells), fn (string $label): bool => $label !== '');

        if ($labels === [] || $below === []) {
            return 0.0;
        }

        $dataLike = count(array_filter($labels, fn (string $label, int $index): bool => $this->resembles($label, $below[0]->cells[$index] ?? null)
            || is_numeric(str_replace(',', '.', $label))
            || mb_strlen($label) > 80
            || preg_match('/^(https?:|\d{4}-\d{2}-\d{2}|true$|false$)/i', $label), ARRAY_FILTER_USE_BOTH));

        $distinct = count(array_unique(array_map(mb_strtolower(...), $labels)));

        $covered = array_map(
            fn (RawRow $next): int => count(array_intersect_key(
                array_filter($next->cells, fn (?string $cell): bool => trim((string) $cell) !== ''),
                $labels,
            )),
            $below,
        );

        $typical = array_sum($covered) / count($covered);

        $share = ($distinct - $dataLike) / count($labels);

        return $share <= 0.5 ? 0.0 : $typical * $share + count($labels) * $share - $row->number / 1000;
    }

    /**
     * Whether a label equals the cell below it, or differs from it only in its digits, as values do.
     */
    protected function resembles(string $label, ?string $below): bool
    {
        $below = trim((string) $below);

        return $below !== '' && preg_replace('/\d+/', '0', mb_strtolower($label)) === preg_replace('/\d+/', '0', mb_strtolower($below));
    }

    /**
     * Column names made unique; unnamed columns take their spreadsheet position.
     *
     * @return list<string>
     */
    protected function columnNames(RawRow $row): array
    {
        $names = [];
        $seen = [];

        foreach ($row->cells as $index => $cell) {
            $name = Text::trim(preg_replace('/\s+/u', ' ', (string) $cell));
            $name = $name === '' ? '#'.($index + 1) : $name;
            $unique = $name;

            for ($copy = 2; isset($seen[mb_strtolower($unique)]); $copy++) {
                $unique = "{$name} ({$copy})";
            }

            $seen[mb_strtolower($unique)] = true;
            $names[] = $unique;
        }

        return $names;
    }

    /**
     * @param  iterable<RawRow>  $rows
     * @return list<RawRow>
     */
    protected function take(iterable $rows): array
    {
        $taken = [];

        foreach ($rows as $row) {
            $taken[] = $row;

            if (count($taken) === self::SCANNED_ROWS) {
                break;
            }
        }

        return $taken;
    }
}
