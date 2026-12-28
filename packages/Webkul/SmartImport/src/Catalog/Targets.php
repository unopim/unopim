<?php

namespace Webkul\SmartImport\Catalog;

use Webkul\Attribute\Contracts\Attribute;
use Webkul\SmartImport\Analysis\ColumnProfiler;

/**
 * What a column may be mapped to.
 */
class Targets
{
    /**
     * Targets that are not attributes; "group" and "children" only describe how rows belong together.
     */
    public const array STRUCTURAL = [
        'sku',
        'parent',
        'group',
        'children',
        'type',
        'attribute_family',
        'status',
        'locale',
        'channel',
        'categories',
        'related_products',
        'up_sells',
        'cross_sells',
    ];

    /**
     * Targets holding a list of SKUs.
     */
    protected const array SKU_LISTS = ['children', 'related_products', 'up_sells', 'cross_sells'];

    /**
     * Required attributes that get a value when the file has none.
     */
    protected const array MADE_UP = ['url_key'];

    /**
     * Build mapping choices from the selected family's attributes and the structural product fields.
     */
    public function __construct(
        protected Catalog $catalog
    ) {}

    /**
     * Targets of a family with their names, for the mapping screen.
     *
     * @return list<array{id: string, label: string, kind: string, type: string|null, key: int|null, unique: bool, required: bool, per_locale: bool, per_channel: bool}>
     */
    public function all(string $family): array
    {
        $structural = array_map(fn (string $target): array => [
            'id'          => $target,
            'label'       => trans("smart-import::app.targets.{$target}"),
            'kind'        => 'structural',
            'type'        => null,
            'key'         => null,
            'unique'      => false,
            'required'    => $target === 'sku',
            'per_locale'  => false,
            'per_channel' => false,
        ], self::STRUCTURAL);

        $attributes = array_diff_key($this->catalog->attributes($family), array_flip(self::STRUCTURAL));

        return [...$structural, ...array_values(array_map(fn (Attribute $attribute): array => [
            'id'          => $attribute->code,
            'label'       => $attribute->name ?: $attribute->code,
            'kind'        => 'attribute',
            'type'        => $attribute->type,
            'key'         => $attribute->id,
            'unique'      => (bool) $attribute->is_unique,
            'required'    => $attribute->is_required && ! in_array($attribute->code, self::MADE_UP, true),
            'per_locale'  => (bool) $attribute->value_per_locale,
            'per_channel' => (bool) $attribute->value_per_channel,
        ], $attributes))];
    }

    /**
     * Whether the target is a structural field or an attribute of the family.
     */
    public function exists(string $family, string $target): bool
    {
        return in_array($target, self::STRUCTURAL, true) || isset($this->catalog->attributes($family)[$target]);
    }

    /**
     * Whether several columns may fill the target together.
     */
    public function isGallery(string $family, string $target): bool
    {
        return ($this->catalog->attributes($family)[$target] ?? null)?->type === 'gallery';
    }

    /**
     * Clean-up a target needs whatever the file; numbers follow the decimal mark their column shows, if any.
     *
     * @param  list<string>  $samples
     * @param  string|null  $separator  Mark between the values of a cell, when the column shows one
     * @return list<array<string, mixed>>
     */
    public function transforms(string $family, string $target, ?string $decimal = null, array $samples = [], ?string $separator = null): array
    {
        $attribute = $this->catalog->attributes($family)[$target] ?? null;
        $number = ['name' => 'number', ...$decimal === null ? [] : ['decimal' => $decimal]];

        return match (true) {
            in_array($target, self::SKU_LISTS, true)                                                                 => [$this->listOf($samples)],
            in_array($attribute?->type, ['multiselect', 'checkbox'], true) && in_array($separator, ['|', ';'], true) => [['name' => 'list', 'separator' => $separator]],
            $target === 'status', $attribute?->type === 'boolean'                                                    => [['name' => 'boolean', 'true' => config('smart_import.booleans.true', []), 'false' => config('smart_import.booleans.false', [])]],
            in_array($attribute?->type, ['price', 'measurement'], true)                                              => [$number],
            in_array($attribute?->validation, ['number', 'decimal', 'numeric'], true)                                => [$number],
            $attribute?->type === 'textarea', in_array($attribute?->type, $this->catalog->mediaTypes(), true)        => [],
            default                                                                                                  => [['name' => 'strip_link']],
        };
    }

    /**
     * How a column lists SKUs: the separator between entries, and the mark ending each SKU when entries carry more, as in "A-1~False~0|A-2~False~0".
     *
     * @param  list<string>  $samples
     * @return array<string, string>
     */
    protected function listOf(array $samples): array
    {
        $samples = array_values(array_filter(array_map(trim(...), $samples), fn (string $sample): bool => $sample !== ''));
        $separator = array_find(['|', ';'], fn (string $mark): bool => array_any($samples, fn (string $sample): bool => str_contains($sample, $mark))) ?? ',';
        $entries = array_filter(array_map(trim(...), explode($separator, implode($separator, array_map($this->whole(...), $samples, array_fill(0, count($samples), $separator))))), fn (string $entry): bool => $entry !== '');
        $before = array_find(['~', ':', '='], fn (string $mark): bool => $entries !== [] && array_all($entries, fn (string $entry): bool => str_contains($entry, $mark)));

        return ['name' => 'list', 'separator' => $separator, ...$before === null ? [] : ['before' => $before]];
    }

    /**
     * A sample cut at the sample length ends in half an entry, which says nothing about how entries look.
     */
    protected function whole(string $sample, string $separator): string
    {
        $cut = mb_strlen($sample) >= ColumnProfiler::SAMPLE_LENGTH ? mb_strrpos($sample, $separator) : false;

        return $cut === false ? $sample : mb_substr($sample, 0, $cut);
    }
}
