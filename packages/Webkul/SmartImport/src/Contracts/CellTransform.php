<?php

namespace Webkul\SmartImport\Contracts;

use Webkul\SmartImport\Exceptions\CannotTransformException;

interface CellTransform
{
    /**
     * Validation rules for the options this transform accepts.
     *
     * @return array<string, mixed>
     */
    public function rules(): array;

    /**
     * Clean a filled cell value. Besides its own options, a transform is told in "stored_number"
     * whether the file stored the value as a number, written with a decimal point.
     *
     * @param  array<string, mixed>  $options
     *
     * @throws CannotTransformException when the value cannot be read with certainty
     */
    public function apply(string $value, array $options): string;
}
