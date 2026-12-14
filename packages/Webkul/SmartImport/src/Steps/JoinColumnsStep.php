<?php

namespace Webkul\SmartImport\Steps;

use Webkul\SmartImport\Contracts\RowStep;

/**
 * Joins the filled cells of several columns into one, such as category levels into a path.
 */
class JoinColumnsStep implements RowStep
{
    /**
     * Validation rules for the options this step accepts.
     */
    public function rules(): array
    {
        return [
            'columns'   => ['required', 'list', 'min:2'],
            'columns.*' => ['string'],
            'separator' => ['required', 'string', 'max:5'],
            'into'      => ['required', 'string'],
        ];
    }

    /**
     * Reshape a stream of source rows.
     */
    public function apply(iterable $rows, array $options): iterable
    {
        foreach ($rows as $row) {
            $parts = array_filter(
                array_map(fn (string $column): string => trim((string) ($row->values[$column] ?? '')), $options['columns']),
                fn (string $part): bool => $part !== '',
            );

            yield $row->withValues([...$row->values, $options['into'] => $parts === [] ? null : implode($options['separator'], $parts)]);
        }
    }
}
