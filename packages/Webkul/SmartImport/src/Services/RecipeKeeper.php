<?php

namespace Webkul\SmartImport\Services;

use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Repositories\SmartImportRecipeRepository;

/**
 * Remembers the mapping of a file for the next file with the same columns.
 */
class RecipeKeeper
{
    /**
     * Find saved mappings by file fingerprint when recording the choices for a run.
     */
    public function __construct(
        protected SmartImportRecipeRepository $recipes
    ) {}

    /**
     * Keep the mapping under its name, or under that of the file.
     */
    public function keep(SmartImportRun $run, ?string $name = null): void
    {
        $name ??= $run->recipe?->fingerprint === $run->fingerprint ? $run->recipe?->name : null;

        $recipe = $this->recipes->keepFor($run->admin_id, $name ?? pathinfo($run->file_name, PATHINFO_FILENAME), $run->fingerprint, $run->definition ?? []);

        $run->update(['recipe_id' => $recipe->id]);
    }
}
