<?php

namespace Webkul\SmartImport\Contracts;

use Webkul\SmartImport\Models\SmartImportRun;

interface CatalogCreator
{
    public const string PERMISSION = 'data_transfer.smart_imports.create';

    /**
     * Add what the rows of the run name but the catalog lacks; how many were made.
     */
    public function create(SmartImportRun $run): int;
}
