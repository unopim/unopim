<?php

namespace Webkul\SmartImport\Readers;

final readonly class RawRow
{
    /**
     * Keep source positions and numeric cell types alongside the displayed text.
     *
     * @param  int  $number  Row number as the user sees it in a spreadsheet
     * @param  list<string|null>  $cells
     * @param  array<int, string>  $problems  Problem codes keyed by cell index
     * @param  list<int>  $numbers  Indexes of cells the workbook stored as numbers, written with a decimal point
     */
    public function __construct(
        public int $number,
        public array $cells,
        public array $problems = [],
        public array $numbers = [],
    ) {}

    /**
     * Number of cells holding a value.
     */
    public function filledCount(): int
    {
        return count(array_filter($this->cells, fn (?string $cell): bool => $cell !== null && trim($cell) !== ''));
    }
}
