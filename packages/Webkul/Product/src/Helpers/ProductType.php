<?php

namespace Webkul\Product\Helpers;

use Webkul\Product\Type\AbstractType;

class ProductType
{
    /**
     * Checks if a ProductType may have variants
     *
     * @param  string  $typeKey  as defined in config('product_types)
     * @return bool whether ProductType is able to have variants
     */
    public static function hasVariants(string $typeKey): bool
    {
        /** @var AbstractType $type */
        $type = resolve(config('product_types.'.$typeKey.'.class'));

        return $type->hasVariants();
    }

    /**
     * Get all ProductTypes that are allowed to have variants
     *
     * @return array of product_types->keys
     */
    public static function getAllTypesHavingVariants(): array
    {
        $havingVariants = [];

        foreach (config('product_types') as $type) {
            if (self::hasVariants($type['key'])) {
                $havingVariants[] = $type['key'];
            }
        }

        return $havingVariants;
    }

    /**
     * Get the product types an admin can pick when creating a product; internal types are created by other flows.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function getCreatableTypes(): array
    {
        return collect(config('product_types'))
            ->reject(fn (array $type): bool => $type['internal'] ?? false)
            ->all();
    }

    /**
     * Checks if a given product type key exists in the configuration.
     *
     * @return bool Returns true if the product type key exists in the configuration,
     *              false otherwise.
     */
    public static function isProductType(string $productType): bool
    {
        return array_key_exists($productType, config('product_types'));
    }

    /**
     * Get the translated name of a product type's identifier, falling back to SKU
     * for a type that does not declare an `identifier_label` in config('product_types').
     */
    public static function identifierLabel(?string $typeKey): string
    {
        $labelKey = config('product_types')[$typeKey ?? '']['identifier_label'] ?? null;

        return trans(is_string($labelKey) ? $labelKey : 'product::app.identifier.sku');
    }
}
