<?php

namespace Webkul\SmartImport\Recipe;

final readonly class ConvertedRow
{
    /**
     * Keep mapped fields and conversion problems tied to their source row number.
     *
     * @param  int  $number  Row number in the uploaded file
     * @param  list<array{to: string, locale: string|null, channel: string|null, currency: string|null, stated?: bool, value: string}>  $fields  "stated" marks a currency the amount itself names, until the catalog checks it
     * @param  list<array{code: string, column: string|null}>  $problems
     */
    public function __construct(
        public int $number,
        public array $fields,
        public array $problems = [],
    ) {}

    /**
     * Value of an unscoped field.
     */
    public function value(string $to): ?string
    {
        return array_find($this->fields, fn (array $field): bool => $field['to'] === $to)['value'] ?? null;
    }
}
