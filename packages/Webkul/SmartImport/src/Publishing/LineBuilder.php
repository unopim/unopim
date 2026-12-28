<?php

namespace Webkul\SmartImport\Publishing;

use Illuminate\Support\Str;
use Webkul\Attribute\Contracts\Attribute;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Enums\VariantLevel;
use Webkul\Product\Models\Product;
use Webkul\Product\Models\VariantStructure;
use Webkul\Product\Models\VariantStructureAttribute;
use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Catalog\Targets;
use Webkul\SmartImport\Checks\CheckContext;
use Webkul\SmartImport\Models\SmartImportRow;

/**
 * Turns a staged row into lines of the product import file, one per channel and locale.
 */
class LineBuilder
{
    protected const array DESCRIPTIVE = ['group', 'children'];

    /**
     * Use the catalog to determine which fields each product and variant can receive.
     */
    public function __construct(
        protected Catalog $catalog
    ) {}

    /**
     * Build one importer line per applicable channel and locale.
     *
     * @return list<array<string, string>>
     */
    public function build(CheckContext $context, SmartImportRow $row): array
    {
        $product = $context->product($row->sku);
        $axes = $row->type === ProductType::Configurable->value ? $this->axes($context, $row) : [];
        $lines = [];

        foreach ($this->scopes($context, $row) as [$channel, $locale]) {
            $line = [
                'sku'              => (string) $row->sku,
                'type'             => $row->type,
                'attribute_family' => $context->family($row),
                'parent'           => $row->parent_sku ?? (string) $product?->parent?->sku,
                'channel'          => $channel,
                'locale'           => $locale,
                'status'           => $this->status($context, $row, $product),
            ];

            foreach ($row->fields as $field) {
                if ($this->belongs($field, $channel, $locale) && ! in_array($field['to'], [...self::DESCRIPTIVE, ...$axes, ...array_keys($line)], true)) {
                    $line[$this->column($field)] ??= $field['value'];
                }
            }

            $lines[] = [...$this->completed($context, $row, $product, $line, $axes), ...$this->axisColumns($context, $row, $axes)];
        }

        return $lines;
    }

    /**
     * Axes of a product with variants: those it has already, else the mapped ones its variants fill.
     *
     * @return list<string>
     */
    public function axes(CheckContext $context, SmartImportRow $parent): array
    {
        $existing = $context->product($parent->sku)?->super_attributes->pluck('code')->all() ?? [];

        if ($existing !== []) {
            return $existing;
        }

        return array_values(array_filter(explode(',', (string) $parent->value('configurable_attributes'))));
    }

    /**
     * Attribute codes a row need not state itself. The importer wants required measurements on every line.
     *
     * @return list<string>
     */
    public function ownedElsewhere(CheckContext $context, SmartImportRow $row): array
    {
        $traits = $this->catalog->traits($context->family($row));
        $axes = $row->type === ProductType::Configurable->value ? $this->axes($context, $row) : [];

        return array_values(array_filter(
            $this->heldElsewhere($context, $row),
            fn (string $code): bool => in_array($code, $axes, true) || ($traits[$code]['type'] ?? null) !== 'measurement',
        ));
    }

    /**
     * Attribute codes the row's parent or variants hold instead of the row itself. Without a variant structure
     * a variant states everything: the importer waives required fields for all rows of a family or for none.
     *
     * @return list<string>
     */
    protected function heldElsewhere(CheckContext $context, SmartImportRow $row): array
    {
        if ($row->type === ProductType::Configurable->value) {
            $axes = $this->axes($context, $row);
            $structure = $this->structure($context, $row);

            return $structure ? [...$axes, ...$this->codesAt($structure, VariantLevel::Variant->value)] : $axes;
        }

        if ($row->parent_sku === null) {
            return [];
        }

        $parent = $context->parents[$row->parent_sku] ?? null;
        $structure = $parent ? $this->structure($context, $parent) : null;

        if ($structure) {
            $own = [...$this->codesAt($structure, VariantLevel::Variant->value), ...$this->axes($context, $parent)];

            return array_values(array_diff(array_keys($this->catalog->attributes($context->family($row))), $own));
        }

        return [];
    }

    /**
     * Attributes of a variant that its structure keeps on the parent, with a value the parent does not share.
     *
     * @return list<string>
     */
    public function misplaced(CheckContext $context, SmartImportRow $row): array
    {
        $parent = $context->parents[$row->parent_sku] ?? null;

        if (! $parent || ! $this->structure($context, $parent)) {
            return [];
        }

        $held = [];

        foreach ($parent->fields as $field) {
            $held[$this->column($field).'|'.$field['channel'].'|'.$field['locale']] = $field['value'];
        }

        $elsewhere = $this->heldElsewhere($context, $row);

        return array_values(array_unique(array_column(array_filter(
            $row->fields,
            fn (array $field): bool => in_array($field['to'], $elsewhere, true)
                && ! in_array($field['to'], Targets::STRUCTURAL, true)
                && ($held[$this->column($field).'|'.$field['channel'].'|'.$field['locale']] ?? null) !== $field['value'],
        ), 'to')));
    }

