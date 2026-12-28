<?php

namespace Webkul\SmartImport\Catalog;

use Webkul\Attribute\Contracts\Attribute;
use Webkul\SmartImport\Analysis\ColumnProfiler;
use Webkul\SmartImport\Recipe\ConvertedRow;
use Webkul\SmartImport\Recipe\Recipe;

/**
 * Fits converted fields to the catalog: scopes, option codes, category codes and barcodes.
 */
class FieldNormaliser
{
    protected const array OPTION_TYPES = ['select', 'multiselect', 'checkbox'];

    /**
     * Unknown values of one cell reported, so a cell packed with thousands of them stays one short list.
     */
    protected const int PROBLEMS = 20;

    /**
     * Use catalog metadata and barcode rules to prepare converted cells for staging.
     */
    public function __construct(
        protected Catalog $catalog,
        protected Gtin $gtin,
    ) {}

    /**
     * Load the option and category candidates used by a chunk of converted rows.
     *
     * @param  list<ConvertedRow>  $rows
     */
    public function preload(Recipe $recipe, array $rows): void
    {
        $this->catalog->resetValueLookups();
        $attributes = $options = $categories = [];
        foreach ($rows as $row) {
            $traits = $this->catalog->traits($this->family($recipe, $row));
            foreach ($row->fields as $field) {
                $code = $field['to'];
                $value = (string) $field['value'];
                if ($code === 'categories') {
                    foreach ([$value, ...explode(',', $value)] as $part) {
                        $categories[trim($part)] = true;
                    }
                } elseif (in_array($traits[$code]['type'] ?? null, self::OPTION_TYPES, true)) {
                    $attribute = $traits[$code]['attribute'];
                    $id = $attribute->getAttributes()['id'];
                    $attributes[$id] = $attribute;
                    $names = [$value];
                    foreach (ColumnProfiler::SEPARATORS as $separator) {
                        if (str_contains($value, $separator)) {
                            array_push($names, ...explode($separator, $value));
                        }
                    }
                    foreach ($names as $part) {
                        $name = trim($part);
                        $options[$id][$name] = true;
                        $options[$id][$recipe->values[$code][$name] ?? $name] = true;
                    }
                }
            }
        }
        foreach ($options as $id => $names) {
            $this->catalog->loadOptions($attributes[$id], array_map(strval(...), array_keys($names)));
        }
        $this->catalog->loadCategories(array_map(strval(...), array_keys($categories)));
    }

    /**
     * Fields of a family that does not exist are not reported one by one: the missing family is the problem of the row.
     */
    public function normalise(Recipe $recipe, ConvertedRow $row): ConvertedRow
    {
        $family = $this->family($recipe, $row);
        $isKnownFamily = $this->catalog->family($family) !== null;
        $traits = $this->catalog->traits($family);
        $fields = [];
        $problems = $row->problems;

        foreach ($row->fields as $field) {
            if (in_array($field['to'], Targets::STRUCTURAL, true)) {
                $fields[] = $field['to'] === 'categories' ? $this->categories($field, $row->value('channel') ?? $recipe->defaults['channel'] ?? null, $problems) : $field;

                continue;
            }

            $trait = $traits[$field['to']] ?? null;

            if ($trait === null) {
                if ($isKnownFamily) {
                    $problems[] = ['code' => 'not_in_family', 'column' => $field['to']];
                }

                continue;
            }

            if (! ($recipe->options['media'] ?? true) && in_array($trait['type'], $this->catalog->mediaTypes(), true)) {
                continue;
            }

            $stated = ($field['stated'] ?? false) ? (string) $field['currency'] : null;

            unset($field['stated']);

            $field = $this->scope($recipe, $row, $trait, $field);

            if ($stated !== null && ($problem = $this->statedCurrency($recipe, $row, $trait, $field, $stated)) !== null) {
                $problems[] = $problem;

                continue;
            }

            $fields[] = match (true) {
                in_array($trait['type'], self::OPTION_TYPES, true)   => $this->options($recipe, $trait, $field, $problems),
                $this->gtin->isGtinAttribute($field['to'])           => [...$field, 'value' => $this->gtin->repair($field['value'])],
                default                                              => $field,
            };
        }

        return new ConvertedRow(
            $row->number,
            array_values(array_filter($fields, fn (array $field): bool => $field['value'] !== '')),
            $problems,
        );
    }

    /**
     * Family code a row goes into: its own, else the import default.
     */
    public function family(Recipe $recipe, ConvertedRow $row): string
    {
        return $row->value('attribute_family') ?? $recipe->defaults['family'] ?? '';
    }

