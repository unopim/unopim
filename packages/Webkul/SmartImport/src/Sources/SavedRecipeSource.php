<?php

namespace Webkul\SmartImport\Sources;

use Webkul\SmartImport\Analysis\DetectedTable;
use Webkul\SmartImport\Contracts\RecipeSource;
use Webkul\SmartImport\Models\SmartImportRecipe;

/**
 * The mapping last saved for a file with the same columns.
 */
class SavedRecipeSource implements RecipeSource
{
    public function propose(DetectedTable $table, array $profiles): ?array
    {
        return SmartImportRecipe::query()->ownedBySignedIn()->where('fingerprint', $table->fingerprint())->latest('updated_at')->value('definition');
    }
}
