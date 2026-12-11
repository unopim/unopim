<?php

namespace Webkul\SmartImport\Transforms;

use Webkul\SmartImport\Contracts\CellTransform;
use Webkul\SmartImport\Exceptions\CannotTransformException;

class DateTransform implements CellTransform
{
    public function rules(): array
    {
        return ['format' => ['required', 'string']];
    }

    public function apply(string $value, array $options): string
    {
        $date = \DateTimeImmutable::createFromFormat('!'.$options['format'], $value);

        throw_if($date === false || \DateTimeImmutable::getLastErrors() !== false, CannotTransformException::class);

        return $date->format('Y-m-d');
    }
}