    /**
     * Attribute code of an importer column, without its scope.
     */
    public function attributeOf(string $column): string
    {
        return explode(' (', $column, 2)[0];
    }

    /**
     * @param  array<string, mixed>  $field
     */
    protected function column(array $field): string
    {
        return $field['currency'] === null ? $field['to'] : "{$field['to']} ({$field['currency']})";
    }

    /**
     * @param  array<string, mixed>  $field
     */
    protected function belongs(array $field, string $channel, string $locale): bool
    {
        return ($field['channel'] === null || $field['channel'] === $channel)
            && ($field['locale'] === null || $field['locale'] === $locale);
    }

    /**
     * Channel and locale pairs the row needs, its main pair first.
     *
     * @return list<array{0: string, 1: string}>
     */
    protected function scopes(CheckContext $context, SmartImportRow $row): array
    {
        $channels = $this->catalog->channels();
        $channel = $row->value('channel') ?? $context->recipe->defaults['channel'] ?? (string) array_key_first($channels);
        $locale = $row->value('locale') ?? $context->recipe->defaults['locale'] ?? $channels[$channel]['locales'][0] ?? '';

        $scopes = ["{$channel}|{$locale}" => [$channel, $locale]];

        foreach ($row->fields as $field) {
            $fieldChannel = $field['channel'] ?? $this->channelWith($field['locale'], $channel);
            $locales = $channels[$fieldChannel]['locales'] ?? [];
            $fieldLocale = $field['locale'] ?? (in_array($locale, $locales, true) ? $locale : $locales[0] ?? $locale);

            $scopes["{$fieldChannel}|{$fieldLocale}"] = [$fieldChannel, $fieldLocale];
        }

        return array_values($scopes);
    }

    protected function channelWith(?string $locale, string $preferred): string
    {
        $channels = $this->catalog->channels();

        if ($locale === null || in_array($locale, $channels[$preferred]['locales'] ?? [], true)) {
            return $preferred;
        }

        return array_find_key($channels, fn (array $channel): bool => in_array($locale, $channel['locales'], true)) ?? $preferred;
    }

    /**
     * The importer disables a product whose line has no status, so one is always written.
     */
    protected function status(CheckContext $context, SmartImportRow $row, ?Product $product): string
    {
        return $row->value('status')
            ?? ($product ? ($product->status ? 'true' : 'false') : $context->recipe->defaults['status'] ?? 'true');
    }

    /**
     * Fill gaps from the product as it is now, then from the defaults the user chose.
     *
     * @param  array<string, string>  $line
     * @param  list<string>  $axes
     * @return array<string, string>
     */
    protected function completed(CheckContext $context, SmartImportRow $row, ?Product $product, array $line, array $axes): array
    {
        $owned = $this->ownedElsewhere($context, $row);
        $variantAxes = $product?->parent?->super_attributes->pluck('code')->all() ?? [];

        foreach ($this->catalog->traits($line['attribute_family']) as $code => ['type' => $type, 'required' => $isRequired, 'attribute' => $attribute]) {
            if (in_array($code, $axes, true) || in_array($code, Targets::STRUCTURAL, true) || in_array($type, $this->catalog->mediaTypes(), true)) {
                continue;
            }

            $current = $product && ($isRequired || in_array($code, $variantAxes, true))
                ? $attribute->getValueFromProductValues($product->values ?? [], $line['channel'], $line['locale'])
                : null;

            foreach ($this->currentColumns($type, $code, $current) as $column => $value) {
                $line[$column] ??= $value;
            }

            if ($type === 'measurement') {
                $line = $this->withMeasurement($context, $row, $attribute, $line);
            }
        }

        $line = $this->withParentValues($context, $row, $line);

        foreach ($product ? [] : $context->recipe->defaults['values'] ?? [] as $column => $value) {
            $code = $this->attributeOf((string) $column);

            $trait = $this->catalog->traits($line['attribute_family'])[$code] ?? null;

            if ((string) $value === '' || $trait === null || in_array($code, $owned, true)) {
                continue;
            }

            $line[$column] ??= (string) $value;

            if ($trait['type'] === 'measurement') {
                $line = $this->withMeasurement($context, $row, $trait['attribute'], $line);
            }
        }

        if (! $product && ($this->catalog->attributes($line['attribute_family'])['url_key'] ?? null) && ! in_array('url_key', $owned, true)) {
            $line['url_key'] ??= Str::slug($line['sku']);
        }

        return $line;
    }

