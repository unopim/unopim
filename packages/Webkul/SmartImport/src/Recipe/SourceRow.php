<?php

namespace Webkul\SmartImport\Recipe;

final readonly class SourceRow
{
    /**
     * Keep named source values with their original row number and reader diagnostics.
     *
     * @param  int  $number  Row number in the uploaded file
     * @param  array<string, string|null>  $values  Keyed by column name
     * @param  list<array{code: string, column: string|null}>  $problems
     * @param  array<string, true>  $numbers  Columns whose value the file stored as a number, written with a decimal point
     */
    public function __construct(
        public int $number,
        public array $values,
        public array $problems = [],
        public array $numbers = [],
    ) {}

    /**
     * Copy of the row with other values; a column whose value changed is no longer a stored number.
     *
     * @param  array<string, string|null>  $values
     */
    public function withValues(array $values): self
    {
        $numbers = array_filter($this->numbers, fn (bool $number, string $column): bool => ($values[$column] ?? null) === ($this->values[$column] ?? null), ARRAY_FILTER_USE_BOTH);

        return new self($this->number, $values, $this->problems, $numbers);
    }

    /**
     * Whether the cell held a number rather than text.
     */
    public function isNumber(string $column): bool
    {
        return isset($this->numbers[$column]);
    }
}