    /**
     * An amount stating a currency is that currency's price when the row's channel has it; a currency stated
     * where no price is wanted, as in "5 kgs" read as som, leaves the value unclear rather than saving it as 5.
     *
     * @param  array{type: string}  $trait
     * @param  array<string, mixed>  $field
     * @return array<string, mixed>|null
     */
    protected function statedCurrency(Recipe $recipe, ConvertedRow $row, array $trait, array $field, string $stated): ?array
    {
        if ($trait['type'] !== 'price') {
            return ['code' => 'unclear_value', 'column' => $field['to']];
        }

        $channel = $field['channel'] ?? $row->value('channel') ?? $recipe->defaults['channel'] ?? '';

        return in_array($stated, $this->catalog->channels()[$channel]['currencies'] ?? [], true)
            ? null
            : ['code' => 'currency_differs', 'column' => $field['to'], 'value' => $stated];
    }

    /**
     * @param  array{type: string, per_locale: bool, per_channel: bool}  $trait
     * @param  array<string, mixed>  $field
     * @return array<string, mixed>
     */
    protected function scope(Recipe $recipe, ConvertedRow $row, array $trait, array $field): array
    {
        return [
            ...$field,
            'locale'   => $trait['per_locale'] ? $field['locale'] ?? $row->value('locale') ?? $recipe->defaults['locale'] ?? null : null,
            'channel'  => $trait['per_channel'] ? $field['channel'] ?? $row->value('channel') ?? $recipe->defaults['channel'] ?? null : null,
            'currency' => $trait['type'] === 'price' ? $field['currency'] ?? $recipe->defaults['currency'] ?? null : null,
        ];
    }

    /**
     * @param  array{type: string, attribute: Attribute}  $trait
     * @param  array<string, mixed>  $field
     * @param  list<array<string, mixed>>  $problems
     * @return array<string, mixed>
     */
    protected function options(Recipe $recipe, array $trait, array $field, array &$problems): array
    {
        $attribute = $trait['attribute'];
        $chosen = $recipe->values[$field['to']] ?? [];
        $codes = [];
        $unknown = 0;

        $whole = $this->catalog->optionCode($attribute, $field['value']);
        $entries = $trait['type'] === 'select' || $whole !== null ? [$field['value']] : explode(',', $field['value']);

        foreach (array_filter(array_map(trim(...), $entries), fn (string $entry): bool => $entry !== '') as $entry) {
            $entry = array_key_exists($entry, $chosen) ? (string) $chosen[$entry] : $entry;

            if ($entry === '') {
                continue;
            }

            $code = $this->catalog->optionCode($attribute, $entry);

            if ($code === null) {
                if ($unknown++ < self::PROBLEMS) {
                    $problems[] = ['code' => $this->isSeveral($attribute, $entry) ? 'several_options' : 'unknown_option', 'column' => $field['to'], 'value' => $entry];
                }

                continue;
            }

            $codes[] = $code;
        }

        return [...$field, 'value' => implode(',', array_unique($codes))];
    }

    /**
     * Whether a value a single choice cannot hold lists options the attribute has, as in "Red, Black".
     */
    protected function isSeveral(Attribute $attribute, string $value): bool
    {
        $separator = array_find(ColumnProfiler::SEPARATORS, fn (string $separator): bool => str_contains($value, $separator));

        if ($separator === null) {
            return false;
        }

        $entries = array_filter(array_map(trim(...), explode($separator, $value)), fn (string $entry): bool => $entry !== '');

        return count($entries) > 1 && array_all($entries, fn (string $entry): bool => $this->catalog->optionCode($attribute, $entry) !== null);
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  list<array<string, mixed>>  $problems
     * @return array<string, mixed>
     */
    protected function categories(array $field, ?string $channel, array &$problems): array
    {
        $whole = $this->catalog->categoryCode($field['value'], $channel);
        $codes = [];
        $unknown = 0;

        foreach ($whole !== null ? [$field['value']] : explode(',', $field['value']) as $entry) {
            $entry = trim($entry);

            if ($entry === '') {
                continue;
            }

            $code = $this->catalog->categoryCode($entry, $channel);

            if ($code === null) {
                if ($unknown++ < self::PROBLEMS) {
                    $problems[] = ['code' => 'unknown_category', 'column' => 'categories', 'level' => 'warn', 'value' => $entry];
                }

                continue;
            }

            $codes[] = $code;
        }

        return [...$field, 'value' => implode(',', array_unique($codes))];
    }
}
