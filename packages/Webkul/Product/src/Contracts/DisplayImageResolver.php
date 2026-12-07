<?php

namespace Webkul\Product\Contracts;

use Illuminate\Support\Collection;
use Webkul\Attribute\Models\Attribute;
use Webkul\Product\Models\Product;

interface DisplayImageResolver
{
    /**
     * Return the attribute types that can hold a display image, most preferred first.
     *
     * @return array<int, string>
     */
    public function types(): array;

    /**
     * Return the display image attributes of the product's family, most preferred first.
     *
     * @return Collection<int, Attribute>
     */
    public function attributes(Product $product): Collection;

    /**
     * Return each display image attribute code with the URL its value resolves to in the scope.
     *
     * @param  Collection<int, Attribute>|null  $attributes
     * @return array<int, array{code: string, url: ?string}>
     */
    public function candidates(Product $product, string $channel, string $locale, ?Collection $attributes = null): array;

    /**
     * Return the URL of the first image in the product's own values, or else on its variants.
     *
     * @param  Collection<int, Attribute>|null  $attributes
     */
    public function url(Product $product, string $channel, string $locale, ?Collection $attributes = null): ?string;

    /**
     * Return the first image URL found on the product's variants.
     *
     * @param  Collection<int, Attribute>|null  $attributes
     */
    public function variantUrl(Product $product, string $channel, string $locale, ?Collection $attributes = null): ?string;
}
