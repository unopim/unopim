<?php

namespace Webkul\SmartImport\Contracts;

use Webkul\SmartImport\Analysis\ColumnProfile;
use Webkul\SmartImport\Analysis\DetectedTable;

interface RecipeSource
{
    /**
     * Propose a recipe definition for a file, or null to leave it to the next source.
     *
     * @param  list<ColumnProfile>  $profiles
     * @return array<string, mixed>|null
     */
    public function propose(DetectedTable $table, array $profiles): ?array;
}
