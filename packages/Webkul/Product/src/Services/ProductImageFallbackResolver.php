<?php

namespace Webkul\Product\Services;

use Webkul\Product\Contracts\Product;
use Webkul\Product\Contracts\ProductImageFallbackResolver as ProductImageFallbackResolverContract;

/**
 * Default fallback resolver: core has no other image source, so it resolves nothing.
 */
class ProductImageFallbackResolver implements ProductImageFallbackResolverContract
{
    /**
     * Resolve no fallback image; core has no other source.
     */
    public function resolveFallbackUrl(Product $product, ?string $currentChannelCode = null, ?string $currentLocaleCode = null): ?string
    {
        return null;
    }
}
