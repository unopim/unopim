<?php

namespace Webkul\SmartImport\Contracts;

use Webkul\SmartImport\Recipe\SourceRow;

interface RowStep
{
    /**
     * Validation rules for the options this step accepts.
     *
     * @return array<string, mixed>
     */
    public function rules(): array;

    /**
     * Reshape a stream of source rows.
     *
     * @param  iterable<SourceRow>  $rows
     * @param  array<string, mixed>  $options
     * @return iterable<SourceRow>
     */
    public function apply(iterable $rows, array $options): iterable;
}
