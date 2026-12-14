<?php

namespace Webkul\SmartImport\Sources;

use Webkul\SmartImport\Analysis\DetectedTable;
use Webkul\SmartImport\Contracts\RecipeSource;
use Webkul\SmartImport\Models\SmartImportRecipeProxy;

/**
 * The mapping last saved for a file with the same columns.
 */
class SavedRecipeSource implements RecipeSource
{
    /**
     * Name the source is registered under in smart_import.sources.
     */
    public const string NAME = 'saved';

    /**
     * Propose a recipe definition for a file, or null to leave it to the next source.
     */
    public function propose(DetectedTable $table, array $profiles): ?array
    {
        $definition = SmartImportRecipeProxy::query()->ownedBySignedIn()->where('fingerprint', $table->fingerprint())->latest('updated_at')->value('definition');

        return $definition === null ? null : [...$definition, 'reasons' => array_fill_keys(array_column($definition['targets'] ?? [], 'from'), 'saved')];
    }
}
