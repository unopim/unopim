<?php

namespace Webkul\SmartImport\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Webkul\SmartImport\Contracts\SmartImportRecipe as SmartImportRecipeContract;

#[Fillable(['name', 'fingerprint', 'definition', 'job_instances_id', 'admin_id'])]
#[Table(name: 'smart_import_recipes')]
class SmartImportRecipe extends Model implements SmartImportRecipeContract
{
    /**
     * Mappings the signed-in admin saved: another admin's mapping is never applied, least of all by a feed that imports on its own.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function ownedBySignedIn(Builder $query): void
    {
        $query->where('admin_id', auth()->guard('admin')->id());
    }

    protected function casts(): array
    {
        return ['definition' => 'array'];
    }
}
