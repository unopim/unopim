<?php

namespace Webkul\SmartImport\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Webkul\Core\Eloquent\Repository;
use Webkul\SmartImport\Contracts\SmartImportRow;

class SmartImportRowRepository extends Repository
{
    /**
     * Specify model class name.
     */
    public function model(): string
    {
        return SmartImportRow::class;
    }

    /**
     * The first row of each SKU in a run, keyed by SKU: a SKU the file repeats is loaded once, however often it repeats.
     *
     * @param  iterable<int, string|null>  $skus
     */
    public function firstBySku(int $runId, iterable $skus): Collection
    {
        $skus = collect($skus)->filter(fn (?string $sku): bool => $sku !== null && $sku !== '')->uniqueStrict()->values();

        if ($skus->isEmpty()) {
            return new Collection;
        }

        return $this->getModel()->newQuery()
            ->whereIn('id', fn (Builder $query): Builder => $query->from('smart_import_rows')
                ->selectRaw('min(id)')
                ->where('run_id', $runId)
                ->whereIn('sku', $skus)
                ->groupBy('sku'))
            ->get()
            ->keyBy('sku');
    }
}
