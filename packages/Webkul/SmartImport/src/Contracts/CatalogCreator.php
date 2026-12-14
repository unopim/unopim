<?php

namespace Webkul\SmartImport\Contracts;

use Webkul\SmartImport\Models\SmartImportRun;

interface CatalogCreator
{
    /**
     * Add what the rows of the run name but the catalog lacks; how many were made.
     */
    public function create(SmartImportRun $run): int;
}
