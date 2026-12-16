<?php

namespace Webkul\SmartImport\Services;

use Illuminate\Support\Collection;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Models\Product;
use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Catalog\Gtin;
use Webkul\SmartImport\Checks\CheckContext;
use Webkul\SmartImport\Enums\RowStatus;
use Webkul\SmartImport\Models\SmartImportRow;
use Webkul\SmartImport\Models\SmartImportRowProxy;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Recipe\Recipe;

/**
 * Works out which staged rows are variants of one product.
 */
class VariantGrouper
{
    protected const int CHUNK = 500;

    /**
     * Fields describing one row only, never shared with the parent.
     */
    protected const array OWN_FIELDS = ['sku', 'parent', 'group', 'children', 'type', 'locale', 'channel', 'status'];

    /**
     * Use existing products and barcode data when grouping staged variants.
     */
    public function __construct(
        protected Catalog $catalog,
        protected Gtin $gtin,
    ) {}

    /**
     * Link variants to their parents, building a parent for each group of rows.
     */
    public function group(SmartImportRun $run, Recipe $recipe): void
    {
        $this->linkChildren($run);
        $this->buildGroups($run, $recipe);
        $this->markParents($run, $recipe);
    }

    /**
     * Rows listing their variants; a list that names no product is not one.
     * Which listed SKUs exist is looked up once for each chunk of listing rows.
     */
    protected function linkChildren(SmartImportRun $run): void
    {
        $most = (int) config('smart_import.limits.variants') + 1;

        $run->rows()->where('type', ProductType::Configurable->value)->chunkById(self::CHUNK, function (Collection $parents) use ($run, $most): void {
            $lists = [];

            foreach ($parents as $row) {
                $children = array_map(trim(...), array_slice(explode(',', (string) $row->value('children'), $most + 1), 0, $most));

                $lists[$row->id] = array_values(array_filter($children, fn (string $sku): bool => $sku !== '' && SmartImportRow::skuKey($sku) !== $row->sku_key));
            }

            $listed = array_values(array_unique(array_merge(...array_values($lists ?: [[]]))));
            $inRun = $this->skuKeysInRun($run, $listed);
            $known = $inRun + array_fill_keys(array_map(SmartImportRow::skuKey(...), $this->catalog->skus($listed)), true);

            foreach ($parents as $row) {
                $children = $lists[$row->id];
                $isKnown = $children === [];

                foreach (array_chunk($children, self::CHUNK) as $skus) {
                    $keys = array_map(SmartImportRow::skuKey(...), $skus);

                    $isKnown = $isKnown || array_any($keys, fn (string $key): bool => isset($known[$key]));

                    if (array_any($keys, fn (string $key): bool => isset($inRun[$key]))) {
                        $run->rows()->whereIn('sku_key', $keys)->whereNull('parent_sku')->update(['parent_sku' => $row->sku]);
                    }
                }

                if (! $isKnown && $row->value('type') === null) {
                    $row->type = ProductType::Simple->value;
                    $row->problems = [...$row->problems, ['code' => 'children_unknown', 'column' => 'children', 'level' => CheckContext::NOTE]];

                    $row->save();
                }
            }
        });
    }

    /**
     * Lower-case keys of those of the given SKUs the run's rows hold.
     *
     * @param  iterable<int, string>  $skus
     * @return array<string, true>
     */
    protected function skuKeysInRun(SmartImportRun $run, iterable $skus): array
    {
        $keys = array_values(array_unique(array_map(SmartImportRow::skuKey(...), [...$skus])));
        $found = [];

        foreach (array_chunk($keys, 1000) as $chunk) {
            $found += array_fill_keys($run->rows()->whereIn('sku_key', $chunk)->distinct()->pluck('sku_key')->all(), true);
        }

        return $found;
    }

