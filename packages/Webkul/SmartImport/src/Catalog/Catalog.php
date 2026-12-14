<?php

namespace Webkul\SmartImport\Catalog;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Webkul\Attribute\Contracts\Attribute;
use Webkul\Attribute\Contracts\AttributeFamily;
use Webkul\Attribute\Models\AttributeProxy;
use Webkul\Attribute\Repositories\AttributeFamilyRepository;
use Webkul\Core\Contracts\Channel;
use Webkul\Core\Repositories\ChannelRepository;
use Webkul\Measurement\Repositories\AttributeMeasurementRepository;
use Webkul\Product\Models\Product;
use Webkul\Product\Models\ProductProxy;
use Webkul\Product\Models\VariantStructure;
use Webkul\Product\Models\VariantStructureProxy;
use Webkul\SmartImport\Media\MediaStores;

/**
 * Catalog lookups for one run, each loaded once.
 */
class Catalog
{
    /**
     * @var array<string, array{locales: list<string>, currencies: list<string>}>|null
     */
    protected ?array $channels = null;

    /**
     * @var array<string, AttributeFamily|null>
     */
    protected array $families = [];

    /**
     * @var array<string, array<string, Attribute>>
     */
    protected array $attributes = [];

    /**
     * @var array<string, array<string, array{type: string, required: bool, attribute: Attribute}>>
     */
    protected array $traits = [];

    /**
     * @var array<string, Attribute>|null
     */
    protected ?array $media = null;

    /**
     * @var array<int, array<string, string|null>>
     */
    protected array $options = [];

    /**
     * @var array{codes: array<string, string>, paths: array<string, string|null>, rooted: array<int, array<string, string|null>>}|null
     */
    protected ?array $categories = null;

    /**
     * @var array<string, int|null>
     */
    protected array $roots = [];

    /**
     * @var array<string, VariantStructure|null>
     */
    protected array $structures = [];

    /**
     * @var array<int, string|null>
     */
    protected array $units = [];

    /**
     * @var array<string, array<string, string>>
     */
    protected array $owners = [];

    public function __construct(
        protected AttributeFamilyRepository $familyRepository,
        protected ChannelRepository $channelRepository,
        protected AttributeMeasurementRepository $measurements,
        protected MediaStores $stores,
    ) {}

    /**
     * Locales and currencies by channel code.
     *
     * @return array<string, array{locales: list<string>, currencies: list<string>}>
     */
    public function channels(): array
    {
        return $this->channels ??= $this->channelRepository->with(['locales', 'currencies'])->all()
            ->mapWithKeys(fn (Channel $channel): array => [$channel->code => [
                'locales'    => $channel->locales->pluck('code')->all(),
                'currencies' => $channel->currencies->pluck('code')->all(),
            ]])
            ->all();
    }

    /**
     * Attribute family with this code, loaded once.
     */
    public function family(string $code): ?AttributeFamily
    {
        if (! array_key_exists($code, $this->families)) {
            $this->families[$code] = $this->familyRepository->findOneByField('code', $code);
        }

        return $this->families[$code];
    }

    /**
     * Attributes of a family by code.
     *
     * @return array<string, Attribute>
     */
    public function attributes(string $family): array
    {
        return $this->attributes[$family] ??= $this->family($family)?->customAttributes()->get()->keyBy('code')->all() ?? [];
    }

    /**
     * What is asked of every attribute of a family for every row; reading it from the models each time is slow.
     *
     * @return array<string, array{id: int, type: string, required: bool, unique: bool, per_locale: bool, per_channel: bool, attribute: Attribute}>
     */
    public function traits(string $family): array
    {
        return $this->traits[$family] ??= array_map(function (Attribute $attribute): array {
            $raw = $attribute->getAttributes();

            return [
                'id'          => (int) $raw['id'],
                'type'        => (string) $raw['type'],
                'required'    => (bool) $raw['is_required'],
                'unique'      => (bool) $raw['is_unique'],
                'per_locale'  => (bool) $raw['value_per_locale'],
                'per_channel' => (bool) $raw['value_per_channel'],
                'attribute'   => $attribute,
            ];
        }, $this->attributes($family));
    }

    /**
     * Attributes of any family that hold files, by code.
     *
     * @return array<string, Attribute>
     */
    public function mediaAttributes(): array
    {
        return $this->media ??= (AttributeProxy::modelClass())::query()->whereIn('type', $this->mediaTypes())->get()->keyBy('code')->all();
    }

    /**
     * Attribute types whose values are files: the configured ones and those of the installed media stores.
     *
     * @return list<string>
     */
    public function mediaTypes(): array
    {
        return array_values(array_unique([...config('smart_import.media_types', []), ...$this->stores->types()]));
    }

    /**
     * Attribute that takes images no column was mapped for.
     */
    public function mediaAttribute(string $family): ?Attribute
    {
        $attributes = array_filter($this->attributes($family), fn (Attribute $attribute): bool => in_array($attribute->type, ['image', 'gallery'], true));

        return array_find($attributes, fn (Attribute $attribute): bool => $attribute->type === 'gallery') ?? $attributes['image'] ?? array_first($attributes);
    }

