<?php

namespace Webkul\SmartImport\Analysis;

use Webkul\SmartImport\Contracts\TableReader;
use Webkul\SmartImport\Recipe\SourceRow;

class TableRows
{
    /**
     * Stream the data rows below the header, keyed by column name.
     *
     * Values beyond the last header are flagged rather than dropped.
     *
     * @return iterable<SourceRow>
     */
    public function stream(TableReader $reader, DetectedTable $table): iterable
    {
        $width = count($table->columns);

        foreach ($reader->rows($table->sheet) as $row) {
            if ($row->number <= $table->headerRow) {
                continue;
            }

            $problems = [];

            foreach ($row->problems as $index => $code) {
                $problems[] = ['code' => $code, 'column' => $table->columns[$index] ?? '#'.($index + 1)];
            }

            $overflow = array_filter(array_slice($row->cells, $width), fn (?string $cell): bool => trim((string) $cell) !== '');

            if ($overflow !== []) {
                $problems[] = ['code' => 'extra_cells', 'column' => null];
            }

            yield new SourceRow(
                $row->number,
                array_combine($table->columns, array_pad(array_slice($row->cells, 0, $width), $width, null)),
                $problems,
                array_fill_keys(array_map(fn (int $index): string => $table->columns[$index], array_filter($row->numbers, fn (int $index): bool => $index < $width)), true),
            );
        }
    }
}