    /**
     * Rows sharing a group value, such as a handle or style number, in any letter case.
     */
    protected function buildGroups(SmartImportRun $run, Recipe $recipe): void
    {
        $most = (int) config('smart_import.limits.variants');

        $sizes = $run->rows()
            ->whereNotNull('group_key')
            ->whereNull('parent_sku')
            ->where('type', ProductType::Simple->value)
            ->select('group_key')
            ->selectRaw('count(*) as total')
            ->groupBy('group_key')
            ->havingRaw('count(distinct sku) > 1')
            ->orderBy('group_key')
            ->pluck('total', 'group_key')
            ->map(fn (mixed $total): int => (int) $total);

        foreach ($this->pieces($sizes->filter(fn (int $total): bool => $total <= $most)) as $chunk) {
            $rows = $run->rows()->whereIn('group_key', $chunk->values())->whereNotNull('sku')->whereNull('parent_sku')->orderBy('number')->get()->groupBy('group_key');
            $this->preloadAxisLabels($recipe, $rows->collapse());
            $names = $chunk->mapWithKeys(fn (string $key): array => [$key => isset($rows[$key]) ? $this->groupName($rows[$key]->first(), $key) : $key]);
            $products = $this->catalog->products([...$names->values(), ...$names->map(fn (string $name): string => "{$name}-parent")->values()]);
            $inRun = $this->skuKeysInRun($run, $names->values());
            $parents = [];

            foreach ($chunk as $key) {
                $parent = $this->buildGroup($run, $recipe, $names[$key], $rows[$key] ?? collect(), $products, $inRun);

                if ($parent !== null) {
                    $parents[] = $parent;
                    $inRun[$parent['sku_key']] = true;
                }
            }

            if ($parents !== []) {
                SmartImportRowProxy::query()->insert($parents);
            }
        }

        foreach ($sizes->filter(fn (int $total): bool => $total > $most)->keys() as $key) {
            $this->linkGroup($run, (string) $key);
        }
    }

    /**
     * Load the axis labels used to form parent names in this group of rows.
     *
     * @param  Collection<int, SmartImportRow>  $rows
     */
    protected function preloadAxisLabels(Recipe $recipe, Collection $rows): void
    {
        $this->catalog->resetValueLookups();
        $families = $rows->groupBy(fn (SmartImportRow $row): string => $row->value('attribute_family') ?? $recipe->defaults['family'] ?? '');
        foreach ($families as $family => $members) {
            $attributes = $this->catalog->attributes((string) $family);
            foreach ($recipe->variants['axes'] ?? [] as $axis) {
                if (isset($attributes[$axis])) {
                    $codes = $members->map(fn (SmartImportRow $row): ?string => $row->value($axis))->filter(fn (?string $code): bool => $code !== null && $code !== '');
                    $this->catalog->loadOptionLabels($attributes[$axis], $codes->uniqueStrict()->values()->all());
                }
            }
        }
    }

    /**
     * Keys in pieces holding at most a chunk of rows, so one piece never loads more than a few thousand rows.
     *
     * @param  Collection<string, int>  $sizes
     * @return list<Collection<int, string>>
     */
    protected function pieces(Collection $sizes): array
    {
        $pieces = [];
        $piece = [];
        $rows = 0;

        foreach ($sizes as $key => $total) {
            if ($piece !== [] && $rows + $total > self::CHUNK * 10) {
                $pieces[] = collect($piece);
                $piece = [];
                $rows = 0;
            }

            $piece[] = (string) $key;
            $rows += $total;
        }

        return $piece === [] ? $pieces : [...$pieces, collect($piece)];
    }

    /**
     * A group with more rows than a product may have variants gets an empty parent the check holds, without loading its rows.
     */
    protected function linkGroup(SmartImportRun $run, string $key): void
    {
        $rows = $run->rows()->where('group_key', $key)->whereNotNull('sku')->whereNull('parent_sku');
        $first = (clone $rows)->orderBy('number')->first();
        $name = $first ? $this->groupName($first, $key) : $key;

        $product = $this->catalog->products([$name])[mb_strtolower($name)] ?? null;
        $isTaken = ($product && $product->type !== ProductType::Configurable->value) || $run->rows()->where('sku_key', SmartImportRow::skuKey($name))->exists();
        $sku = $isTaken ? "{$name}-parent" : $name;
        $number = (int) $first?->number;

        $rows->update(['parent_sku' => $sku]);

        $run->rows()->create([
            'number'    => $number,
            'generated' => true,
            'sku'       => $sku,
            'type'      => ProductType::Configurable->value,
            'scope'     => '',
            'status'    => RowStatus::Held,
            'problems'  => [],
            'fields'    => [],
        ]);
    }

