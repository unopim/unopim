<?php

namespace Webkul\SmartImport\Checks;

use Illuminate\Support\Collection;
use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Contracts\RowCheck;

/**
 * The row must fit the product it creates or updates, and the user must be allowed to do so.
 */
class ProductCheck implements RowCheck
{
    public function __construct(protected Catalog $catalog) {}

    /**
     * Report problems of a chunk of rows on the context.
     */
    public function check(CheckContext $context, Collection $rows): void
    {
        $canCreate = bouncer()->hasPermission('catalog.products.create');
        $canEdit = bouncer()->hasPermission('catalog.products.edit');

        foreach ($rows as $row) {
            $product = $context->product($row->sku);
            $family = $row->value('attribute_family') ?? $context->recipe->defaults['family'] ?? '';

            if ($this->catalog->family($context->family($row)) === null) {
                $context->hold($row, 'family_unknown', 'attribute_family', $family);
            }

            if ($product && $row->value('attribute_family') !== null && $product->attribute_family?->code !== $family) {
                $context->hold($row, 'family_differs', 'attribute_family', (string) $product->attribute_family?->code);
            }

            if ($product && $product->type !== $row->type) {
                $context->hold($row, 'type_differs', 'type', $product->type);
            }

            if ($product && $row->parent_sku !== null && $product->parent?->sku !== $row->parent_sku) {
                $context->hold($row, 'parent_differs', 'parent', (string) $product->parent?->sku);
            }

            if ($product ? ! $canEdit : ! $canCreate) {
                $context->hold($row, $product ? 'may_not_edit' : 'may_not_create');
            } elseif (! $product && ! $canEdit && $context->product($row->parent_sku)) {
                $context->hold($row, 'may_not_edit', 'parent');
            }
        }
    }
}
