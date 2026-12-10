<?php

namespace Webkul\SmartImport\Checks;

use Illuminate\Support\Collection;
use Webkul\Product\Models\ProductProxy;
use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Catalog\Gtin;
use Webkul\SmartImport\Contracts\RowCheck;
use Webkul\SmartImport\Models\SmartImportRow;

/**
 * A value an attribute keeps unique, such as a URL key, may not already belong to another product of the catalog.
 * Barcodes and SKUs have checks of their own.
 */
class UniqueCheck implements RowCheck
{
    public function __construct(
        protected Catalog $catalog,
        protected Gtin $gtin,
    ) {}

    public function check(CheckContext $context, Collection $rows): void
    {
        $wanted = [];

        foreach ($rows as $row) {
            foreach ($this->uniqueFields($context, $row) as $field) {
                $wanted[$field['to']][] = (string) $field['value'];
            }
        }

        $owners = $this->owners($wanted);

        foreach ($rows as $row) {
            foreach ($this->uniqueFields($context, $row) as $field) {
                $owner = $owners[$field['to']][(string) $field['value']] ?? null;

                if ($owner !== null && mb_strtolower($owner) !== mb_strtolower((string) $row->sku)) {
                    $context->hold($row, 'value_in_catalog', $field['to'], $owner);
                }
            }
        }
    }

    /**
     * Fields of a row whose attribute keeps one value for every channel and locale unique.
     *
     * @return list<array<string, mixed>>
     */
    protected function uniqueFields(CheckContext $context, SmartImportRow $row): array
    {
        $traits = $this->catalog->traits($context->family($row));

        return array_values(array_filter($row->fields, fn (array $field): bool => $field['to'] !== 'sku'
            && ($traits[$field['to']]['unique'] ?? false)
            && ! $traits[$field['to']]['per_locale']
            && ! $traits[$field['to']]['per_channel']
            && ! $this->gtin->isGtinAttribute($field['to'])
            && (string) $field['value'] !== ''));
    }

    /**
     * SKU holding each value in the catalog.
     *
     * @param  array<string, list<string>>  $wanted
     * @return array<string, array<string, string>>
     */
    protected function owners(array $wanted): array
    {
        $owners = [];

        foreach ($wanted as $attribute => $values) {
            $products = (ProductProxy::modelClass())::query()
                ->whereIn("values->common->{$attribute}", array_values(array_unique($values)))
                ->get(['id', 'sku', 'values']);

            foreach ($products as $product) {
                $owners[$attribute][(string) ($product->values['common'][$attribute] ?? '')] = $product->sku;
            }
        }

        return $owners;
    }
}