    /**
     * Required values, and those the user gave a default for, that a variant without a structure takes from its parent.
     *
     * @param  array<string, string>  $line
     * @return array<string, string>
     */
    protected function withParentValues(CheckContext $context, SmartImportRow $row, array $line): array
    {
        if ($row->parent_sku === null) {
            return $line;
        }

        $parent = $context->parents[$row->parent_sku] ?? null;

        if ($parent && $this->structure($context, $parent)) {
            return $line;
        }

        $product = $context->product($row->parent_sku);
        $axes = $parent ? $this->axes($context, $parent) : $product?->super_attributes->pluck('code')->all() ?? [];
        $defaults = array_map(fn (int|string $column): string => $this->attributeOf((string) $column), array_keys($context->recipe->defaults['values'] ?? []));

        foreach ($this->catalog->traits($line['attribute_family']) as $code => ['type' => $type, 'required' => $isRequired, 'unique' => $isUnique, 'attribute' => $attribute]) {
            $isWanted = $isRequired || in_array($code, $defaults, true);

            if (! $isWanted || $isUnique || $type === 'measurement' || in_array($code, $axes, true) || in_array($code, Targets::STRUCTURAL, true)) {
                continue;
            }

            foreach ($parent->fields ?? [] as $field) {
                if ($field['to'] === $code && in_array($field['channel'], [null, $line['channel']], true) && in_array($field['locale'], [null, $line['locale']], true)) {
                    $line[$this->column($field)] ??= $field['value'];
                }
            }

            $current = $product ? $attribute->getValueFromProductValues($product->values ?? [], $line['channel'], $line['locale']) : null;

            foreach ($this->currentColumns($type, $code, $current) as $column => $value) {
                $line[$column] ??= $value;
            }
        }

        return $line;
    }

    /**
     * The importer ignores an amount without a unit, and does not let a variant inherit a required one.
     *
     * @param  array<string, string>  $line
     * @return array<string, string>
     */
    protected function withMeasurement(CheckContext $context, SmartImportRow $row, Attribute $attribute, array $line): array
    {
        $code = $attribute->code;

        if (! isset($line[$code]) && $attribute->is_required && $row->parent_sku !== null) {
            $fromFile = isset($context->parents[$row->parent_sku]) ? $context->parents[$row->parent_sku]->value($code) : null;
            $current = $context->product($row->parent_sku)?->values['common'][$code] ?? null;

            $line += $fromFile !== null ? [$code => $fromFile] : $this->currentColumns('measurement', $code, $current);
        }

        if (isset($line[$code])) {
            $line["{$code}(unit)"] ??= (string) $this->catalog->unit($attribute);
        }

        return $line;
    }

    /**
     * Values the row's product holds now in one channel and locale, in the columns of an import line.
     *
     * @return array<string, string>
     */
    public function currentLine(CheckContext $context, SmartImportRow $row, string $channel, string $locale): array
    {
        $product = $context->product($row->sku);

        if (! $product) {
            return [];
        }

        $line = [];

        foreach ($this->catalog->traits($context->family($row)) as $code => ['type' => $type, 'attribute' => $attribute]) {
            $line += $this->currentColumns($type, $code, $attribute->getValueFromProductValues($product->values ?? [], $channel, $locale));
        }

        return $line;
    }

    /**
     * A stored value in the columns of an import line.
     *
     * @return array<string, string>
     */
    public function currentColumns(string $type, string $code, mixed $value): array
    {
        if ($value === null || $value === '' || $value === []) {
            return [];
        }

        if ($type === 'price') {
            $prices = is_string($value) ? json_decode($value, true) : $value;

            return collect(is_array($prices) ? $prices : [])
                ->filter(fn (mixed $amount): bool => (string) $amount !== '')
                ->mapWithKeys(fn (mixed $amount, string $currency): array => ["{$code} ({$currency})" => (string) $amount])
                ->all();
        }

        if ($type === 'measurement') {
            return isset($value['amount'], $value['unit']) ? [$code => (string) $value['amount'], "{$code}(unit)" => (string) $value['unit']] : [];
        }

        return match (true) {
            is_bool($value)                              => [$code => $value ? 'true' : 'false'],
            is_array($value) && array_is_list($value)    => [$code => implode(',', $value)],
            is_scalar($value)                            => [$code => (string) $value],
            default                                      => [],
        };
    }

    /**
     * @param  list<string>  $axes
     * @return array<string, string>
     */
    protected function axisColumns(CheckContext $context, SmartImportRow $row, array $axes): array
    {
        if ($row->type !== ProductType::Configurable->value) {
            return [];
        }

        return array_filter([
            'configurable_attributes' => implode(',', $axes),
            'variant_structure'       => (string) $this->structure($context, $row)?->code,
        ]);
    }

    /**
     * Structure of a new product with variants; an existing one keeps what it has.
     */
    protected function structure(CheckContext $context, SmartImportRow $parent): ?VariantStructure
    {
        $product = $context->product($parent->sku);

        if ($product && $product->variant_structure_id === null) {
            return null;
        }

        return $this->catalog->structure($context->family($parent), $this->axes($context, $parent));
    }

    /**
     * @return list<string>
     */
    protected function codesAt(VariantStructure $structure, string $level): array
    {
        return $structure->placements->where('level', $level)->map(fn (VariantStructureAttribute $placement): ?string => $placement->attribute?->code)->filter()->values()->all();
    }
}
