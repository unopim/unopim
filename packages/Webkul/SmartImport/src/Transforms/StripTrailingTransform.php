<?php

namespace Webkul\SmartImport\Transforms;

use Webkul\SmartImport\Contracts\CellTransform;

class StripTrailingTransform implements CellTransform
{
    /**
     * Validation rules for the options this transform accepts.
     */
    public function rules(): array
    {
        return ['text' => ['required', 'string', 'max:5']];
    }

    /**
     * Clean a filled cell value.
     */
    public function apply(string $value, array $options): string
    {
        while ($value !== '' && str_ends_with($value, $options['text'])) {
            $value = rtrim(substr($value, 0, -strlen($options['text'])));
        }

        return $value;
    }
}