    /**
     * Read attributes and options again after adding some.
     */
    public function forget(): void
    {
        $this->families = $this->attributes = $this->traits = $this->options = $this->structures = $this->owners = [];
        $this->media = $this->channels = null;
    }

    /**
     * Unit a measurement attribute uses when the file states none.
     */
    public function unit(Attribute $attribute): ?string
    {
        if (! array_key_exists($attribute->id, $this->units)) {
            $this->units[$attribute->id] = $this->measurements->getByAttributeId($attribute->id)?->unit_code;
        }

        return $this->units[$attribute->id];
    }

    /**
     * Code of the option with this code or label, or null when none or several match.
     */
    public function optionCode(Attribute $attribute, string $value): ?string
    {
        $lookup = $this->optionLookup($attribute);
        $loose = self::looseKey($value);

        return $lookup[mb_strtolower(trim($value))] ?? ($loose === null ? null : $lookup["\0".$loose] ?? null);
    }

    /**
     * A value without case, spaces or punctuation, so "A.B. Mills" meets "AB Mills"; null for values with digits, where "7.5" must never meet "75".
     */
    public static function looseKey(string $value): ?string
    {
        if (preg_match('/\p{N}/u', $value) === 1) {
            return null;
        }

        $key = (string) preg_replace('/[^\p{L}]+/u', '', mb_strtolower($value));

        return $key === '' ? null : $key;
    }

    /**
     * Names an option goes by, in any locale.
     *
     * @return list<string>
     */
    public function optionLabels(Attribute $attribute, string $code): array
    {
        return array_values(array_filter(
            array_map(strval(...), array_keys($this->optionLookup($attribute), $code, true)),
            fn (string $name): bool => ! str_starts_with($name, "\0"),
        ));
    }

    /**
     * Read the categories again on the next lookup, after some were added.
     */
    public function forgetCategories(): void
    {
        $this->categories = null;
    }

    /**
     * Code of the category with this code, path or name, or null when none or several match.
     * A path in the tree of the given channel wins over the same path in another tree; else one match in any tree counts.
     */
    public function categoryCode(string $value, ?string $channel = null): ?string
    {
        $lookup = $this->categories ??= $this->categoryLookup();
        $key = $this->pathKey($value);
        $tree = $channel === null ? [] : $lookup['rooted'][$this->categoryRoot($channel)] ?? [];

        return $lookup['codes'][$value] ?? (array_key_exists($key, $tree) ? $tree[$key] : $lookup['paths'][$key] ?? null);
    }

    /**
     * Code of the category with this path or name in the tree of the channel only, or null when none or several match.
     */
    public function channelCategoryCode(string $value, string $channel): ?string
    {
        $lookup = $this->categories ??= $this->categoryLookup();

        return $lookup['rooted'][$this->categoryRoot($channel)][$this->pathKey($value)] ?? null;
    }

    /**
     * Id of the root category of the channel's tree.
     */
    public function categoryRoot(string $channel): ?int
    {
        if (! array_key_exists($channel, $this->roots)) {
            $root = $this->channelRepository->findOneByField('code', $channel)?->root_category_id;

            $this->roots[$channel] = $root === null ? null : (int) $root;
        }

        return $this->roots[$channel];
    }

    /**
     * Existing products by lower-case SKU.
     *
     * @param  array<int, string|null>  $skus
     * @return array<string, Product>
     */
    public function products(array $skus): array
    {
        $skus = array_values(array_unique(array_filter($skus, fn (?string $sku): bool => (string) $sku !== '')));

        $products = [];

        foreach (array_chunk($skus, 1000) as $chunk) {
            $found = (ProductProxy::modelClass())::query()
                ->with(['attribute_family:id,code', 'super_attributes:id,code', 'parent:id,sku', 'parent.super_attributes:id,code'])
                ->whereIn('sku', $chunk)
                ->get();

            foreach ($found as $product) {
                $products[mb_strtolower($product->sku)] = $product;
            }
        }

        return $products;
    }

    /**
     * SKU of the product holding this value of a common attribute, or null when none does.
     * Each attribute's values are read once per run in a streamed pass, since a JSON lookup has no index and would scan the catalog for every chunk.
     */
    public function owner(string $attribute, string $value): ?string
    {
        if (! array_key_exists($attribute, $this->owners)) {
            $this->owners[$attribute] = [];
            $path = "values->common->{$attribute}";

            (ProductProxy::modelClass())::query()
                ->toBase()
                ->select(['id', 'sku', "{$path} as owned"])
                ->whereNotNull($path)
                ->chunkById(5000, function (Collection $products) use ($attribute): void {
                    foreach ($products as $product) {
                        if ((string) $product->owned !== '') {
                            $this->owners[$attribute][(string) $product->owned] = $product->sku;
                        }
                    }
                });
        }

        return $this->owners[$attribute][$value] ?? null;
    }

    /**
     * Those of the given SKUs the catalog holds, without loading the products.
     *
     * @param  list<string>  $skus
     * @return list<string>
     */
    public function skus(array $skus): array
    {
        $found = [];

        foreach (array_chunk(array_values(array_unique($skus)), 1000) as $chunk) {
            array_push($found, ...(ProductProxy::modelClass())::query()->whereIn('sku', $chunk)->pluck('sku')->all());
        }

        return $found;
    }

