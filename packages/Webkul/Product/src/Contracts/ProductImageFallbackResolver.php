<?php

namespace Webkul\Product\Contracts;

/**
 * Resolves a display image URL for a product when no `image`-type attribute has a value in its variant tree.
 *
 * An optional asset-management extension binds its own implementation over this contract. The default
 * binding in `ProductServiceProvider::registerBindings()` returns null.
 */
interface ProductImageFallbackResolver
{
    /**
     * Resolve a ready-to-use display image URL for the product, or null.
     *
     * Called once per product, including per row in the product picker,
     * association links and variant lists, so implementations should bind
     * with scoped() to cache per request, or batch their lookups.
     */
    public function resolveFallbackUrl(Product $product, ?string $currentChannelCode = null, ?string $currentLocaleCode = null): ?string;
}
