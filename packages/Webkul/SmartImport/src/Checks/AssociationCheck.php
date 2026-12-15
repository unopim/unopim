<?php

namespace Webkul\SmartImport\Checks;

use Illuminate\Support\Collection;
use Webkul\Product\Type\AbstractType;
use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Contracts\RowCheck;
use Webkul\SmartImport\Models\SmartImportRow;
use Webkul\SmartImport\Models\SmartImportRowProxy;

/**
 * The importer drops related products it does not know, so they are reported.
 */
class AssociationCheck implements RowCheck
{
    /**
     * Rows looked up together, and SKUs in one query, so neither grows with the text of a file.
     */
    protected const int ROWS = 25;

    protected const int LOOKUP = 1000;

    public function __construct(protected Catalog $catalog) {}

    /**
     * Report problems of a chunk of rows on the context.
     */
    public function check(CheckContext $context, Collection $rows): void
    {
        foreach ($rows->chunk(self::ROWS) as $group) {
            $this->checkGroup($context, $group);
        }
    }

    /**
     * SKUs are compared exactly, as the importer links them: a case-insensitive database collation would otherwise pass a link it drops.
     *
     * @param  Collection<int, SmartImportRow>  $rows
     */
    protected function checkGroup(CheckContext $context, Collection $rows): void
    {
        $related = $rows->map(fn (SmartImportRow $row): array => $this->related($row));

        $wanted = $related->flatten()->uniqueStrict()->values();

        if ($wanted->isEmpty()) {
            return;
        }

        $known = array_fill_keys($this->catalog->skus($wanted->all()), true);
        $inFile = [];

        foreach ($wanted->chunk(self::LOOKUP) as $skus) {
            $inFile += SmartImportRowProxy::query()->where('run_id', $context->run->id)->whereIn('sku', $skus)->pluck('sku')->flip()->all();
        }

        foreach ($rows as $key => $row) {
            foreach ($related[$key] as $section => $skus) {
                foreach ($skus as $sku) {
                    if (! isset($known[$sku]) && ! isset($inFile[$sku])) {
                        $context->warn($row, 'related_unknown', $section, $sku);
                    }
                }
            }
        }
    }

    /**
     * The products a row links, as many of each cell as the importer reads.
     *
     * @return array<string, list<string>>
     */
    protected function related(SmartImportRow $row): array
    {
        $most = (int) config('smart_import.limits.related_skus');
        $related = [];

        foreach (AbstractType::ASSOCIATION_SECTIONS as $section) {
            $skus = array_map(trim(...), array_slice(explode(',', (string) $row->value($section), $most + 1), 0, $most));

            $related[$section] = array_values(array_filter($skus, fn (string $sku): bool => $sku !== ''));
        }

        return $related;
    }
}
