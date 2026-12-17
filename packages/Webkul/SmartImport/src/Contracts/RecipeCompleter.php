<?php

namespace Webkul\SmartImport\Contracts;

use Webkul\SmartImport\Analysis\ColumnProfile;
use Webkul\SmartImport\Analysis\DetectedTable;

interface RecipeCompleter
{
    /**
     * Map columns the sources left unmapped, never changing a column they mapped.
     *
     * @param  list<ColumnProfile>  $profiles
     * @param  array<string, mixed>  $definition  Recipe definition proposed so far
     * @param  array<string, string>  $reasons  Why each mapped column got its target
     * @return array{definition: array<string, mixed>, reasons: array<string, string>}
     */
    public function complete(DetectedTable $table, array $profiles, array $definition, array $reasons): array;
}
