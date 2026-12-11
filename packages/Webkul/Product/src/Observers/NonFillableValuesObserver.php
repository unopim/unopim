<?php

namespace Webkul\Product\Observers;

use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Attribute\Support\AttributeTypeRegistry;
use Webkul\Product\Contracts\Product;

/**
 * Keeps values of non-fillable attribute types out of the stored product.
 *
 * A type a package marks `'fillable' => false` (see {@see AttributeTypeRegistry})
 * has its value derived at read time. Every write path ends in saving the
 * model — the admin form, the REST create, update and patch endpoints, bulk
 * edit and the AI value tools — so the values are dropped here once rather
 * than at each of them. Without a non-fillable type in the config nothing
 * is queried.
 */
class NonFillableValuesObserver
{
    /**
     * The scope buckets of a product's `values` and their nesting depth below the bucket.
     */
    protected const SCOPED_BUCKETS = [
        'common'                  => 0,
        'locale_specific'         => 1,
        'channel_specific'        => 1,
        'channel_locale_specific' => 2,
    ];

    /**
     * Create the observer.
     */
    public function __construct(protected AttributeRepository $attributeRepository) {}

    /**
     * Drop values stored under a non-fillable attribute before the product is saved.
     *
     * @param  Product  $product
     */
    public function saving($product): void
    {
        if (! $product->isDirty('values') || ! is_array($product->values)) {
            return;
        }

        $codes = $this->nonFillableCodes();

        if ($codes === []) {
            return;
        }

        $values = $product->values;

        foreach (self::SCOPED_BUCKETS as $bucket => $depth) {
            if (isset($values[$bucket]) && is_array($values[$bucket])) {
                $values[$bucket] = $this->strip($values[$bucket], $codes, $depth);
            }
        }

        if ($values !== $product->values) {
            $product->values = $values;
        }
    }

    /**
     * Remove the given codes from a scope bucket at the given nesting depth.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, true>  $codes
     * @return array<string, mixed>
     */
    protected function strip(array $values, array $codes, int $depth): array
    {
        if ($depth === 0) {
            return array_diff_key($values, $codes);
        }

        foreach ($values as $scope => $scoped) {
            if (is_array($scoped)) {
                $values[$scope] = $this->strip($scoped, $codes, $depth - 1);
            }
        }

        return $values;
    }

    /**
     * Get the codes of attributes whose type is not fillable.
     *
     * @return array<string, true>
     */
    protected function nonFillableCodes(): array
    {
        $types = AttributeTypeRegistry::nonFillableTypes();

        if ($types === []) {
            return [];
        }

        return array_fill_keys(
            $this->attributeRepository->findWhereIn('type', $types, ['code'])->pluck('code')->all(),
            true
        );
    }
}
