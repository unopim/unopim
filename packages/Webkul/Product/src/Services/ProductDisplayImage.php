<?php

namespace Webkul\Product\Services;

use Illuminate\Support\Collection;
use Webkul\Attribute\Models\Attribute;
use Webkul\Core\RequestMemo;
use Webkul\Product\Contracts\DisplayImageSource;
use Webkul\Product\Contracts\PreloadsDisplayImages;
use Webkul\Product\Contracts\VariantValueResolver;
use Webkul\Product\Models\Product;

/**
 * Picks the image that stands for a product: attribute types are tried in the order of
 * config('product_display_image'), and attributes of one type in the order of the family form,
 * so packages add their own media types (such as DAM assets) without touching this class.
 */
class ProductDisplayImage
{
    /**
     * Deepest variant level below a product model; also stops a corrupt parent_id cycle.
     */
    protected const MAX_VARIANT_DEPTH = 3;

    /**
     * Number of variants read per query while looking for an image.
     */
    protected const VARIANT_CHUNK_SIZE = 100;

    /**
     * Most variants read for one fallback image, so a large model without images stays cheap.
     */
    protected const VARIANT_SCAN_LIMIT = 1000;

    public function __construct(protected VariantValueResolver $variantValueResolver) {}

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

        $memo = app(RequestMemo::class);

        $memoKey = 'product_display_image.attributes.'.$product->attribute_family_id.'.'.$preferredId.'.'.implode(',', $types);

        if ($memo->has($memoKey)) {
            return $memo->get($memoKey);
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

        $memo->set($memoKey, $attributes);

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
     * Return the URL of the first image in the product's own values, or else on its variants.
     *
     * Unlike candidates() this reads no inherited parent values, so each node of a variant
     * tree shows its own image.
     *
     * @param  Collection<int, Attribute>|null  $attributes
     */
    public function url(Product $product, string $channel, string $locale, ?Collection $attributes = null): ?string
    {
        $attributes ??= $this->attributes($product);

        $own = collect($this->resolveValues($product->values ?? [], $channel, $locale, $attributes))->pluck('url')->filter()->first();

        return $own ?: $this->variantUrl($product, $channel, $locale, $attributes);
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

        return $this->firstVariant(
            $product,
            fn (Product $variant): ?string => collect($this->resolveValues($variant->values ?? [], $channel, $locale, $attributes, $resolvers))->pluck('url')->filter()->first() ?: null,
            function (Collection $variants) use ($channel, $locale, $attributes, $resolvers): void {
                $this->preload($variants, $channel, $locale, $attributes, $resolvers);
            },
        );
    }

    /**
     * Return the first non-null result of $find over the product's variants.
     *
     * Variants are read one level at a time in chunks of ids, parent ids and values only. The walk
     * stops at the first result, after MAX_VARIANT_DEPTH levels (which also ends a corrupt parent_id
     * cycle) or after VARIANT_SCAN_LIMIT variants. $beforeChunk sees each chunk before $find does.
     *
     * @template TResult
     *
     * @param  callable(Product): (TResult|null)  $find
     * @param  (callable(Collection<int, Product>): void)|null  $beforeChunk
     * @return TResult|null
     */
    public function firstVariant(Product $product, callable $find, ?callable $beforeChunk = null): mixed
    {
        if (! $product->id) {
            return null;
        }

        $visited = [(int) $product->id => true];

        $parentIds = [(int) $product->id];

        $found = null;

        for ($depth = 1; $depth <= self::MAX_VARIANT_DEPTH && $parentIds !== [] && $found === null && count($visited) <= self::VARIANT_SCAN_LIMIT; $depth++) {
            $childIds = [];

            $product->newQuery()
                ->select(['id', 'parent_id', 'values'])
                ->whereIn('parent_id', $parentIds)
                ->chunkById(self::VARIANT_CHUNK_SIZE, function (Collection $variants) use (&$found, &$visited, &$childIds, $find, $beforeChunk): bool {
                    $variants = $variants->reject(fn (Product $variant): bool => isset($visited[(int) $variant->id]));

                    if ($beforeChunk) {
                        $beforeChunk($variants);
                    }

                    foreach ($variants as $variant) {
                        $visited[(int) $variant->id] = true;

                        $found = $find($variant);

                        if ($found !== null) {
                            return false;
                        }

                        $childIds[] = (int) $variant->id;
                    }

                    return count($visited) <= self::VARIANT_SCAN_LIMIT;
                });

            $parentIds = $childIds;
        }

        return $found;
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
                ->filter(fn (mixed $value): bool => $value !== null && $value !== '' && $value !== [])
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
            ->map(fn (string $source): mixed => app($source))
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
        if (! $resolver || $value === null || $value === '' || $value === []) {
            return null;
        }

        return $resolver->url($attribute, $value);
    }
}
