<?php

namespace Webkul\SmartImport\Transforms;

use Webkul\SmartImport\Contracts\CellTransform;

/**
 * Turns a delimited cell into the comma-separated list UnoPim expects, without empty entries.
 *
 * "before" keeps only the part of each entry in front of that mark.
 */
class ListTransform implements CellTransform
{
    /**
     * Validation rules for the options this transform accepts.
     */
    public function rules(): array
    {
        return [
            'separator' => ['required', 'string', 'max:5'],
            'before'    => ['sometimes', 'filled', 'string', 'max:5'],
        ];
    }

    /**
     * Clean a filled cell value.
     */
    public function apply(string $value, array $options): string
    {
        $entries = explode($options['separator'], $value);

        if (isset($options['before'])) {
            $entries = array_map(fn (string $entry): string => explode($options['before'], $entry, 2)[0], $entries);
        }

        $entries = array_map(trim(...), $entries);

        return implode(',', array_unique(array_filter($entries, fn (string $entry): bool => $entry !== '')));
    }
}
