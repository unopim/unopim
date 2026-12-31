<?php

namespace Webkul\Product\Services;

use Illuminate\Support\Collection;
use Webkul\Attribute\Models\Attribute;
use Webkul\Core\RequestMemo;
use Webkul\Product\Contracts\DisplayImageResolver;
use Webkul\Product\Contracts\DisplayImageSource;
use Webkul\Product\Contracts\PreloadsDisplayImages;
use Webkul\Product\Contracts\VariantValueResolver;
use Webkul\Product\Contracts\VariantWalker;
use Webkul\Product\Models\Product;

/**
 * Picks the image that stands for a product: attribute types are tried in the order of
 * config('product_display_image'), and attributes of one type in the order of the family form,
 * so packages add their own media types (such as DAM assets) without touching this class.
 * Bound to DisplayImageResolver, so a package can also replace the whole strategy.
 */
class ProductDisplayImage implements DisplayImageResolver
{
    public function __construct(
        protected VariantValueResolver $variantValueResolver,
        protected VariantWalker $variantWalker,
        protected RequestMemo $memo,
    ) {}

    /**
     * Return the display image attributes of the product's family, most preferred first.
     *
     * Memoised per family for the request, so lists that resolve an image per product query them once.
     *
     * @return Collection<int, Attribute>
     */
    public function attributes(Product $product): Collection
    {
        $sources = $this->sources();

        if (! $product->attribute_family || $sources === []) {
            return collect();
        }

        $types = array_keys($sources);

        $preferredId = (int) $product->attribute_family->image_attribute_id;

        $memoKey = 'product_display_image.attributes.'.$product->attribute_family_id.'.'.$preferredId.'.'.implode(',', $types);

        if ($this->memo->has($memoKey)) {
            return $this->memo->get($memoKey);
        }

        $attributes = $product->attribute_family->customAttributes()
            ->whereIn('attributes.type', $types)
            ->orderBy('attribute_family_group_mappings.position')
            ->orderBy('attribute_group_mappings.position')
            ->orderBy('attributes.id')
            ->get()
            ->unique('id')
            ->sortBy(fn (Attribute $attribute): int => (int) $attribute->id === $preferredId ? -1 : (int) array_search($attribute->type, $types, true))
            ->values();

        $this->memo->set($memoKey, $attributes);

        return $attributes;
    }

    /**
     * Return each display image attribute code with the URL its value resolves to in the scope.
     *
     * @param  Collection<int, Attribute>|null  $attributes
     * @return array<int, array{code: string, url: ?string}>
     */
    public function candidates(Product $product, string $channel, string $locale, ?Collection $attributes = null): array
    {
        $values = $product->parent_id ? $this->variantValueResolver->resolve($product) : ($product->values ?? []);

        return $this->resolveValues($values, $channel, $locale, $attributes ?? $this->attributes($product));
    }

    /**
     * Return the URL of the first image in the product's own values, then its variants',
     * and only as a last resort the value inherited from a configurable ancestor — so a
     * variant group with its own representative variant photos never gets outranked by a
     * generic ancestor image. Never writes the inherited value back onto the product.
     *
     * @param  Collection<int, Attribute>|null  $attributes
     */
    public function url(Product $product, string $channel, string $locale, ?Collection $attributes = null): ?string
    {
        $attributes ??= $this->attributes($product);

        $own = collect($this->resolveValues($product->values ?? [], $channel, $locale, $attributes))->pluck('url')->filter()->first();

        if ($own) {
            return $own;
        }

        if ($variantUrl = $this->variantUrl($product, $channel, $locale, $attributes)) {
            return $variantUrl;
        }

        if (! $product->parent_id) {
            return null;
        }

        return collect($this->resolveValues($this->variantValueResolver->resolve($product), $channel, $locale, $attributes))->pluck('url')->filter()->first();
    }

