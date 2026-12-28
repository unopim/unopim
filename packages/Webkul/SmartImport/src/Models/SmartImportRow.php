<?php

namespace Webkul\SmartImport\Models;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Webkul\Product\Models\Product;
use Webkul\Product\Models\ProductProxy;
use Webkul\SmartImport\Contracts\SmartImportRow as SmartImportRowContract;
use Webkul\SmartImport\Enums\RowStatus;

/**
 * @property list<array{to: string, locale: string|null, channel: string|null, currency: string|null, value: string}> $fields
 * @property list<array{code: string, column: string|null, level?: string, value?: string}> $problems
 */
#[Unguarded]
#[Table(name: 'smart_import_rows')]
class SmartImportRow extends Model implements SmartImportRowContract
{
    public $timestamps = false;

    /**
     * The catalog product already using this staged SKU.
     *
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(ProductProxy::modelClass(), 'sku', 'sku');
    }

    /**
     * The form of a SKU rows are compared by, since SKUs differing only in letter case name one product.
     */
    public static function skuKey(?string $sku): ?string
    {
        return $sku === null ? null : mb_substr(mb_strtolower($sku), 0, 255);
    }

    /**
     * Bulk inserts set the key themselves; rows saved one at a time get it here.
     */
    protected static function booted(): void
    {
        static::saving(function (self $row): void {
            if ($row->isDirty('sku') || ! $row->exists) {
                $row->sku_key = self::skuKey($row->sku);
            }
        });
    }

    /**
     * Value of an unscoped field.
     */
    public function value(string $to): ?string
    {
        return array_find($this->fields, fn (array $field): bool => $field['to'] === $to)['value'] ?? null;
    }

    protected function casts(): array
    {
        return [
            'status'    => RowStatus::class,
            'fields'    => 'array',
            'problems'  => 'array',
            'generated' => 'boolean',
            'is_update' => 'boolean',
        ];
    }
}
