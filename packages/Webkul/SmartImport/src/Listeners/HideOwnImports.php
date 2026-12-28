<?php

namespace Webkul\SmartImport\Listeners;

use Illuminate\Database\Query\Builder;
use Webkul\SmartImport\Publishing\Publisher;

/**
 * Keeps the imports made by Smart Import out of the list of imports people set up themselves.
 */
class HideOwnImports
{
    /**
     * Leave Smart Import jobs out of the imports query.
     */
    public function handle(Builder $query): void
    {
        $query->where(fn (Builder $query): Builder => $query
            ->whereNull('file_path')
            ->orWhereNotLike('file_path', Publisher::FILE_PREFIX.'%'));
    }
}
