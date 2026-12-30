<?php

namespace Webkul\AdminApi\ApiDataSource\Catalog;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\ElasticSearch\Enums\FilterOperators;
use Webkul\Product\Filter\Database\AbstractDatabaseAttributeFilter;

class ProductAttributeFilters
{
    /**
     * @var array<string, list<array{attribute: Attribute, filter: AbstractDatabaseAttributeFilter, operator: FilterOperators, values: array}>>
     */
    private array $conditions = [];

    /**
     * Load and validate requested attribute filters using the grid's database filter registry.
     *
     * @return array<string, array>
     */
    public function prepare(array $criteria): array
    {
        $this->conditions = [];

        if ($criteria === []) {
            return [];
        }

        $attributes = app(AttributeRepository::class)
            ->whereIn('code', array_keys($criteria))
            ->where('is_filterable', true)
            ->get()
            ->keyBy('code');

        $filters = collect(app()->tagged('unopim.database.attribute.filters'));

        foreach ($criteria as $code => $conditions) {
            $attribute = $attributes->get($code);

            if (! $attribute instanceof Attribute) {
                continue;
            }

            $filter = $filters->first(
                fn (AbstractDatabaseAttributeFilter $filter): bool => $filter->supportsAttribute($attribute)
            );

            if ($filter === null) {
                continue;
            }

            foreach ($conditions as $condition) {
                $operator = $condition['operator'] === '='
                    ? FilterOperators::EQUAL
                    : FilterOperators::tryFrom($condition['operator']);

                if ($operator === null || ! $filter->isOperatorAllowed($operator)) {
                    throw new UnprocessableEntityHttpException(trans('validation.in', ['attribute' => 'operator']));
                }

                $this->conditions[$code][] = [
                    'attribute' => $attribute,
                    'filter'    => $filter,
                    'operator'  => $operator,
                    'values'    => $this->values($attribute, $operator, $condition),
                ];
            }

            unset($criteria[$code]);
        }

        return $criteria;
    }

    /**
     * Apply the validated filters in the selected catalog scope.
     */
    public function apply(Builder $query, string $locale, ?string $channel): void
    {
        foreach ($this->conditions as $conditions) {
            foreach ($conditions as $condition) {
                ['attribute' => $attribute, 'filter' => $filter, 'operator' => $operator, 'values' => $values] = $condition;

                $filter->setQueryManager($query);
                $filter->addAttributeFilter($attribute, $operator, $values, $locale, $channel, [
                    'locale'  => $locale,
                    'channel' => $channel,
                ]);
            }
        }
    }

    /**
     * Validate the operands and format them for the grid filter.
     */
    private function values(Attribute $attribute, FilterOperators $operator, array $condition): array
    {
        $price = $attribute->type === Attribute::PRICE_FIELD_TYPE;
        $blank = in_array($operator, [FilterOperators::IS_EMPTY, FilterOperators::IS_NOT_EMPTY], true);
        $list = in_array($operator, [FilterOperators::IN, FilterOperators::NOT_IN], true) && ! $price;
        $range = $operator === FilterOperators::RANGE;
        $scalar = match ($attribute->type) {
            Attribute::PRICE_FIELD_TYPE                                => 'numeric',
            Attribute::BOOLEAN_FIELD_TYPE                              => 'boolean',
            Attribute::DATE_FIELD_TYPE, Attribute::DATETIME_FIELD_TYPE => 'date_format:Y-m-d',
            default                                                    => 'string',
        };

        $rules = [];

        if ($price) {
            $rules['currency'] = ['required', 'string', 'regex:/\A[A-Z]{3}\z/'];
        }

        if (! $blank) {
            $rules['value'] = $list ? ['required', 'array', 'list', 'max:100'] : ['required', $scalar];

            if ($list) {
                $rules['value.*'] = ['required', $scalar, ...($scalar === 'string' ? ['max:255'] : [])];
            }

            if ($range) {
                $rules['value2'] = ['required', $scalar];
            }
        }

        $validator = Validator::make($condition, $rules);

        if ($validator->fails()) {
            throw new UnprocessableEntityHttpException($validator->errors()->first());
        }

        if ($blank) {
            return $price ? [$condition['currency'], ''] : [''];
        }

        if ($price) {
            $amount = $operator === FilterOperators::IN ? preg_quote((string) $condition['value']) : $condition['value'];

            return [$condition['currency'], $amount, ...($range ? [$condition['value2']] : [])];
        }

        if ($range) {
            return [$condition['value'], $condition['value2']];
        }

        if ($list && $attribute->type !== Attribute::BOOLEAN_FIELD_TYPE) {
            return array_map(static fn (string $value): string => preg_quote($value), $condition['value']);
        }

        return (array) $condition['value'];
    }
}
