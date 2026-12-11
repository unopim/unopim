<?php

namespace Webkul\SmartImport\Contracts;

use Illuminate\Support\Collection;
use Webkul\SmartImport\Checks\CheckContext;
use Webkul\SmartImport\Models\SmartImportRow;

interface RowCheck
{
    /**
     * Report problems of a chunk of rows on the context.
     *
     * @param  Collection<int, SmartImportRow>  $rows
     */
    public function check(CheckContext $context, Collection $rows): void;
}
