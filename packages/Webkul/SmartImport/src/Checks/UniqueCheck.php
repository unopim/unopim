<?php

namespace Webkul\SmartImport\Checks;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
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
    /**
     * Use catalog ownership for unique attributes and delegate barcode recognition to the GTIN rules.
     */
    public function __construct(
        protected Catalog $catalog,
        protected Gtin $gtin,
    ) {}

    /**
     * Check unique attribute values against the products that already own them.
     */
    public function check(CheckContext $context, Collection $rows): void
    {
        $fields = $rows->map(fn (SmartImportRow $row): array => $this->uniqueFields($context, $row));
        $values = [];
        $hashes = [];

        foreach ($fields as $rowFields) {
            foreach ($rowFields as $field) {
                $values[$field['path']][] = $field['value'];
                $hashes[$field['hash']] = true;
            }
        }

        $owners = $this->catalog->ownersAtPaths($values);
        $staged = [];

        foreach (array_chunk(array_keys($hashes), 1000) as $chunk) {
            $matches = DB::table('smart_import_unique_values')->where('run_id', $context->run->id)
                ->whereIn('value_hash', $chunk)->groupBy('value_hash')
                ->selectRaw('value_hash, min(sku) as first_sku, max(sku) as last_sku')->get();

            foreach ($matches as $match) {
                $staged[$match->value_hash] = [$match->first_sku, $match->last_sku];
            }
        }

        foreach ($rows as $index => $row) {
            foreach ($fields[$index] as $field) {
                $candidates = [$owners[$field['path']][$field['value']] ?? null, ...($staged[$field['hash']] ?? [])];
                foreach ($candidates as $owner) {
                    if ($owner !== null && SmartImportRow::skuKey($owner) !== SmartImportRow::skuKey($row->sku)) {
                        $context->hold($row, 'value_in_catalog', $field['to'], $owner);
                        break;
                    }
                }
            }
        }
    }

    /**
     * Record distinct owners before checking any chunk, including chunks resumed by another worker.
     *
     * @param  Collection<int, SmartImportRow>  $rows
     */
    public function index(CheckContext $context, Collection $rows): void
    {
        $entries = [];
        foreach ($rows as $row) {
            if ($row->sku === null) {
                continue;
            }
            foreach ($this->uniqueFields($context, $row) as $field) {
                $entries[] = ['run_id' => $context->run->id, 'value_hash' => $field['hash'], 'sku' => $row->sku];
            }
        }

        foreach (array_chunk($entries, 500) as $chunk) {
            DB::table('smart_import_unique_values')->insertOrIgnore($chunk);
        }
    }

    /**
     * Unique values qualified by the channel and locale used by the product attribute.
     *
     * @return list<array{to: string, path: string, value: string, hash: string}>
     */
    protected function uniqueFields(CheckContext $context, SmartImportRow $row): array
    {
        $traits = $this->catalog->traits($context->family($row));
        $fields = [];
        foreach ($row->fields as $field) {
            $code = $field['to'];
            $value = (string) $field['value'];

            if ($code === 'sku' || ! ($traits[$code]['unique'] ?? false) || $value === '' || $this->gtin->isGtinAttribute($code)) {
                continue;
            }

            $channel = $field['channel'] ?? null;
            $locale = $field['locale'] ?? null;
            if (! $this->catalog->hasScope($channel, $locale)) {
                $context->hold($row, 'value_invalid', $code, implode(' / ', array_filter([$channel, $locale])));

                continue;
            }

            $path = $traits[$code]['attribute']->getJsonPath($channel, $locale);
            $fields[] = ['to' => $code, 'path' => $path, 'value' => $value, 'hash' => hash('sha256', $path."\0".$value)];
        }

        return $fields;
    }
}
