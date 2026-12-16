<?php

namespace Webkul\SmartImport\Catalog;

use Illuminate\Database\Query\Builder;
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
 * Catalog metadata and batch lookups used to stage and check an import.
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

    /** @var array<int, array<string, list<string>>> */
    protected array $axisLabels = [];

    /**
     * @var array{codes: array<string, string|null>, paths: array<string, string|null>, rooted: array<int, array<string, string|null>>}|null
     */
    protected ?array $categories = null;

    /**
     * @var array<string, int|null>
     */
    protected array $roots = [];

    protected ?array $localeCodes = null;

    /**
     * @var array<string, VariantStructure|null>
     */
    protected array $structures = [];

    /**
     * @var array<int, string|null>
     */
    protected array $units = [];

    /**
     * Resolve catalog metadata through the configured repositories and registered media stores.
     */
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
     * Check an import scope against configured codes before using it in a catalog lookup.
     */
    public function hasScope(?string $channel, ?string $locale): bool
    {
        if ($channel !== null) {
            $channels = $this->channels();

            return isset($channels[$channel]) && ($locale === null || in_array($locale, $channels[$channel]['locales'], true));
        }

        return $locale === null || in_array($locale, $this->locales(), true);
    }

    /**
     * Configured locale codes used by catalog value and category lookups.
     *
     * @return list<string>
     */
    protected function locales(): array
    {
        return $this->localeCodes ??= DB::table('locales')->pluck('code')->all();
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
        $this->families = $this->attributes = $this->traits = $this->axisLabels = $this->options = $this->structures = [];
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
        $key = mb_strtolower(trim($value));
        $id = (int) $attribute->getAttributes()['id'];
        if (! array_key_exists($key, $this->options[$id] ?? [])) {
            $this->loadOptions($attribute, [$value]);
        }

        return $this->options[$id][$key];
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
        $id = $attribute->getAttributes()['id'];
        if (! isset($this->axisLabels[$id][$code])) {
            $this->loadOptionLabels($attribute, [$code]);
        }

        return $this->axisLabels[$id][$code];
    }

    /**
     * Resolve labels for the distinct axis codes of a group of staged variants.
     *
     * @param  list<string>  $codes
     */
    public function loadOptionLabels(Attribute $attribute, array $codes): void
    {
        $id = $attribute->getAttributes()['id'];
        foreach (array_chunk(array_unique($codes), 500) as $chunk) {
            $labels = DB::table('attribute_options')
                ->leftJoin('attribute_option_translations', 'attribute_option_translations.attribute_option_id', '=', 'attribute_options.id')
                ->where('attribute_options.attribute_id', $id)->whereIn('attribute_options.code', $chunk)
                ->get(['attribute_options.code', 'attribute_option_translations.label'])->groupBy('code');

            $names = [];
            foreach ($chunk as $code) {
                $names[$code] = array_values(array_unique(array_map(mb_strtolower(...), array_filter(
                    [...($labels->get($code)?->pluck('label')->all() ?? []), $code], 'is_string'
                ))));
            }
            $this->loadOptions($attribute, array_merge([], ...array_values($names)));
            foreach ($names as $code => $aliases) {
                $this->axisLabels[$id][$code] = array_values(array_filter($aliases, fn (string $name): bool => $name !== '' && $this->optionCode($attribute, $name) === (string) $code));
            }
        }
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
        if (! array_key_exists($value, $this->categories['codes'] ?? [])) {
            $this->loadCategories([$value]);
        }

        $lookup = $this->categories;
        $key = $this->pathKey($value);
        $tree = $channel === null ? [] : $lookup['rooted'][$this->categoryRoot($channel)] ?? [];

        return $lookup['codes'][$value] ?? (array_key_exists($key, $tree) ? $tree[$key] : $lookup['paths'][$key] ?? null);
    }

    /**
     * Code of the category with this path or name in the tree of the channel only, or null when none or several match.
     */
    public function channelCategoryCode(string $value, string $channel): ?string
    {
        if (! array_key_exists($value, $this->categories['codes'] ?? [])) {
            $this->loadCategories([$value]);
        }

        $lookup = $this->categories;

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
     */
    public function owner(string $attribute, string $value): ?string
    {
        return $this->ownersFor([$attribute => [$value]])[$attribute][$value] ?? null;
    }

    /**
     * Match the common attribute values in a staging chunk to their catalog SKUs.
     *
     * @param  array<string, list<string>>  $values
     * @return array<string, array<string, string>>
     */
    public function ownersFor(array $values): array
    {
        $paths = [];
        foreach ($values as $code => $wanted) {
            $paths["common->{$code}"] = $wanted;
        }

        $owners = [];
        foreach ($this->ownersAtPaths($paths) as $path => $found) {
            $owners[substr($path, strlen('common->'))] = $found;
        }

        return $owners;
    }

    /**
     * Return catalog owners for the attribute paths and values in one staging chunk.
     *
     * @param  array<string, list<string>>  $values
     * @return array<string, array<string, string>>
     */
    public function ownersAtPaths(array $values): array
    {
        $owners = [];

        foreach ($values as $attribute => $wanted) {
            $path = "values->{$attribute}";

            foreach (array_chunk(array_unique($wanted), 1000) as $chunk) {
                $requested = array_fill_keys($chunk, true);
                $products = (ProductProxy::modelClass())::query()->toBase()
                    ->select(['id', 'sku', "{$path} as owned"])->whereIn($path, $chunk)->lazyById(1000);

                foreach ($products as $product) {
                    $value = (string) $product->owned;

                    if ($value !== '' && isset($requested[$value])) {
                        $owners[$attribute][$value] = $product->sku;
                    }
                }
            }
        }

        return $owners;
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
     * @param  list<string>  $values
     */
    public function loadOptions(Attribute $attribute, array $values): void
    {
        $id = (int) $attribute->getAttributes()['id'];
        $keys = array_unique(array_map(fn (string $value): string => mb_strtolower(trim($value)), $values));
        foreach (array_chunk($keys, 250) as $chunk) {
            $loose = array_values(array_filter(array_map(self::looseKey(...), $chunk), fn (?string $key): bool => $key !== null));
            $rows = DB::table('attribute_options')
                ->leftJoin('attribute_option_translations', 'attribute_option_translations.attribute_option_id', '=', 'attribute_options.id')
                ->where('attribute_options.attribute_id', $id)
                ->where(function (Builder $query) use ($chunk, $loose): void {
                    $grammar = $query->getGrammar();
                    $global = $query->getConnection()->getDriverName() === 'pgsql' ? ", 'g'" : '';
                    foreach (['attribute_options.code', 'attribute_option_translations.label'] as $column) {
                        $column = $grammar->wrap($column);
                        $query->orWhereIn(DB::raw("lower({$column})"), $chunk);
                        if ($loose !== []) {
                            $query->orWhereIn(DB::raw("regexp_replace(lower({$column}), '[^[:alpha:]]+', ''{$global})"), $loose);
                        }
                    }
                })
                ->get(['attribute_options.code', 'attribute_option_translations.label']);
            $lookup = $this->optionNames($rows);
            foreach ($chunk as $key) {
                $looseKey = self::looseKey($key);
                $this->options[$id][$key] = $lookup[$key] ?? ($looseKey === null ? null : $lookup["\0".$looseKey] ?? null);
            }
        }
    }

    /**
     * Prefer unambiguous labels, then exact codes, then loose spellings.
     */
    protected function optionNames(Collection $rows): array
    {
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

        return $lookup;
    }

    /**
     * Clear value lookups when staging starts another chunk.
     */
    public function resetValueLookups(): void
    {
        $this->axisLabels = $this->options = [];
        $this->forgetCategories();
    }

    /**
     * Resolve requested leaf names and codes with only their ancestor chains.
     *
     * @param  list<string>  $values
     */
    public function loadCategories(array $values): void
    {
        $columns = ['id', 'code', 'parent_id', 'additional_data'];
        $this->categories ??= ['codes' => [], 'paths' => [], 'rooted' => []];
        foreach (array_chunk(array_unique($values), 100) as $chunk) {
            $wanted = array_fill_keys(array_map($this->pathKey(...), $chunk), true);
            $leaves = array_unique(array_map(fn (string $path): string => (string) str($path)->afterLast('>'), array_keys($wanted)));
            $query = DB::table('categories')->whereIn('code', $chunk);
            foreach ($this->locales() as $locale) {
                $name = $query->getGrammar()->wrap("additional_data->locale_specific->{$locale}->name");
                $query->orWhereIn(DB::raw("lower(trim({$name}))"), $leaves);
            }

            foreach ($chunk as $value) {
                $this->categories['codes'][$value] = null;
            }
            $paths = $rooted = [];
            $query->select($columns)->chunkById(250, function (Collection $matches) use ($columns, $wanted, &$paths, &$rooted): void {
                $categories = $matches->keyBy('id');
                $level = $categories;
                for ($depth = 0; $depth < 20; $depth++) {
                    $parents = $level->pluck('parent_id')->filter()->unique()->diff($categories->keys());
                    if ($parents->isEmpty()) {
                        break;
                    }
                    $level = DB::table('categories')->whereIn('id', $parents)->get($columns)->keyBy('id');
                    $categories = $categories->union($level);
                }

                foreach ($matches as $category) {
                    if (array_key_exists($category->code, $this->categories['codes'])) {
                        $this->categories['codes'][$category->code] = $category->code;
                    }
                    $root = $this->treeRoot($category, $categories);
                    foreach (array_keys($this->categoryNames($category)) as $locale) {
                        foreach ($this->pathEndings($category, $locale, $categories) as $path) {
                            if (isset($wanted[$path])) {
                                $this->recordCategory($paths, $path, $category->code);
                                $rooted[$root] ??= [];
                                $this->recordCategory($rooted[$root], $path, $category->code);
                            }
                        }
                    }
                }
            });
            $this->categories['paths'] = array_replace($this->categories['paths'], $paths);
            foreach ($rooted as $root => $tree) {
                $this->categories['rooted'][$root] = array_replace($this->categories['rooted'][$root] ?? [], $tree);
            }
        }
    }

    /**
     * A path shared by different categories stays ambiguous.
     */
    protected function recordCategory(array &$paths, string $path, string $code): void
    {
        if (! array_key_exists($path, $paths)) {
            $paths[$path] = $code;
        } elseif ($paths[$path] !== $code) {
            $paths[$path] = null;
        }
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
