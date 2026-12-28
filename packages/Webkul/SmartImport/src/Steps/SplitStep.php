<?php

namespace Webkul\SmartImport\Steps;

use Webkul\SmartImport\Contracts\RowStep;

/**
 * Splits a column into several; the last one keeps whatever remains.
 */
class SplitStep implements RowStep
{
    /**
     * Validation rules for the options this step accepts.
     */
    public function rules(): array
    {
        return [
            'column'    => ['required', 'string'],
            'separator' => ['required', 'string', 'max:5'],
            'into'      => ['required', 'list', 'min:2'],
            'into.*'    => ['string'],
        ];
    }

    /**
     * Reshape a stream of source rows.
     */
    public function apply(iterable $rows, array $options): iterable
    {
        $count = count($options['into']);

        foreach ($rows as $row) {
            $parts = explode($options['separator'], (string) ($row->values[$options['column']] ?? ''), $count);

            yield $row->withValues([
                ...$row->values,
                ...array_combine($options['into'], array_pad(array_map(trim(...), $parts), $count, null)),
            ]);
        }
    }
}
