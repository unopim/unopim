<?php

namespace Webkul\Product\Services;

use Illuminate\Support\Collection;
use Webkul\Attribute\Models\Attribute;
use Webkul\Product\Contracts\DisplayImageSource;
use Webkul\Product\Contracts\VariantValueResolver;
use Webkul\Product\Models\Product;

/**
 * Picks the image that stands for a product: attribute types are tried in the order of
 * config('product_display_image'), and attributes of one type in the order of the family form,
 * so packages add their own media types (such as DAM assets) without touching this class.
 */
class ProductDisplayImage
{
    public function __construct(protected VariantValueResolver $variantValueResolver) {}

    /**
     * Return the display image attributes of the product's family, most preferred first.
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

        return $product->attribute_family->customAttributes()
            ->whereIn('attributes.type', $types)
            ->orderBy('attribute_family_group_mappings.position')
            ->orderBy('attribute_group_mappings.position')
            ->orderBy('attributes.id')
            ->get()
            ->unique('id')
            ->sortBy(fn (Attribute $attribute): int => (int) $attribute->id === $preferredId ? -1 : (int) array_search($attribute->type, $types, true))
            ->values();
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
     * Deepest variant level below a product model; also stops a corrupt parent_id cycle.
     */
    protected const MAX_VARIANT_DEPTH = 3;

    /**
     * Return the first image URL found on the product's variants, for a product without its own.
     *
     * @param  Collection<int, Attribute>|null  $attributes
     */
    public function variantUrl(Product $product, string $channel, string $locale, ?Collection $attributes = null): ?string
    {
        if (! $product->id) {
            return null;
        }

        $visited = [(int) $product->id => true];

        return $this->findVariantUrl($product, $channel, $locale, $attributes ?? $this->attributes($product), $visited, 1);
    }

    /**
     * Number of variants read per query while looking for an image.
     */
    protected const VARIANT_CHUNK_SIZE = 100;

    /**
     * Scan the variants one level at a time, reading only ids and values in chunks and stopping at the first image.
     *
     * @param  Collection<int, Attribute>  $attributes
     * @param  array<int, true>  $visited
     */
    protected function findVariantUrl(Product $product, string $channel, string $locale, Collection $attributes, array &$visited, int $depth): ?string
    {
        $parentIds = [(int) $product->id];

        for (; $depth <= self::MAX_VARIANT_DEPTH && $parentIds !== []; $depth++) {
            $childIds = [];

            $variants = $product->newQuery()
                ->select(['id', 'parent_id', 'values'])
                ->whereIn('parent_id', $parentIds)
                ->lazyById(self::VARIANT_CHUNK_SIZE);

            foreach ($variants as $variant) {
                if (isset($visited[(int) $variant->id])) {
                    continue;
                }

                $visited[(int) $variant->id] = true;

                $url = collect($this->resolveValues($variant->values ?? [], $channel, $locale, $attributes))->pluck('url')->filter()->first();

                if ($url) {
                    return $url;
                }

                $childIds[] = (int) $variant->id;
            }

            $parentIds = $childIds;
        }

        return null;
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
     * Resolve the display image attributes of a values array to URLs.
     *
     * @param  Collection<int, Attribute>  $attributes
     * @return array<int, array{code: string, url: ?string}>
     */
    protected function resolveValues(array $values, string $channel, string $locale, Collection $attributes): array
    {
        $sources = $this->sources();

        return $attributes->map(fn (Attribute $attribute): array => [
            'code' => $attribute->code,
            'url'  => $this->resolveUrl($sources[$attribute->type] ?? null, $attribute, $attribute->getValueFromProductValues($values, $channel, $locale)),
        ])->values()->all();
    }

    /**
     * Resolve one attribute value to a URL through its source.
     */
    protected function resolveUrl(?string $source, Attribute $attribute, mixed $value): ?string
    {
        if (! $source || $value === null || $value === '' || $value === []) {
            return null;
        }

        $resolver = app($source);

        return $resolver instanceof DisplayImageSource ? $resolver->url($attribute, $value) : null;
    }
}
