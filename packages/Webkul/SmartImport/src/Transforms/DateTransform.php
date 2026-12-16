<?php

namespace Webkul\SmartImport\Transforms;

use Webkul\SmartImport\Contracts\CellTransform;
use Webkul\SmartImport\Exceptions\CannotTransformException;

class DateTransform implements CellTransform
{
    /**
     * Validation rules for the options this transform accepts.
     */
    public function rules(): array
    {
        return ['format' => ['required', 'string']];
    }

    /**
     * Clean a filled cell value.
     */
    public function apply(string $value, array $options): string
    {
        $date = \DateTimeImmutable::createFromFormat('!'.$options['format'], $value);

        throw_if($date === false || \DateTimeImmutable::getLastErrors() !== false, CannotTransformException::class);

        return $date->format('Y-m-d');
    }
}
