<?php

namespace Webkul\AdminApi\ApiDataSource\Catalog;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder;
use Webkul\AdminApi\ApiDataSource;
use Webkul\Category\Models\CategoryProxy;
use Webkul\Category\Repositories\CategoryFieldRepository;
use Webkul\Category\Repositories\CategoryRepository;

class CategoryDataSource extends ApiDataSource
{
    /**
     * Default sort column of data.
     *
     * @var ?string
     */
    protected $sortColumn = 'categories.id';

    /** @var array<string, bool> */
    protected array $fieldLocalizations = [];

    /**
     * Create a new DataSource instance.
     *
     * @return void
     */
    public function __construct(
        protected CategoryRepository $categoryRepository,
    ) {}

    /**
     * Prepares the query builder for API requests.
     *
     * @return Builder The query builder for the category repository.
     */
    public function prepareApiQueryBuilder()
    {
        $this->addFilter('code', [
            '=',
            'IN',
            'NOT IN',
        ]);

        $this->addFilter('parent', [
            '=',
        ]);

        return $this->categoryRepository->queryBuilder();
    }

    /**
     * Register requested active category fields before validating the filter criteria.
     */
    public function validateFilterParameters($filterParameters): void
    {
        $this->fieldFiltersAndOperators = array_diff_key($this->fieldFiltersAndOperators, $this->fieldLocalizations);
        $this->fieldLocalizations = [];

        $fields = array_diff_key($filterParameters, $this->fieldFiltersAndOperators);

        if ($fields !== []) {
            $categoryFields = app(CategoryFieldRepository::class)
                ->where('status', 1)
                ->whereIn('code', array_keys($fields))
                ->get(['code', 'type', 'value_per_locale']);

            foreach ($categoryFields as $field) {
                $this->fieldLocalizations[$field->code] = (bool) $field->value_per_locale;
                $type = in_array($field->type, ['boolean', 'select'], true) ? null : 'string';

                $this->addFilter($field->code, ['='], type: $type);
            }
        }

        parent::validateFilterParameters($filterParameters);
    }

    /**
     * Format data for API response.
     *
     * @return array An array of formatted category field data.
     *
     * @throws \Exception If the paginator data is not in the expected format.
     */
    public function formatData(): array
    {
        $paginator = $this->paginator->toArray();

        return array_map(function ($data) {
            return [
                'code'            => $data['code'],
                'parent'          => $data['parent_category']['code'] ?? null,
                'additional_data' => $data['additional_data'],
            ];
        }, $paginator['data'] ?? []);
    }

    /**
     * Get category field by its code.
     *
     * @param  string  $code  The unique code of the category field.
     * @return array An associative array containing the category field's code, status, and label.
     *
     * @throws ModelNotFoundException If a category field with the given code is not found.
     */
    public function getByCode($code)
    {
        $this->prepareForSingleData();

        $requestedFilters = [
            'code' => [
                [
                    'operator' => '=',
                    'value'    => $code,
                ],
            ],
        ];

        $this->queryBuilder = $this->processRequestedFilters($requestedFilters);

        $category = $this->queryBuilder->first();

        if (! $category) {
            throw new ModelNotFoundException(
                sprintf('Category with code %s could not be found.', (string) $code)
            );
        }

        return [
            'code'            => $category['code'],
            'parent'          => $category['parent_category']['code'] ?? null,
            'additional_data' => $category['additional_data'],
        ];
    }

    /**
     * Applies the specified operator to the query builder based on the given column and value.
     *
     * @param  Builder  $scopeQueryBuilder  The query builder instance to apply the operator to.
     * @param  string  $requestedColumn  The column to apply the operator to.
     * @param  array  $value  The value and operator to apply.
     * @return Builder The updated query builder instance.
     */
    public function operatorByFilter($scopeQueryBuilder, $requestedColumn, $value)
    {
        if (isset($this->fieldLocalizations[$requestedColumn])) {
            $field = [$requestedColumn => $value['value']];
            $values = $this->fieldLocalizations[$requestedColumn]
                ? [CategoryRepository::LOCALE_VALUES_KEY => [core()->getDefaultLocaleCodeFromDefaultChannel() => $field]]
                : [CategoryRepository::COMMON_VALUES_KEY => $field];

            return $scopeQueryBuilder->whereJsonContains('categories.additional_data', $values);
        }

        $filterTable = isset($this->fieldFiltersAndOperators[$requestedColumn]['filterTable']) ? $this->fieldFiltersAndOperators[$requestedColumn]['filterTable'].'.' : 'categories.';

        if ($this->operators['EQUALS'] == $value['operator']) {
            // Apply the 'equals' operator to the query builder.
            if ($requestedColumn == 'parent') {
                $scopeQueryBuilder->where($filterTable.'parent_id', $this->getParentIdByCode($value['value']));
            } else {
                $scopeQueryBuilder->where($filterTable.$requestedColumn, $value['value']);
            }
        }

        if ($this->operators['IN_LIST'] == $value['operator']) {
            // Apply the 'in list' operator to the query builder.
            $scopeQueryBuilder->whereIn($filterTable.$requestedColumn, $value['value']);
        }

        if ($this->operators['NOT_IN_LIST'] == $value['operator']) {
            // Apply the 'not in list' operator to the query builder.
            $scopeQueryBuilder->whereNotIn($filterTable.$requestedColumn, $value['value']);
        }

        // Return the updated query builder instance.
        return $scopeQueryBuilder;
    }

    /**
     * Retrieves the parent category ID by code.
     */
    private function getParentIdByCode(string $code): int
    {
        $parentId = CategoryProxy::query()->where('code', $code)->value('id');

        if (! $parentId) {
            throw new ModelNotFoundException(
                sprintf('Category with code %s could not be found.', (string) $code)
            );
        }

        return $parentId;
    }
}
