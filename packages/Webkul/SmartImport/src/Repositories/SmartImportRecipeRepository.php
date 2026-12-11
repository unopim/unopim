<?php

namespace Webkul\SmartImport\Repositories;

use Webkul\Core\Eloquent\Repository;
use Webkul\SmartImport\Models\SmartImportRecipe;

class SmartImportRecipeRepository extends Repository
{
    public function model(): string
    {
        return SmartImportRecipe::class;
    }
}
