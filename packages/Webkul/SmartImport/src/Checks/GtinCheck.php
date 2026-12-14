<?php

namespace Webkul\SmartImport\Checks;

use Illuminate\Support\Collection;
use Webkul\Product\Models\ProductProxy;
use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Catalog\Gtin;
use Webkul\SmartImport\Contracts\RowCheck;
use Webkul\SmartImport\Models\SmartImportRow;
use Webkul\SmartImport\Models\SmartImportRowProxy;

/**
 * Barcodes must be valid and belong to one product, in the file and in the catalog.
 * A barcode shared by two SKUs blocks the row only when the attribute is unique; otherwise the merchant may accept it as a warning,
 * since one item sold under two codes is real data.
 */
class GtinCheck implements RowCheck
{
    public function __construct(
        protected Gtin $gtin,
        protected Catalog $catalog,
    ) {}

    public function check(CheckContext $context, Collection $rows): void
    {
        $repeated = SmartImportRowProxy::query()
            ->where('run_id', $context->run->id)
            ->whereIn('gtin', $rows->pluck('gtin')->filter()->unique()->values())
            ->groupBy('gtin')
            ->havingRaw('count(distinct sku) > 1')
            ->pluck('gtin')
            ->flip();

        $owners = $this->owners($rows);

        foreach ($rows as $row) {
            foreach ($row->fields as $field) {
                if (! $this->gtin->isGtinAttribute($field['to'])) {
                    continue;
                }

                if (! $this->gtin->isValid($field['value'])) {
                    $context->hold($row, 'gtin_invalid', $field['to'], $field['value']);

                    continue;
                }

                $report = $this->isUnique($context, $row, $field['to']) ? $context->hold(...) : $context->warn(...);

                if (isset($repeated[$this->gtin->comparable($field['value'])])) {
                    $report($row, 'gtin_repeated', $field['to'], $field['value']);
                }

                $owner = $owners[$field['to']][$field['value']] ?? null;

                if ($owner !== null && $owner !== $row->sku) {
                    $report($row, 'gtin_in_catalog', $field['to'], $owner);
                }
            }
        }
    }

    /**
     * SKU holding each barcode in the catalog.
     *
     * @param  Collection<int, SmartImportRow>  $rows
     * @return array<string, array<string, string>>
     */
    protected function owners(Collection $rows): array
    {
        $values = [];

        foreach ($rows as $row) {
            foreach ($row->fields as $field) {
                if ($this->gtin->isGtinAttribute($field['to']) && $field['locale'] === null && $field['channel'] === null) {
                    $values[$field['to']][] = (string) $field['value'];
                }
            }
        }

        $owners = [];

        foreach ($values as $attribute => $codes) {
            $products = (ProductProxy::modelClass())::query()
                ->whereIn("values->common->{$attribute}", array_values(array_unique($codes)))
                ->get(['id', 'sku', 'values']);

            foreach ($products as $product) {
                $owners[$attribute][(string) ($product->values['common'][$attribute] ?? '')] = $product->sku;
            }
        }

        return $owners;
    }

    protected function isUnique(CheckContext $context, SmartImportRow $row, string $attribute): bool
    {
        return (bool) ($this->catalog->attributes($context->family($row))[$attribute]->is_unique ?? false);
    }
}
