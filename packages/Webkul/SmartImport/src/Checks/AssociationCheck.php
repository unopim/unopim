<?php

namespace Webkul\SmartImport\Checks;

use Illuminate\Support\Collection;
use Webkul\Product\Type\AbstractType;
use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Contracts\RowCheck;
use Webkul\SmartImport\Models\SmartImportRow;

/**
 * The importer drops related products it does not know, so they are reported.
 */
class AssociationCheck implements RowCheck
{
    public function __construct(protected Catalog $catalog) {}

    public function check(CheckContext $context, Collection $rows): void
    {
        $wanted = $rows->flatMap(fn (SmartImportRow $row): array => array_merge(...array_values($this->related($row)) ?: [[]]))->unique();

        if ($wanted->isEmpty()) {
            return;
        }

        $known = $this->catalog->products($wanted->all());

        $inFile = SmartImportRow::query()
            ->where('run_id', $context->run->id)
            ->whereIn('sku', $wanted->values())
            ->pluck('sku')
            ->flip();

        foreach ($rows as $row) {
            foreach ($this->related($row) as $section => $skus) {
                foreach ($skus as $sku) {
                    if (! isset($known[mb_strtolower($sku)]) && ! isset($inFile[$sku])) {
                        $context->warn($row, 'related_unknown', $section, $sku);
                    }
                }
            }
        }
    }

    /**
     * @return array<string, list<string>>
     */
    protected function related(SmartImportRow $row): array
    {
        $related = [];

        foreach (AbstractType::ASSOCIATION_SECTIONS as $section) {
            $skus = array_map(trim(...), explode(',', (string) $row->value($section)));

            $related[$section] = array_values(array_filter($skus, fn (string $sku): bool => $sku !== ''));
        }

        return $related;
    }
}
