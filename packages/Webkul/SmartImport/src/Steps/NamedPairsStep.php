<?php

namespace Webkul\SmartImport\Steps;

use Webkul\SmartImport\Contracts\RowStep;

/**
 * Adds a column for every name one column gives to the value of its neighbour, such as "Option1 Name" and "Option1 Value".
 * A blank name repeats the one above it, since exports state it on the first row of a product only.
 */
class NamedPairsStep implements RowStep
{
    /**
     * Validation rules for the options this step accepts.
     */
    public function rules(): array
    {
        return [
            'pairs'         => ['required', 'list'],
            'pairs.*.name'  => ['required', 'string'],
            'pairs.*.value' => ['required', 'string'],
            'names'         => ['required', 'array'],
            'names.*'       => ['string'],
        ];
    }

    /**
     * Reshape a stream of source rows.
     */
    public function apply(iterable $rows, array $options): iterable
    {
        $names = array_change_key_case($options['names']);
        $last = [];

        foreach ($rows as $row) {
            $values = $row->values;

            foreach ($names as $column) {
                $values[$column] ??= null;
            }

            foreach ($options['pairs'] as $index => $pair) {
                $name = mb_strtolower(trim((string) ($row->values[$pair['name']] ?? '')));
                $name = $last[$index] = $name !== '' ? $name : $last[$index] ?? '';
                $value = $row->values[$pair['value']] ?? null;

                if (isset($names[$name]) && trim((string) $value) !== '') {
                    $values[$names[$name]] = $value;
                }
            }

            yield $row->withValues($values);
        }
    }
}
