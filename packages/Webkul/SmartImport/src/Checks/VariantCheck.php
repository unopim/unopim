<?php

namespace Webkul\SmartImport\Checks;

use Illuminate\Support\Collection;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Product\Enums\ProductType;
use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Contracts\RowCheck;
use Webkul\SmartImport\Models\SmartImportRow;
use Webkul\SmartImport\Publishing\LineBuilder;

/**
 * A product with variants needs usable axes, and its variants must differ on them.
 */
class VariantCheck implements RowCheck
{
    public function __construct(
        protected Catalog $catalog,
        protected LineBuilder $lines,
    ) {}

    public function check(CheckContext $context, Collection $rows): void
    {
        foreach ($rows as $row) {
            if ($row->type === ProductType::Configurable->value) {
                $this->checkParent($context, $row);
            } elseif ($row->parent_sku !== null) {
                $this->checkVariant($context, $row);
            } elseif ($this->lacksGroup($context, $row)) {
                $context->warn($row, 'group_missing', 'group');
            }
        }
    }

    /**
     * Whether a new product states what tells variants apart, but not which product they belong to.
     */
    protected function lacksGroup(CheckContext $context, SmartImportRow $row): bool
    {
        return $row->group_key === null
            && ! $context->product($row->sku)
            && in_array('group', array_column($context->recipe->targets, 'to'), true)
            && array_any($context->recipe->variants['axes'] ?? [], fn (string $axis): bool => (string) $row->value($axis) !== '');
    }

    protected function checkParent(CheckContext $context, SmartImportRow $row): void
    {
        $most = (int) config('smart_import.limits.variants');

        $variants = SmartImportRow::query()
            ->where('run_id', $context->run->id)
            ->where('parent_sku', $row->sku)
            ->limit($most + 1)
            ->get(['id', 'run_id', 'sku', 'fields'])
            ->unique('sku');

        if ($variants->count() > $most) {
            $context->hold($row, 'too_many_variants', null, (string) $most);

            return;
        }

        $axes = $this->lines->axes($context, $row);

        if ($axes === []) {
            $context->hold($row, 'axis_missing');

            return;
        }

        $attributes = $this->catalog->attributes($context->family($row));

        foreach ($axes as $axis) {
            $attribute = $attributes[$axis] ?? null;

            if (! $attribute || $attribute->value_per_locale || $attribute->value_per_channel || ! in_array($attribute->type, AttributeFamily::ALLOWED_VARIANT_OPTION_TYPES, true)) {
                $context->hold($row, 'axis_unusable', $axis);
            }
        }

        if ($variants->isEmpty() && ! $context->product($row->sku)) {
            $context->hold($row, 'no_variants');
        }

        $combinations = $variants->map(fn (SmartImportRow $variant): string => implode('|', array_map(fn (string $axis): string => (string) $variant->value($axis), $axes)));

        if ($combinations->duplicates()->isNotEmpty()) {
            $context->hold($row, 'variants_alike', implode(', ', $axes));
        }
    }

    protected function checkVariant(CheckContext $context, SmartImportRow $row): void
    {
        $parent = $context->parents[$row->parent_sku] ?? null;
        $product = $context->product($row->parent_sku);

        if (! $parent && $product?->type !== ProductType::Configurable->value) {
            $context->hold($row, 'parent_missing', 'parent', $row->parent_sku);

            return;
        }

        $existing = $context->product($row->sku);

        foreach ($parent ? $this->lines->axes($context, $parent) : $product->super_attributes->pluck('code') as $axis) {
            if ((string) $row->value($axis) === '' && empty($existing?->values['common'][$axis])) {
                $context->hold($row, 'axis_empty', $axis);
            }
        }

        foreach ($this->lines->misplaced($context, $row) as $code) {
            $context->hold($row, 'wrong_level', $code);
        }
    }
}
