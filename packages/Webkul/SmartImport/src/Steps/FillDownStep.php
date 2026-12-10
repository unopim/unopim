<?php

namespace Webkul\SmartImport\Steps;

use Webkul\SmartImport\Contracts\RowStep;

/**
 * Repeats the last value of a column on the blank cells below it.
 */
class FillDownStep implements RowStep
{
    public function rules(): array
    {
        return [
            'columns'   => ['required', 'list'],
            'columns.*' => ['string'],
        ];
    }

    public function apply(iterable $rows, array $options): iterable
    {
        $last = [];

        foreach ($rows as $row) {
            $values = $row->values;

            foreach ($options['columns'] as $column) {
                if (trim((string) ($values[$column] ?? '')) === '') {
                    $values[$column] = $last[$column] ?? null;
                } else {
                    $last[$column] = $values[$column];
                }
            }

            yield $row->withValues($values);
        }
    }
}
