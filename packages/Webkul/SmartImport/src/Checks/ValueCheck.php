<?php

namespace Webkul\SmartImport\Checks;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Support\Collection;
use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Contracts\RowCheck;
use Webkul\SmartImport\Models\SmartImportRow;
use Webkul\SmartImport\Publishing\LineBuilder;

/**
 * Applies the importer's own value rules to the lines a row will become.
 */
class ValueCheck implements RowCheck
{
    /**
     * Types whose values were already matched to the catalog, or are fetched when publishing.
     */
    protected const array RESOLVED_TYPES = ['select', 'multiselect', 'checkbox'];

    /**
     * @var array<string, Validator>
     */
    protected array $validators = [];

    /**
     * Validate publication lines against the attributes of their destination family.
     */
    public function __construct(
        protected Catalog $catalog,
        protected LineBuilder $lines,
    ) {}

    /**
     * Report attribute validation failures after accounting for values held by the parent or variants.
     */
    public function check(CheckContext $context, Collection $rows): void
    {
        foreach ($rows as $row) {
            $family = $context->family($row);

            if ((string) $row->sku === '' || $this->catalog->attributes($family) === []) {
                continue;
            }

            $owned = [...$this->lines->ownedElsewhere($context, $row), ...$this->alreadyReported($context, $row)];

            foreach ($this->lines->build($context, $row) as $line) {
                foreach ($this->failures($family, $owned, $line) as $column => $isMissing) {
                    $context->hold($row, $isMissing ? 'required_missing' : 'value_invalid', (string) $column, $isMissing ? null : (string) ($line[$column] ?? ''));
                }
            }
        }
    }

    /**
     * Attributes whose value the file states but could not be used, which is the problem to show.
     *
     * @return list<string>
     */
    protected function alreadyReported(CheckContext $context, SmartImportRow $row): array
    {
        $holding = array_filter($row->problems, fn (array $problem): bool => ($problem['level'] ?? CheckContext::HOLD) === CheckContext::HOLD);
        $columns = array_column($holding, 'column');

        return [...$columns, ...array_column(array_filter($context->recipe->targets, fn (array $target): bool => in_array($target['from'], $columns, true)), 'to')];
    }

    /**
     * Failed columns, each with whether the value was missing.
     *
     * @param  list<string>  $owned
     * @param  array<string, string>  $line
     * @return array<string, bool>
     */
    protected function failures(string $family, array $owned, array $line): array
    {
        $validator = $this->validators[$family] ??= validator([], $this->rules($family));

        $validator->setData($line);

        $validator->passes();

        $failures = [];

        foreach ($validator->failed() as $column => $rules) {
            if (! in_array($this->lines->attributeOf((string) $column), $owned, true)) {
                $failures[$column] = isset($rules['Required']);
            }
        }

        return $failures;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(string $family): array
    {
        $currencies = array_unique(array_merge(...array_column($this->catalog->channels(), 'currencies')));
        $rules = [];

        foreach ($this->catalog->attributes($family) as $code => $attribute) {
            if ($code === 'sku') {
                continue;
            }

            $columns = $attribute->type === 'price'
                ? array_map(fn (string $currency): string => "{$code} ({$currency})", $currencies)
                : [$code];

            foreach ($columns as $column) {
                $rules[$column] = in_array($attribute->type, [...self::RESOLVED_TYPES, ...$this->catalog->mediaTypes()], true)
                    ? [$attribute->is_required ? 'required' : 'nullable']
                    : $attribute->getValidationRules(withUniqueValidation: false);
            }
        }

        return $rules;
    }
}
