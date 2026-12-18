<?php

namespace Webkul\SmartImport\Transforms;

use Webkul\SmartImport\Contracts\CellTransform;
use Webkul\SmartImport\Exceptions\CannotTransformException;

class BooleanTransform implements CellTransform
{
    /**
     * Validation rules for the options this transform accepts.
     */
    public function rules(): array
    {
        return [
            'true'    => ['sometimes', 'list'],
            'true.*'  => ['string'],
            'false'   => ['sometimes', 'list'],
            'false.*' => ['string'],
            'negate'  => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Clean a filled cell value.
     */
    public function apply(string $value, array $options): string
    {
        $value = mb_strtolower($value);

        $isTrue = match (true) {
            in_array($value, array_map(mb_strtolower(...), $options['true'] ?? []), true)  => true,
            in_array($value, array_map(mb_strtolower(...), $options['false'] ?? []), true) => false,
            default                                                                        => filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
        };

        throw_if($isTrue === null, CannotTransformException::class);

        return $isTrue !== (bool) ($options['negate'] ?? false) ? 'true' : 'false';
    }
}