    /**
     * One-level variant structure of the family with exactly these axes.
     *
     * @param  list<string>  $axes
     */
    public function structure(string $family, array $axes): ?VariantStructure
    {
        sort($axes);

        $key = $family.'|'.implode(',', $axes);

        if (! array_key_exists($key, $this->structures)) {
            $this->structures[$key] = (VariantStructureProxy::modelClass())::query()
                ->with(['axes.attribute:id,code', 'placements.attribute:id,code'])
                ->where('attribute_family_id', $this->family($family)?->id)
                ->where('levels', 1)
                ->get()
                ->first(fn (VariantStructure $structure): bool => $structure->axes->pluck('attribute.code')->filter()->sort()->values()->all() === $axes);
        }

        return $this->structures[$key];
    }

    /**
     * A label naming one option wins over another option whose code is spelled the same.
     *
     * @return array<string, string|null>
     */
    protected function optionLookup(Attribute $attribute): array
    {
        $id = (int) $attribute->getAttributes()['id'];

        if (isset($this->options[$id])) {
            return $this->options[$id];
        }

        $rows = DB::table('attribute_options')
            ->leftJoin('attribute_option_translations', 'attribute_option_translations.attribute_option_id', '=', 'attribute_options.id')
            ->where('attribute_options.attribute_id', $id)
            ->get(['attribute_options.code', 'attribute_option_translations.label']);

        $labels = [];

        foreach ($rows as $row) {
            if ((string) $row->label !== '') {
                $labels[mb_strtolower($row->label)][$row->code] = true;
            }
        }

        $lookup = array_map(fn (array $codes): ?string => count($codes) === 1 ? (string) array_key_first($codes) : null, $labels);

        foreach ($rows as $row) {
            $lookup[mb_strtolower($row->code)] ??= (string) $row->code;
        }

        $loose = [];

        foreach ($rows as $row) {
            foreach ([(string) $row->label, (string) $row->code] as $name) {
                $key = self::looseKey($name);

                if ($key !== null) {
                    $loose["\0".$key][$row->code] = true;
                }
            }
        }

        $lookup += array_map(fn (array $codes): ?string => count($codes) === 1 ? (string) array_key_first($codes) : null, $loose);

        return $this->options[$id] = $lookup;
    }

    /**
     * @return array{codes: array<string, string>, paths: array<string, string|null>, rooted: array<int, array<string, string|null>>}
     */
    protected function categoryLookup(): array
    {
        $categories = DB::table('categories')->get(['id', 'code', 'parent_id', 'additional_data'])->keyBy('id');

        $codes = [];
        $paths = [];
        $rooted = [];

        foreach ($categories as $category) {
            $codes[$category->code] = $category->code;
            $root = $this->treeRoot($category, $categories);

            foreach ($this->categoryNames($category) as $locale => $name) {
                foreach ($this->pathEndings($category, $locale, $categories) as $path) {
                    $paths[$path][$category->code] = true;
                    $rooted[$root][$path][$category->code] = true;
                }
            }
        }

        $unique = fn (array $found): ?string => count($found) === 1 ? (string) array_key_first($found) : null;

        return [
            'codes'  => $codes,
            'paths'  => array_map($unique, $paths),
            'rooted' => array_map(fn (array $tree): array => array_map($unique, $tree), $rooted),
        ];
    }

    /**
     * Id of the top category above this one.
     *
     * @param  Collection<int, object>  $categories
     */
    protected function treeRoot(object $category, Collection $categories): int
    {
        for ($depth = 0; isset($categories[$category->parent_id]) && $depth < 20; $depth++) {
            $category = $categories[$category->parent_id];
        }

        return (int) $category->id;
    }

    /**
     * The category's name alone, then with each ancestor added in front.
     *
     * @param  Collection<int, object>  $categories
     * @return list<string>
     */
    protected function pathEndings(object $category, string $locale, Collection $categories): array
    {
        $endings = [];
        $path = null;

        for ($depth = 0; $category !== null && $depth < 20; $depth++) {
            $name = mb_strtolower(trim($this->categoryNames($category)[$locale] ?? $category->code));
            $path = $path === null ? $name : "{$name}>{$path}";
            $endings[] = $path;
            $category = $categories[$category->parent_id] ?? null;
        }

        return $endings;
    }

    /**
     * Names of the category by locale.
     *
     * @return array<string, string>
     */
    protected function categoryNames(object $category): array
    {
        if (is_string($category->additional_data)) {
            $category->additional_data = json_decode($category->additional_data, true) ?? [];
        }

        return array_filter(array_map(
            fn (mixed $values): ?string => $values['name'] ?? null,
            $category->additional_data['locale_specific'] ?? [],
        ));
    }

    protected function pathKey(string $value): string
    {
        return implode('>', array_map(
            fn (string $part): string => mb_strtolower(trim($part)),
            preg_split('/\s*(?:>|›|»|\/)\s*/u', $value) ?: [],
        ));
    }
}
