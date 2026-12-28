<?php

namespace Webkul\SmartImport\Analysis;

final readonly class ColumnProfile
{
    /**
     * Keep the sampled values and inferred formats used to propose a column mapping.
     *
     * @param  int  $distinct  Distinct values, counted up to the tracking limit
     * @param  list<string>  $samples
     * @param  int  $numbers  Filled cells the file stored as numbers
     * @param  string|null  $decimal  Decimal mark of the numbers typed as text, when the values that show it agree
     * @param  int  $plainNumbers  Filled cells holding a plain number, stored as one or typed as "12" or "12.5"
     * @param  int  $lists  Filled cells holding several values with a separator between them
     * @param  int  $entries  Distinct values once such cells are split, counted up to the tracking limit
     * @param  string|null  $separator  Mark between the values of such cells, null when no cell holds several
     * @param  int  $listed  Values of all filled cells once split, repeats included
     * @param  array<string, int>  $currencies  Cells stating each currency, as "24 INR" or "₹24" do; a code in small letters counts only in a price column
     */
    public function __construct(
        public string $column,
        public int $filled,
        public int $distinct,
        public array $samples,
        public int $numbers = 0,
        public ?string $decimal = null,
        public int $plainNumbers = 0,
        public int $lists = 0,
        public int $entries = 0,
        public ?string $separator = null,
        public int $listed = 0,
        public array $currencies = [],
    ) {}

    /**
     * Whether no row fills the column.
     */
    public function isEmpty(): bool
    {
        return $this->filled === 0;
    }
}
