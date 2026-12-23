<?php

namespace Webkul\SmartImport\Repositories;

use Webkul\Core\Eloquent\Repository;
use Webkul\SmartImport\Contracts\SmartImportRecipe;

class SmartImportRecipeRepository extends Repository
{
    /**
     * Specify model class name.
     */
    public function model(): string
    {
        return SmartImportRecipe::class;
    }

    /**
     * Save the definition under the admin's recipe of this name and file shape, creating it when missing; the owner is never mass assigned.
     *
     * @param  array<string, mixed>  $definition
     */
    public function keepFor(?int $adminId, string $name, ?string $fingerprint, array $definition): SmartImportRecipe
    {
        $owned = ['name' => $name, 'fingerprint' => $fingerprint, 'admin_id' => $adminId];

        $recipe = $this->getModel()->newQuery()->where($owned)->first() ?? $this->getModel()->newInstance()->forceFill($owned);

        $recipe->definition = $definition;
        $recipe->save();
        $recipe->touch();

        return $recipe;
    }
}
