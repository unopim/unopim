<?php

namespace Webkul\SmartImport\Providers;

use Webkul\Core\Providers\CoreModuleServiceProvider;
use Webkul\SmartImport\Models\SmartImportRecipe;
use Webkul\SmartImport\Models\SmartImportRow;
use Webkul\SmartImport\Models\SmartImportRun;

class ModuleServiceProvider extends CoreModuleServiceProvider
{
    protected $models = [
        SmartImportRun::class,
        SmartImportRow::class,
        SmartImportRecipe::class,
    ];
}