    /**
     * Return the first image URL found on the product's variants, for a product without its own.
     *
     * Variants are read one level at a time in chunks of ids and values only, and the scan
     * stops at the first image or after VARIANT_SCAN_LIMIT variants.
     *
     * @param  Collection<int, Attribute>|null  $attributes
     */
    public function variantUrl(Product $product, string $channel, string $locale, ?Collection $attributes = null): ?string
    {
        if (! $product->id) {
            return null;
        }

        $attributes ??= $this->attributes($product);

        if ($attributes->isEmpty()) {
            return null;
        }

        $resolvers = $this->resolvers();

        return $this->variantWalker->first(
            $product,
            fn (Product $variant): ?string => collect($this->resolveValues($variant->values ?? [], $channel, $locale, $attributes, $resolvers))->pluck('url')->filter()->first() ?: null,
            function (Collection $variants) use ($channel, $locale, $attributes, $resolvers): void {
                $this->preload($variants, $channel, $locale, $attributes, $resolvers);
            },
        );
    }

    /**
     * Let sources that support it load the values of a chunk of variants at once.
     *
     * @param  Collection<int, Product>  $variants
     * @param  Collection<int, Attribute>  $attributes
     * @param  array<string, DisplayImageSource>  $resolvers
     */
    protected function preload(Collection $variants, string $channel, string $locale, Collection $attributes, array $resolvers): void
    {
        foreach ($attributes as $attribute) {
            $resolver = $resolvers[$attribute->type] ?? null;

            if (! $resolver instanceof PreloadsDisplayImages) {
                continue;
            }

            $values = $variants
                ->map(fn (Product $variant): mixed => $attribute->getValueFromProductValues($variant->values ?? [], $channel, $locale))
                ->filter(fn (mixed $value): bool => ! in_array($value, [null, '', []], true))
                ->values()
                ->all();

            if ($values !== []) {
                $resolver->preload($attribute, $values);
            }
        }
    }

    /**
     * Return the attribute types that can provide a display image, most preferred first.
     *
     * @return list<string>
     */
    public function types(): array
    {
        return array_keys($this->sources());
    }

    /**
     * Return the configured sources keyed by attribute type, most preferred first.
     *
     * @return array<string, class-string<DisplayImageSource>>
     */
    public function sources(): array
    {
        return collect(config('product_display_image', []))
            ->filter(fn (mixed $entry): bool => is_array($entry) && ! empty($entry['source']))
            ->sortBy(fn (array $entry): int => (int) ($entry['sort'] ?? 0))
            ->map(fn (array $entry): string => $entry['source'])
            ->all();
    }

    /**
     * Return one resolver per configured attribute type.
     *
     * @return array<string, DisplayImageSource>
     */
    protected function resolvers(): array
    {
        return collect($this->sources())
            ->map(fn (string $source): mixed => resolve($source))
            ->filter(fn (mixed $resolver): bool => $resolver instanceof DisplayImageSource)
            ->all();
    }

    /**
     * Resolve the display image attributes of a values array to URLs.
     *
     * @param  Collection<int, Attribute>  $attributes
     * @param  array<string, DisplayImageSource>|null  $resolvers
     * @return array<int, array{code: string, url: ?string}>
     */
    protected function resolveValues(array $values, string $channel, string $locale, Collection $attributes, ?array $resolvers = null): array
    {
        $resolvers ??= $this->resolvers();

        return $attributes->map(fn (Attribute $attribute): array => [
            'code' => $attribute->code,
            'url'  => $this->resolveUrl($resolvers[$attribute->type] ?? null, $attribute, $attribute->getValueFromProductValues($values, $channel, $locale)),
        ])->values()->all();
    }

    /**
     * Resolve one attribute value to a URL through its source.
     */
    protected function resolveUrl(?DisplayImageSource $resolver, Attribute $attribute, mixed $value): ?string
    {
        if (! $resolver instanceof DisplayImageSource || $value === null || $value === '' || $value === []) {
            return null;
        }

        return $resolver->url($attribute, $value);
    }
}
