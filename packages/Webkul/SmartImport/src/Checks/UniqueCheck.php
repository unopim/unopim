<?php

namespace Webkul\SmartImport\Checks;

use Illuminate\Support\Collection;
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

    /**
     * Report problems of a chunk of rows on the context.
     */
    public function check(CheckContext $context, Collection $rows): void
    {
        foreach ($rows as $row) {
            foreach ($this->uniqueFields($context, $row) as $field) {
                $owner = $this->catalog->owner($field['to'], (string) $field['value']);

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
}
