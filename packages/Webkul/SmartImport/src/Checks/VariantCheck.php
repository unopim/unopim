<?php

namespace Webkul\SmartImport\Checks;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Models\Product;
use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Contracts\RowCheck;
use Webkul\SmartImport\Models\SmartImportRow;
use Webkul\SmartImport\Models\SmartImportRowProxy;
use Webkul\SmartImport\Publishing\LineBuilder;

/**
 * A product with variants needs usable axes, and its variants must differ on them.
 */
class VariantCheck implements RowCheck
{
    /**
     * Variant rows loaded with one query.
     */
    protected const int LOADED_VARIANTS = 5000;

    /**
     * Use catalog attribute metadata and the axes that publication would apply.
     */
    public function __construct(
        protected Catalog $catalog,
        protected LineBuilder $lines,
    ) {}

    /**
     * Check parent references and whether the configured axes distinguish the variants.
     */
    public function check(CheckContext $context, Collection $rows): void
    {
        $variants = $this->variantsOf($context, $rows->where('type', ProductType::Configurable->value)->pluck('sku')->whereNotNull()->uniqueStrict()->values());

        foreach ($rows as $row) {
            if ($row->type === ProductType::Configurable->value) {
                $this->checkParent($context, $row, array_key_exists(mb_strtolower((string) $row->sku), $variants) ? $variants[mb_strtolower((string) $row->sku)] : collect());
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

    /**
     * Variants of each parent by its lowercased SKU, a few parents at a time; null for a parent with more variants than a product may have.
     *
     * @param  Collection<int, string>  $skus
     * @return array<string, Collection<int, SmartImportRow>|null>
     */
    protected function variantsOf(CheckContext $context, Collection $skus): array
    {
        if ($skus->isEmpty()) {
            return [];
        }

        $most = (int) config('smart_import.limits.variants');
        $rows = fn (): Builder => SmartImportRowProxy::query()->where('run_id', $context->run->id);

        $sizes = $rows()
            ->whereIn('parent_sku', $skus)
            ->groupBy('parent_sku')
            ->select('parent_sku')
            ->selectRaw('count(*) as total, count(distinct sku) as skus')
            ->get()
            ->groupBy(fn (SmartImportRow $size): string => mb_strtolower((string) $size->parent_sku))
            ->map(fn (Collection $sizes): array => ['total' => (int) $sizes->sum('total'), 'skus' => (int) $sizes->sum('skus')]);

        $variants = [];
        $piece = [];
        $loaded = 0;

        foreach ($skus as $sku) {
            $size = $sizes[mb_strtolower($sku)] ?? ['total' => 0, 'skus' => 0];

            if ($size['total'] <= $most) {
                $piece[] = $sku;
                $loaded += $size['total'];
            } elseif ($size['skus'] > $most) {
                $variants[mb_strtolower($sku)] = null;
            } else {
                $variants[mb_strtolower($sku)] = $rows()->with('product:sku,values')->where('parent_sku', $sku)->limit($most + 1)->get(['id', 'run_id', 'sku', 'fields'])->uniqueStrict('sku');
            }

            if ($loaded >= self::LOADED_VARIANTS) {
                $variants = array_replace($variants, $this->load($rows(), $piece));
                $piece = [];
                $loaded = 0;
            }
        }

        return array_replace($variants, $this->load($rows(), $piece));
    }

    /**
     * @param  Builder<SmartImportRow>  $query
     * @param  list<string>  $skus
     * @return array<string, Collection<int, SmartImportRow>>
     */
    protected function load(Builder $query, array $skus): array
    {
        if ($skus === []) {
            return [];
        }

        $grouped = $query->with('product:sku,values')->whereIn('parent_sku', $skus)
            ->get(['id', 'run_id', 'sku', 'parent_sku', 'fields'])
            ->groupBy(fn (SmartImportRow $variant): string => mb_strtolower((string) $variant->parent_sku));

        $loaded = [];

        foreach ($skus as $sku) {
            $key = mb_strtolower($sku);

            $loaded[$key] = ($grouped[$key] ?? collect())->uniqueStrict('sku')->values();
        }

        return $loaded;
    }

    /**
     * @param  Collection<int, SmartImportRow>|null  $variants  Null when the parent has too many
     */
    protected function checkParent(CheckContext $context, SmartImportRow $row, ?Collection $variants): void
    {
        $most = (int) config('smart_import.limits.variants');

        if ($variants === null) {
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

        $seen = [];

        foreach ($variants as $variant) {
            $combination = json_encode(array_map(fn (string $axis): string => $this->axisValue($variant, $axis, $variant->product), $axes), JSON_THROW_ON_ERROR);

            if (isset($seen[$combination])) {
                $context->hold($row, 'variants_alike', implode(', ', $axes));

                return;
            }

            $seen[$combination] = true;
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
            if ($this->axisValue($row, $axis, $existing) === '') {
                $context->hold($row, 'axis_empty', $axis);
            }
        }

        foreach ($this->lines->misplaced($context, $row) as $code) {
            $context->hold($row, 'wrong_level', $code);
        }
    }

    /**
     * An omitted axis on a partial update retains the catalog value.
     */
    protected function axisValue(SmartImportRow $row, string $axis, ?Product $product): string
    {
        $incoming = (string) $row->value($axis);

        return $incoming === '' ? (string) ($product?->values['common'][$axis] ?? '') : $incoming;
    }
}