    /**
     * Link a group's rows to their parent and strip what the parent keeps; the parent row to insert, or null when a row of the group is the parent.
     *
     * @param  Collection<int, SmartImportRow>  $rows
     * @param  array<string, Product>  $products
     * @param  array<string, true>  $inRun  Lower-case keys of SKUs the run already holds
     * @return array<string, mixed>|null
     */
    protected function buildGroup(SmartImportRun $run, Recipe $recipe, string $name, Collection $rows, array $products, array $inRun): ?array
    {
        $inFile = $rows->first(fn (SmartImportRow $row): bool => $row->sku_key === SmartImportRow::skuKey($name));

        if ($inFile && $rows->count() > 1 && $this->lacksAxes($recipe, $inFile)) {
            $run->rows()->whereIn('id', $rows->where('id', '!=', $inFile->id)->pluck('id'))->update(['parent_sku' => $inFile->sku]);

            return null;
        }

        $isTaken = ($products[mb_strtolower($name)]->type ?? ProductType::Configurable->value) !== ProductType::Configurable->value
            || isset($inRun[SmartImportRow::skuKey($name)]);

        $sku = $isTaken ? "{$name}-parent" : $name;

        $shared = $this->sharedFields($recipe, $rows);
        $parent = [...$shared, ...$this->sharedNames($recipe, $rows)];

        $run->rows()->whereIn('id', $rows->pluck('id'))->update(['parent_sku' => $sku]);

        foreach ($this->hasStructure($recipe, $rows, $products[mb_strtolower($sku)] ?? null) ? $rows : [] as $row) {
            $row->fields = array_values(array_filter($row->fields, fn (array $field): bool => ! isset($shared[$this->fieldKey($field)])));

            $row->save();
        }

        return [
            'run_id'    => $run->id,
            'number'    => $rows->first()->number,
            'generated' => true,
            'sku'       => $sku,
            'sku_key'   => SmartImportRow::skuKey($sku),
            'type'      => ProductType::Configurable->value,
            'scope'     => '',
            'status'    => RowStatus::Held->value,
            'problems'  => '[]',
            'fields'    => json_encode(array_values($parent), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
        ];
    }

    /**
     * The group value as the file writes it, which names the parent; the stored key is lower-case so a group matches in any letter case on every database.
     */
    protected function groupName(SmartImportRow $row, string $key): string
    {
        $value = trim((string) $row->value('group'));

        return mb_strtolower($value) === $key ? $value : $key;
    }

    /**
     * Whether a variant structure keeps shared values on the parent; without one the product screen shows a variant's own values only.
     *
     * @param  Collection<int, SmartImportRow>  $rows
     */
    protected function hasStructure(Recipe $recipe, Collection $rows, ?Product $product): bool
    {
        if ($product && $product->variant_structure_id === null) {
            return false;
        }

        $axes = $product?->super_attributes->pluck('code')->all() ?: array_values(array_filter(
            $recipe->variants['axes'] ?? [],
            fn (string $axis): bool => $rows->contains(fn (SmartImportRow $row): bool => (string) $row->value($axis) !== ''),
        ));

        return $this->catalog->structure($rows->first()->value('attribute_family') ?? $recipe->defaults['family'] ?? '', $axes) !== null;
    }

    protected function lacksAxes(Recipe $recipe, SmartImportRow $row): bool
    {
        return array_all($recipe->variants['axes'] ?? [], fn (string $axis): bool => (string) $row->value($axis) === '');
    }

    /**
     * Fields all rows agree on, or that only the first row states.
     *
     * @param  Collection<int, SmartImportRow>  $rows
     * @return array<string, array<string, mixed>>
     */
    protected function sharedFields(Recipe $recipe, Collection $rows): array
    {
        $own = [...self::OWN_FIELDS, ...($recipe->variants['axes'] ?? [])];
        $values = [];

        foreach ($rows as $index => $row) {
            foreach ($row->fields as $field) {
                if (! in_array($field['to'], $own, true) && ! $this->gtin->isGtinAttribute($field['to'])) {
                    $values[$this->fieldKey($field)][$index] = $field;
                }
            }
        }

        $first = $rows->keys()->first();

        return array_map(fn (array $fields): array => reset($fields), array_filter(
            $values,
            fn (array $fields): bool => count(array_unique(array_column($fields, 'value'))) === 1
                && (count($fields) === $rows->count() || array_keys($fields) === [$first]),
        ));
    }

    /**
     * Names for a parent, without what tells its variants apart: the words all variants share, else the first name left.
     *
     * @param  Collection<int, SmartImportRow>  $rows
     * @return array<string, array<string, mixed>>
     */
    protected function sharedNames(Recipe $recipe, Collection $rows): array
    {
        $names = [];

        foreach ($rows as $row) {
            foreach ($row->fields as $field) {
                if ($field['to'] === 'name') {
                    $names[$this->fieldKey($field)][] = [...$field, 'plain' => $this->withoutAxes($recipe, $row, $field['value'])];
                }
            }
        }

        return array_map(function (array $fields): array {
            $plain = array_values(array_filter(array_column($fields, 'plain'), fn (string $name): bool => preg_match('/\p{L}/u', $name) === 1));
            $shared = implode(' ', array_intersect(...array_map(fn (string $name): array => explode(' ', $name), $plain ?: [''])));

            return [
                ...array_diff_key($fields[0], ['plain' => true]),
                'value' => preg_match('/\p{L}/u', $shared) === 1 ? $shared : $plain[0] ?? $fields[0]['value'],
            ];
        }, $names);
    }

    /**
     * A variant's name without its own colour, size or other axis value.
     */
    protected function withoutAxes(Recipe $recipe, SmartImportRow $row, string $name): string
    {
        $attributes = $this->catalog->attributes($row->value('attribute_family') ?? $recipe->defaults['family'] ?? '');

        foreach ($recipe->variants['axes'] ?? [] as $axis) {
            $code = (string) $row->value($axis);

            foreach (isset($attributes[$axis]) && $code !== '' ? $this->catalog->optionLabels($attributes[$axis], $code) : [] as $label) {
                $name = (string) preg_replace('/(?<![\p{L}\p{N}])'.preg_quote($label, '/').'(?![\p{L}\p{N}])/iu', '', $name);
            }
        }

        return trim((string) preg_replace('/\s+/u', ' ', $name), ' -–,/|');
    }

    /**
     * @param  array<string, mixed>  $field
     */
    protected function fieldKey(array $field): string
    {
        return implode('|', [$field['to'], $field['locale'], $field['channel'], $field['currency']]);
    }

    /**
     * Give every row that has variants its type and the axes its variants fill.
     */
    protected function markParents(SmartImportRun $run, Recipe $recipe): void
    {
        $axes = $recipe->variants['axes'] ?? [];

        $most = (int) config('smart_import.limits.variants');

        $sizes = $run->rows()
            ->whereNotNull('parent_sku')
            ->select('parent_sku')
            ->selectRaw('count(*) as total')
            ->groupBy('parent_sku')
            ->orderBy('parent_sku')
            ->pluck('total', 'parent_sku')
            ->map(fn (mixed $total): int => (int) $total);

        foreach ($sizes->filter(fn (int $total): bool => $total > $most)->keys()->chunk(self::CHUNK) as $skus) {
            $run->rows()->whereIn('sku', $skus->values())->update(['type' => ProductType::Configurable->value]);
        }

        foreach ($this->pieces($sizes->filter(fn (int $total): bool => $total <= $most)) as $chunk) {
            $variants = $run->rows()->whereIn('parent_sku', $chunk->values())->select(['id', 'parent_sku', 'fields'])->get()->groupBy('parent_sku');

            foreach ($run->rows()->whereIn('sku', $chunk->values())->lazyById(self::CHUNK) as $parent) {
                $used = array_filter($axes, fn (string $axis): bool => ($variants[$parent->sku] ?? collect())
                    ->contains(fn (SmartImportRow $variant): bool => (string) $variant->value($axis) !== ''));

                $parent->type = ProductType::Configurable->value;
                $parent->problems = array_values(array_filter($parent->problems, fn (array $problem): bool => $problem['code'] !== 'unknown_option' || ! in_array($problem['column'], $axes, true)));
                $parent->fields = [
                    ...array_filter($parent->fields, fn (array $field): bool => $field['to'] !== 'configurable_attributes'),
                    ...($used === [] ? [] : [['to' => 'configurable_attributes', 'locale' => null, 'channel' => null, 'currency' => null, 'value' => implode(',', $used)]]),
                ];

                $parent->save();
            }
        }
    }
}
