<?php

namespace Webkul\Admin\DataGrids\Catalog;

use Illuminate\Pagination\AbstractPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\LazyCollection;
use Webkul\Admin\Filters\ProductPropertyFilters;
use Webkul\Admin\Traits\AttributeColumnTrait;
use Webkul\Attribute\Contracts\Attribute;
use Webkul\Attribute\Models\Attribute as AttributeModel;
use Webkul\Attribute\Repositories\AttributeFamilyRepository;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Attribute\Services\AttributeService;
use Webkul\Completeness\Enums\ScoreLevel;
use Webkul\Completeness\Services\ScoreThresholds;
use Webkul\Core\Repositories\ChannelRepository;
use Webkul\DataGrid\Column;
use Webkul\DataGrid\Contracts\ExportableInterface;
use Webkul\DataGrid\DataGrid;
use Webkul\ElasticSearch\Cursor\MatchingIdCursor;
use Webkul\ElasticSearch\Enums\FilterOperators;
use Webkul\Product\Builders\DatabaseProductQueryBuilder;
use Webkul\Product\Contracts\ProductValuesRenderer;
use Webkul\Product\Contracts\VariantValueResolver;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Factories\ElasticSearch\Cursor\ResultCursorFactory;
use Webkul\Product\Factories\ProductQueryBuilderFactory;
use Webkul\Product\Filter\FilterManager;
use Webkul\Product\ListingViews\IndividualListingView;
use Webkul\Product\ListingViews\ListingViewRegistry;
use Webkul\Product\Models\VariantStructure;
use Webkul\Product\Normalizer\ProductAttributeValuesNormalizer;
use Webkul\Product\Repositories\ProductRepository;
use Webkul\Product\Services\AttributeValueNormalizer;
use Webkul\Product\Traits\ReadsRenderedTemplateValues;
use Webkul\Product\Type\AbstractType;

class ProductDataGrid extends DataGrid implements ExportableInterface
{
    use AttributeColumnTrait;
    use ReadsRenderedTemplateValues;

    /**
     * Fallback quick-search fields.
     *
     * @var array<int, string>
     */
    protected const DEFAULT_SEARCH_FIELDS = ['sku', 'name'];

    /**
     * Attribute types the quick search can match.
     *
     * @var array<int, string>
     */
    protected const SEARCHABLE_ATTRIBUTE_TYPES = [AttributeModel::TEXT_TYPE];

    /**
     * Maximum number of quick-search fields.
     */
    protected const MAX_SEARCH_FIELDS = 10;

    /**
     * Prepare query builder.
     *
     * @var object
     */
    protected $prepareQuery;

    /**
     * Primary column.
     *
     * @var string
     */
    protected $primaryColumn = 'product_id';

    protected $sortColumn = 'products.updated_at';

    protected $elasticSearchSortColumn = 'updated_at';

    protected $attributeColumns = [];

    protected ?array $variantStructureCodes = null;

    protected ?ProductValuesRenderer $productValuesRenderer = null;

    protected int $remainingRenderedBytes = ProductValuesRenderer::MAX_READ_RENDERED_BYTES;

    /**
     * Variant counts of the current page's models and sub-models, keyed by product id.
     *
     * @var array<int, array{url: string, total: int, complete: int, scored: int}>
     */
    protected array $variantSummaries = [];

    protected $productQueryBuilder;

    protected $defaultColumns = [
        'sku',
        'image',
        'name',
        'attribute_family',
        'status',
        'type',
        'completeness',
    ];

    /**
     * Filters active on first load. Deliberately independent of the displayed
     * columns: a filter is about what you search by, not about what the grid
     * happens to render. Every one of them is removable, and every other
     * filterable property or attribute is reachable from "Add Filter".
     *
     * @var array<int, string>
     */
    protected $defaultFilters = [
        'sku',
        'parent',
        'attribute_family',
        'type',
        'categories',
        'created_at',
        'updated_at',
    ];

    /**
     * Manageable column.
     */
    protected bool $manageableColumn = true;

    /**
     * Managed columns.
     */
    protected $managedColumns = [];

    /**
     * Constructor for the class.
     *
     * @return void
     */
    public function __construct(
        protected AttributeFamilyRepository $attributeFamilyRepository,
        protected ProductRepository $productRepository,
        protected ChannelRepository $channelRepository,
        protected ProductAttributeValuesNormalizer $valuesNormalizer,
        protected AttributeService $attributeService,
        protected AttributeValueNormalizer $attributeValueNormalizer,
        protected VariantValueResolver $variantValueResolver,
    ) {}

    public function prepareQueryBuilder()
    {
        $grammar = DB::rawQueryGrammar();

        $familyNameColumn = DB::getQueryGrammar()->wrap('attribute_family_name.name');

        $familyCodeColumn = DB::getQueryGrammar()->wrap('af.code');

        $builder = $this->filtersByDescendants()
            ? app()->makeWith(DatabaseProductQueryBuilder::class, ['filterManager' => app()->makeWith(FilterManager::class, ['useElasticsearch' => false])])
            : ProductQueryBuilderFactory::make();

        $this->prepareQuery = $builder->prepareQueryBuilder();

        $queryBuilder = $this->prepareQuery->getQueryManager();

        $queryBuilder->leftJoin('attribute_family_translations as attribute_family_name', function ($join) {
            $join->on('attribute_family_name.attribute_family_id', '=', 'af.id')
                ->where('attribute_family_name.locale', '=', core()->getRequestedLocaleCode());
        })
            ->leftJoin('products as grandparent_products', 'parent_products.parent_id', '=', 'grandparent_products.id')
            ->select(
                'products.sku',
                'products.id as product_id',
                'products.parent_id',
                'products.status',
                'products.type',
                'products.created_at',
                'products.updated_at',
                'parent_products.sku as parent',
                'grandparent_products.sku as grandparent',
                DB::raw(
                    "(CASE
                        WHEN {$familyNameColumn} IS NULL
                            OR {$grammar->length("TRIM({$familyNameColumn})")} < 1
                        THEN {$grammar->concat("'['", $familyCodeColumn, "']'")}
                        ELSE {$familyNameColumn}
                    END) as attribute_family"
                ),
                'products.values as raw_values',
                'products.avg_completeness_score as completeness',
            );

        return $queryBuilder;
    }

    /**
     * Property column list.
     *
     * @return array
     */
    public function getPropertyColumns()
    {
        $scoreThresholds = app(ScoreThresholds::class);

        return [
            'sku' => [
                'index'      => 'sku',
                'label'      => $this->getSkuAttributeTranslation(),
                'type'       => 'string',
                'searchable' => true,
                'filterable' => true,
                'sortable'   => true,
                'subtitle'   => 'sku_lineage',
            ],
            'attribute_family' => [
                'index'   => 'attribute_family',
                'label'   => trans('admin::app.catalog.products.index.datagrid.attribute-family'),
                'type'    => 'dropdown',
                'options' => [
                    'type'     => 'searchable',
                    'route'    => route('admin.catalog.options.fetch-all'),
                    'track_by' => 'id',
                    'label_by' => 'code',
                    'params'   => [
                        'entityName' => 'attribute_family',
                    ],
                ],
                'searchable'       => false,
                'filterable'       => true,
                'sortable'         => true,
                'removable_filter' => true,
            ],
            'status' => [
                'index'            => 'status',
                'label'            => trans('admin::app.catalog.products.index.datagrid.status'),
                'type'             => 'boolean',
                'searchable'       => false,
                'filterable'       => true,
                'sortable'         => true,
                'removable_filter' => true,
                'options'          => [
                    'type'   => 'basic',
                    'params' => [
                        'options' => [
                            [
                                'label' => trans('admin::app.common.enable'),
                                'value' => 1,
                            ], [
                                'label' => trans('admin::app.common.disable'),
                                'value' => 0,
                            ],
                        ],
                    ],
                ],
                'closure' => function ($row) {
                    return $row->status
                        ? "<span class='label-active'>".trans('admin::app.common.enable').'</span>'
                        : "<span class='label-info'>".trans('admin::app.common.disable').'</span>';
                },
            ],
            'parent' => [
                'index'      => 'parent',
                'label'      => trans('admin::app.catalog.products.index.datagrid.parent'),
                'type'       => 'string',
                'searchable' => false,
                'filterable' => true,
                'sortable'   => true,
            ],
            'product_id' => [
                'index'      => 'product_id',
                'label'      => trans('admin::app.catalog.products.index.datagrid.id'),
                'type'       => 'integer',
                'searchable' => false,
                'filterable' => true,
                'sortable'   => true,
            ],

            'type' => [
                'index'   => 'type',
                'label'   => trans('admin::app.catalog.products.index.datagrid.type'),
                'type'    => 'dropdown',
                'options' => [
                    'type' => 'basic',

                    'params' => [
                        'options' => collect(config('product_types'))
                            ->map(fn ($type) => ['label' => trans($type['name']), 'value' => $type['key']])
                            ->values()
                            ->toArray(),
                    ],
                ],
                'closure'          => fn ($row) => trans('product::app.type.'.$row->type),
                'searchable'       => false,
                'filterable'       => true,
                'sortable'         => true,
                'removable_filter' => true,
            ],

            'variant_count' => [
                'index'      => 'variant_count',
                'label'      => trans('admin::app.catalog.products.index.datagrid.variants'),
                'type'       => 'string',
                'searchable' => false,
                'filterable' => false,
                'sortable'   => false,
                'closure'    => fn (object $row): string => $this->renderVariantSummary($row),
            ],

            'listing_view' => [
                'index'   => 'listing_view',
                'label'   => trans('product::app.listing-view.title'),
                'type'    => 'dropdown',
                'options' => [
                    'type'   => 'basic',
                    'params' => [
                        'options' => app(ListingViewRegistry::class)->options(),
                    ],
                ],
                'searchable' => false,
                'filterable' => true,
                'sortable'   => false,
                'in_toolbar' => true,
            ],

            'created_at' => ProductPropertyFilters::get(ProductPropertyFilters::CREATED_AT),

            'updated_at' => ProductPropertyFilters::get(ProductPropertyFilters::UPDATED_AT) + [
                'closure' => function ($row) {
                    return core()->formatDateWithTimeZone($row->updated_at, 'Y-m-d H:i:s');
                },
            ],

            'categories' => ProductPropertyFilters::get(ProductPropertyFilters::CATEGORIES),

            'completeness' => ProductPropertyFilters::get(ProductPropertyFilters::COMPLETENESS) + [
                'closure' => function (object $row) use ($scoreThresholds): string {
                    if ($row->completeness === null) {
                        return '<span class="label-info break-words">'.trans('completeness::app.catalog.products.index.datagrid.missing-completeness-setting').'</span>';
                    }

                    $rounded = round((float) $row->completeness);

                    $score = number_format($rounded);

                    $bgClass = match ($scoreThresholds->level($rounded)) {
                        ScoreLevel::Success => 'pill-high',
                        ScoreLevel::Warning => 'pill-medium',
                        ScoreLevel::Danger  => 'pill-low',
                    };

                    return $this->scorePill($score.'%', $bgClass);
                },
            ],
        ];
    }

    /**
     * @return void
     */
    public function prepareColumns()
    {
        $this->managedColumns = request()->input('managedColumns', []);
        $this->defaultColumns = ! empty($this->managedColumns)
            ? $this->managedColumns
            : $this->defaultColumns;

        $propertyColumns = $this->getPropertyColumns();

        foreach ($this->defaultColumns as $column) {
            if (! isset($propertyColumns[$column])) {
                $this->prepareAttributeColumns($column);

                continue;
            }

            $this->addColumn($this->withFilterDefaults($propertyColumns[$column]));
        }

        $this->addPropertyFilterColumns($propertyColumns);

        $this->addFilterableAttributes();
    }

    /**
     * Expose every filterable property as a filter, whether or not it is a displayed column.
     * Hidden entries are dropped by the table and by "Manage Columns", which both skip
     * `visible === false`, so they only ever surface in the filter list.
     *
     * @param  array<string, array<string, mixed>>  $propertyColumns
     */
    protected function addPropertyFilterColumns(array $propertyColumns): void
    {
        foreach ($propertyColumns as $index => $column) {
            if (in_array($index, $this->defaultColumns, true)) {
                continue;
            }

            if (empty($column['filterable'])) {
                continue;
            }

            unset($column['closure']);

            $column['visible'] = false;

            $this->addColumn($this->withFilterDefaults($column));
        }
    }

    /**
     * A filter is on by default only when listed in `$defaultFilters`, and is always
     * removable so the "Add Filter" list stays the single way back to it.
     *
     * @param  array<string, mixed>  $column
     * @return array<string, mixed>
     */
    protected function withFilterDefaults(array $column): array
    {
        if (empty($column['filterable'])) {
            return $column;
        }

        $column['default_filter'] = in_array($column['index'], $this->defaultFilters, true);
        $column['removable_filter'] = true;

        return $column;
    }

    public function prepareAttributeColumns($column)
    {
        $attribute = $this->attributeService->findAttributeByCode($column);

        if (! $attribute) {
            return;
        }

        $this->attributeColumns[$column] = ['is_filterable' => $attribute->is_filterable];

        $this->addColumn($this->buildColumnDefinition($attribute));
    }

    protected function addFilterableAttributes(): void
    {
        $requestedCodes = $this->getRequestedFilterAttributeCodes();

        if (empty($requestedCodes)) {
            return;
        }

        $filterableAttributes = app(AttributeRepository::class)
            ->where('is_filterable', true)
            ->whereIn('code', $requestedCodes)
            ->get();

        foreach ($filterableAttributes as $attribute) {
            $this->attributeColumns[$attribute->code] = ['is_filterable' => true];

            $columnDefinition = $this->buildColumnDefinition($attribute);
            $columnDefinition['visible'] = false;

            $this->addColumn($columnDefinition);
        }
    }

    protected function getRequestedFilterAttributeCodes(): array
    {
        $filters = request()->input('filters', []);

        if (! is_array($filters)) {
            return [];
        }

        $excludedCodes = array_merge(
            ['all', 'indices', 'channel', 'locale'],
            $this->defaultColumns,
            array_keys($this->attributeColumns),
            array_keys($this->getPropertyColumns()),
        );

        return array_values(array_filter(
            array_diff(array_keys($filters), $excludedCodes),
            fn (mixed $code): bool => is_string($code),
        ));
    }

    /**
     * @return void
     */
    public function prepareActions()
    {
        $scope = array_filter([
            'channel' => core()->getRequestedChannelCode(false),
            'locale'  => core()->getRequestedLocaleCode('locale', false),
        ]);

        if (bouncer()->hasPermission('catalog.products.edit')) {
            $this->addAction([
                'index'  => 'edit',
                'icon'   => 'icon-edit',
                'title'  => trans('admin::app.catalog.products.index.datagrid.edit'),
                'method' => 'GET',
                'url'    => fn (object $row): string => route('admin.catalog.products.edit', [
                    'id' => $row->product_id,
                    ...$scope,
                ]),
            ]);
        }

        if (bouncer()->hasPermission('catalog.products.copy')) {
            $this->addAction([
                'index'  => 'copy',
                'icon'   => 'icon-copy',
                'title'  => trans('admin::app.catalog.products.index.datagrid.copy'),
                'method' => 'POST',
                'url'    => fn (object $row): string => route('admin.catalog.products.copy', [
                    'id' => $row->product_id,
                    ...$scope,
                ]),
            ]);
        }

        if (bouncer()->hasPermission('catalog.products.delete')) {
            $this->addAction([
                'icon'   => 'icon-delete',
                'index'  => 'delete',
                'title'  => trans('admin::app.catalog.products.index.datagrid.delete'),
                'method' => 'DELETE',
                'url'    => fn (object $row): string => route('admin.catalog.products.delete', $row->product_id),
            ]);
        }
    }

    /**
     * @return void
     */
    public function prepareMassActions()
    {
        if (bouncer()->hasPermission('catalog.products.bulk_edit')) {
            $this->addMassAction([
                'title'               => trans('admin::app.catalog.products.bulk-edit.action'),
                'url'                 => route('admin.catalog.products.bulkedit.filters'),
                'method'              => 'POST',
                'supports_select_all' => true,
                'options'             => ['actionType' => 'redirect', 'modal' => 'open-bulk-edit-modal'],
            ]);
        }

        if (bouncer()->hasPermission('catalog.products.mass_update')) {
            $this->addMassAction([
                'title'               => trans('admin::app.catalog.products.index.datagrid.update-status'),
                'url'                 => route('admin.catalog.products.mass_update'),
                'method'              => 'POST',
                'supports_select_all' => true,
                'options'             => [
                    [
                        'label' => trans('admin::app.catalog.products.index.datagrid.active'),
                        'value' => true,
                    ],
                    [
                        'label' => trans('admin::app.catalog.products.index.datagrid.disable'),
                        'value' => false,
                    ],
                ],
            ]);
        }

        if (bouncer()->hasPermission('catalog.products.mass_delete')) {
            $this->addMassAction([
                'title'               => trans('admin::app.catalog.products.index.datagrid.delete'),
                'url'                 => route('admin.catalog.products.mass_delete'),
                'method'              => 'POST',
                'supports_select_all' => true,
                'options'             => ['actionType' => 'delete'],
            ]);
        }
    }

    /**
     * The product grid selects from `products`, so `productIds` can narrow it to specific rows.
     */
    protected function supportsProductIdScope(): bool
    {
        return true;
    }

    /**
     * Resolve two-level family membership in SQL without expanding IDs into search terms.
     */
    private function filtersByDescendants(): bool
    {
        return request()->input('filters.listing_view') === [IndividualListingView::CODE]
            && ! empty(request()->input('filters.parent'));
    }

    public function processRequest(): void
    {
        if (! config('elasticsearch.enabled') || $this->filtersByDescendants()) {
            parent::processRequest();

            return;
        }

        $requestedParams = $this->validatedRequest();

        if (! empty($requestedParams['productIds']) && isset($requestedParams['export']) && (bool) $requestedParams['export']) {
            $this->queryBuilder->whereIn('products.id', $requestedParams['productIds']);
            $this->exportData($requestedParams);

            return;
        }

        if (isset($requestedParams['mass_action_ids']) && (bool) $requestedParams['mass_action_ids']) {
            try {
                $this->setElasticSort($requestedParams['sort'] ?? []);
                $this->setElasticFilters($requestedParams['filters'] ?? []);

                $esQuery = $this->prepareQuery->build();

                $matchingParams = $requestedParams;
                $matchingParams['pagination'] = [
                    'page'     => 1,
                    'per_page' => self::MASS_ACTION_ID_LIMIT,
                ];

                $result = ResultCursorFactory::createCursor($esQuery, $matchingParams);

                $this->massActionIds = array_map('intval', $result->getAllIds());
            } catch (\Exception $e) {
                Log::error('Elasticsearch unavailable, falling back to database query: '.$e->getMessage());

                parent::processRequest();
            }

            return;
        }

        try {
            $pagination = $requestedParams['pagination'] ?? [];
            $pagination['per_page'] = $this->resolvePerPage($pagination['per_page'] ?? null);
            $pagination['page'] ??= 1;

            $requestedParams['pagination'] = $pagination;

            $this->setElasticSort($requestedParams['sort'] ?? []);
            $this->setElasticFilters($requestedParams['filters'] ?? []);

            $esQuery = $this->prepareQuery->build();
            $result = ResultCursorFactory::createCursor($esQuery, $requestedParams);

            $ids = $result->getAllIds();
            $total = $result->count();

            /**
             * If the requested page exceeds available data (ES returns no IDs but total > 0),
             * reset to page 1 and re-fetch to avoid showing empty records with a non-zero count.
             */
            if (empty($ids) && $total > 0 && $pagination['page'] > 1) {
                $pagination['page'] = 1;
                $requestedParams['pagination']['page'] = 1;

                $result = ResultCursorFactory::createCursor($esQuery, $requestedParams);
                $ids = $result->getAllIds();
                $total = $result->count();
            }

            $this->queryBuilder->whereIn('products.id', $ids);

            if (! empty($ids)) {
                $this->queryBuilder->orderByRaw(
                    DB::rawQueryGrammar()->orderByField(DB::getQueryGrammar()->wrap('products.id'), $ids)
                );
            }

            if (isset($requestedParams['export']) && (bool) $requestedParams['export']) {
                $this->exportData($requestedParams);

                return;
            }

            $this->paginator = new LengthAwarePaginator(
                $total ? $this->queryBuilder->get() : [],
                $total,
                $pagination['per_page'],
                $pagination['page'],
                [
                    'path'  => request()->url(),
                    'query' => [],
                ]
            );
        } catch (\Exception $e) {
            Log::error('Elasticsearch unavailable, falling back to database query: '.$e->getMessage());
            parent::processRequest();

            return;
        }
    }

    /**
     * {@inheritdoc}
     *
     * Unlike the listing, there is no database fallback when Elasticsearch fails: the fallback
     * query ignores Elasticsearch-built filters, and a mass action must never widen to every product.
     */
    public function getMatchingIds(): LazyCollection
    {
        if (! config('elasticsearch.enabled') || $this->filtersByDescendants()) {
            return parent::getMatchingIds();
        }

        $this->prepareColumns();

        $this->setQueryBuilder();

        $this->setElasticFilters($this->validatedRequest()['filters'] ?? []);

        return MatchingIdCursor::lazy(
            strtolower(config('elasticsearch.prefix').'_products'),
            $this->prepareQuery->build()['query'] ?? [],
            static::MATCHING_IDS_BATCH_SIZE,
        );
    }

    /**
     * {@inheritdoc}
     */
    protected function getPrimaryDatabaseColumn(): string
    {
        return 'products.id';
    }

    /**
     * {@inheritdoc}
     */
    public function processRequestedFilters(array $requestedFilters)
    {
        if (empty($requestedFilters)) {
            return $this->queryBuilder;
        }

        $this->processFilters($requestedFilters);

        return $this->prepareQuery->getQueryManager();
    }

    /**
     * {@inheritdoc}
     */
    public function processRequestedSorting($requestedSort)
    {
        $sortColumn = $requestedSort['column'] ?? null;
        $sortOrder = strtolower(trim((string) ($requestedSort['order'] ?? $this->sortOrder))) === 'asc' ? 'asc' : 'desc';

        if ($sortColumn === null || ! $this->getAttributePathForSort($sortColumn)) {
            $sortColumn = collect($this->columns)
                ->first(fn (Column $column): bool => $column->sortable && $column->index === $sortColumn)
                ?->index ?? $this->sortColumn ?? $this->primaryColumn;
        }

        if ($attributePath = $this->getAttributePathForSort($sortColumn)) {
            $attribute = $this->attributeService->findAttributeByCode($sortColumn);

            $castType = $attribute?->type === 'price' || $this->isNumericColumn($sortColumn)
                ? 'DECIMAL(30,10)'
                : null;

            $jsonCondition = $this->inheritedJsonExtract($attributePath, $attribute);

            if ($castType) {
                return $this->queryBuilder->orderByRaw(
                    $this->numericSortExpression($jsonCondition, $castType)." {$sortOrder}",
                )->orderBy('products.id', $sortOrder);
            }

            return $this->queryBuilder->orderByRaw(
                "LOWER({$jsonCondition}) {$sortOrder}",
            )->orderBy('products.id', $sortOrder);
        }

        return $this->queryBuilder->orderBy($sortColumn, $sortOrder);
    }

    /**
     * Build the SQL expression that reads an attribute for sorting the way the grid displays it.
     *
     * Variants do not store values they inherit, so the product's own JSON is NULL for them and
     * ordering by it alone leaves those rows in arbitrary order. The nearest non-null value up
     * the parent chain (own, parent, grandparent) is used instead, matching VariantValueResolver.
     * A template attribute is read from its rendered value first, which already holds what it inherits.
     */
    protected function inheritedJsonExtract(array $attributePath, ?Attribute $attribute = null): string
    {
        $grammar = DB::rawQueryGrammar();
        $prefix = DB::getTablePrefix();

        $this->joinGrandparentForSort();

        $extracts = array_map(
            fn (string $table): string => $grammar->jsonExtract($prefix.$table.'.values', ...$attributePath),
            ['products', 'parent_products', 'grandparent_products']
        );

        if ($attribute?->canHoldTemplate() && $this->joinRenderedTemplateValues($this->queryBuilder, core()->getRequestedChannelCode(), core()->getRequestedLocaleCode())) {
            array_unshift($extracts, $this->renderedTemplateValueExpression($attributePath));
        }

        return 'COALESCE('.implode(', ', $extracts).')';
    }

    /**
     * Cast a JSON-extracted value to a number for ordering.
     *
     * MySQL turns a non-numeric or empty string into 0 with a warning, but PostgreSQL raises an
     * error that would break the whole grid, so there only numeric-looking values are cast and
     * the rest sort as NULL.
     */
    protected function numericSortExpression(string $expression, string $castType): string
    {
        if (DB::getDriverName() === 'pgsql') {
            return "CASE WHEN CAST({$expression} AS TEXT) ~ '^-?[0-9]+(\\.[0-9]+)?$' "
                ."THEN CAST({$expression} AS {$castType}) END";
        }

        return "CAST({$expression} AS {$castType})";
    }

    /**
     * Join the grandparent product once so sub-variants can inherit through two levels.
     */
    protected function joinGrandparentForSort(): void
    {
        foreach ($this->queryBuilder->joins ?? [] as $join) {
            if (str_contains((string) $join->table, 'grandparent_products')) {
                return;
            }
        }

        $this->queryBuilder->leftJoin(
            'products as grandparent_products',
            'parent_products.parent_id',
            '=',
            'grandparent_products.id'
        );
    }

    /**
     * Process request.
     */
    protected function setElasticFilters($params)
    {
        if (empty($params)) {
            return;
        }

        $this->processFilters($params);
    }

    /**
     * Processes the filters applied to the datagrid.
     */
    protected function processFilters(array $params): void
    {
        $context = [
            'locale'  => core()->getRequestedLocaleCode(),
            'channel' => core()->getRequestedChannelCode(),
        ];

        $queryBuilder = $this->prepareQuery->setQueryManager($this->queryBuilder);

        foreach ($params as $attribute => $value) {
            if (in_array($attribute, ['channel', 'locale'])) {
                continue;
            }

            if ($attribute === 'all') {
                $queryBuilder->applySkuOrUnfilteredFilter($this->getSearchFields(), FilterOperators::WILDCARD, $value, $context);

                continue;
            }

            if ($attribute === 'indices') {
                $this->applyFilterValue($queryBuilder, 'product_id', $value, FilterOperators::IN, $context);

                continue;
            }

            if (isset($this->attributeColumns[$attribute]) && ! $this->attributeColumns[$attribute]['is_filterable']) {
                continue;
            }

            [$operator, $value] = $this->getOperatorAndValue($attribute, $value);
            if ($operator) {
                if ($attribute === 'parent' && ($params['listing_view'] ?? []) === [IndividualListingView::CODE]) {
                    $context['include_sub_models'] = true;
                }

                $this->applyFilterValue($queryBuilder, $attribute, $value, $operator, $context);
                unset($context['include_sub_models']);
            }
        }
    }

    /**
     * Resolve the configured quick-search fields to searchable attribute codes.
     *
     * @return array<int, string>
     */
    protected function getSearchFields(): array
    {
        $configured = array_values(array_unique(array_filter(
            (array) config('products.search_fields', static::DEFAULT_SEARCH_FIELDS),
            fn ($code): bool => is_string($code) && $code !== '',
        )));

        if ($configured === []) {
            return static::DEFAULT_SEARCH_FIELDS;
        }

        $attributes = $this->attributeService->findByCodes($configured) ?? [];

        $fields = [];

        foreach ($configured as $code) {
            $attribute = $attributes[$code] ?? null;

            if ($attribute && in_array($attribute->type, static::SEARCHABLE_ATTRIBUTE_TYPES, true)) {
                $fields[] = $code;
            }
        }

        if ($fields === []) {
            return static::DEFAULT_SEARCH_FIELDS;
        }

        $fields = array_values(array_unique(array_merge(
            array_intersect(static::DEFAULT_SEARCH_FIELDS, $fields),
            $fields,
        )));

        return array_slice($fields, 0, static::MAX_SEARCH_FIELDS);
    }

    protected function getOperatorAndValue($attribute, $value)
    {
        $column = array_filter($this->columns, function ($column) use ($attribute) {
            return $column->index === $attribute;
        });

        if (empty($column)) {
            return;
        }

        $column = reset($column);

        if ($column instanceof Column && $condition = $this->getRequestedCondition($value)) {
            return $this->resolveCondition($column, $condition);
        }

        switch ($column->type) {
            case 'datetime_range':
            case 'date_range':
                $operator = FilterOperators::RANGE;
                $value = current($value);
                break;
            case 'price':
                $operator = FilterOperators::EQUAL;
                $value = current($value);
                break;
            case 'image':
            case 'gallery':
            case 'string':
                $operator = FilterOperators::CONTAINS;
                break;
            default:
                $operator = FilterOperators::IN;
                break;
        }

        return [$operator, $value];
    }

    /**
     * Pull the {operator, value, value2, currency} payload sent by an attribute filter,
     * or null when the request uses the plain value format.
     *
     * @return array<array-key, mixed>|null
     */
    protected function getRequestedCondition(mixed $value): ?array
    {
        $condition = is_array($value) ? reset($value) : null;

        if (! is_array($condition) || empty($condition['operator'])) {
            return null;
        }

        return $condition;
    }

    /**
     * Turn an attribute filter's condition into the [operator, value] pair its filter expects.
     *
     * @param  array<array-key, mixed>  $condition
     * @return array{0: FilterOperators|null, 1: mixed}
     */
    protected function resolveCondition(Column $column, array $condition): array
    {
        $operator = is_string($condition['operator'])
            ? FilterOperators::tryFrom($condition['operator'])
            : null;

        if (! $operator) {
            return [null, null];
        }

        $value = $condition['value'] ?? '';

        if (in_array($operator, [FilterOperators::IS_EMPTY, FilterOperators::IS_NOT_EMPTY], true)) {
            return [
                $operator,
                $column->type === 'price' ? [$condition['currency'] ?? '', ''] : [''],
            ];
        }

        if ($column->type === 'price') {
            return [$operator, [$condition['currency'] ?? '', $value, $condition['value2'] ?? '']];
        }

        if ($operator === FilterOperators::RANGE) {
            return [$operator, [$value, $condition['value2'] ?? '']];
        }

        if (in_array($operator, [FilterOperators::IN, FilterOperators::NOT_IN], true)) {
            if (is_array($value)) {
                return [$operator, array_values($value)];
            }

            return [$operator, array_filter(explode(',', is_scalar($value) ? (string) $value : ''))];
        }

        return [$operator, is_array($value) ? array_values($value) : [$value]];
    }

    /**
     * Return applied filters
     */
    public function applyFilterValue(mixed $queryBuilder, mixed $attribute, mixed $values, FilterOperators $operator, array $context = []): void
    {
        $queryBuilder->applyFilter($attribute, $operator, $values, $context);
    }

    /**
     * Process request.
     */
    protected function setElasticSort($params)
    {
        $sort = $params['column'] ?? $this->elasticSearchSortColumn;

        $sortMapping = [
            'type'             => 'type.keyword',
            'sku'              => 'sku',
            'attribute_family' => 'attribute_family_id',
            'product_id'       => 'id',
            'parent'           => 'parent_id',
            'updated_at'       => 'updated_at',
            'created_at'       => 'created_at',
            'status'           => 'status',
        ];

        $sort = $sortMapping[$sort] ?? $this->getAttributePathForSort($sort, 'elasticsearch');

        $sortOrder = strtolower($params['order'] ?? $this->sortOrder) === 'asc' ? 'asc' : 'desc';

        if ($this->isNumericColumn($params['column'] ?? $this->elasticSearchSortColumn)) {
            $this->prepareQuery->orderBy(['_script' => $this->numericScriptSort($sort, $sortOrder)]);

            return;
        }

        $this->prepareQuery->orderBy([
            $sort => [
                'order'         => $sortOrder,
                'missing'       => '_last',
                'unmapped_type' => 'keyword',
            ],
        ]);
    }

    /**
     * Whether the column holds a measurement or a number validated attribute.
     */
    protected function isNumericColumn(?string $code): bool
    {
        $attribute = $code ? $this->attributeService->findAttributeByCode($code) : null;

        return $attribute && (
            $attribute->type === AttributeModel::MEASUREMENT_FIELD_TYPE
            || in_array($attribute->validation, ['numeric', 'number', 'decimal'], true)
        );
    }

    /**
     * Sort a keyword field by its numeric value, keeping rows without a number last in both directions.
     */
    protected function numericScriptSort(string $field, string $order): array
    {
        return [
            'type'   => 'number',
            'order'  => $order,
            'script' => [
                'lang'   => 'painless',
                'source' => 'if (! doc.containsKey(params.field) || doc[params.field].size() == 0) { return params.missing; } '
                    .'try { return Double.parseDouble(doc[params.field].value); } '
                    .'catch (NumberFormatException e) { return params.missing; }',
                'params' => [
                    'field'   => $field,
                    'missing' => $order === 'asc' ? PHP_FLOAT_MAX : -PHP_FLOAT_MAX,
                ],
            ],
        ];
    }

    /**
     *  Process request. sort order by attribute
     */
    protected function getAttributePathForSort($attributeCode, string $searchEngine = 'database')
    {
        $attribute = $this->attributeService->findAttributeByCode($attributeCode);

        if (! $attribute) {
            return null;
        }

        $locale = core()->getRequestedLocaleCode();
        $channel = core()->getRequestedChannel();
        $currencyCode = $channel?->currencies?->first()?->code;
        $channel = $channel->code;

        $attributeType = $attribute->type;

        if ($searchEngine === 'elasticsearch') {
            $path = sprintf(
                'values.%s.%s',
                $attribute->getScope($locale, $channel),
                $attribute->code.'-'.$attributeType
            );

            if ($attributeType === 'textarea' || $attributeType === 'text') {
                $path .= '.keyword';
            }

            if ($attributeType === 'price') {
                $path .= '.'.$currencyCode;
            }

            if ($attributeType === AttributeModel::MEASUREMENT_FIELD_TYPE) {
                $path .= '.base_data';
            }

            return $path;
        }

        $driver = DB::rawQueryGrammar();

        $path = explode('.', $attribute->getScope($locale, $channel));

        $path[] = $attributeCode;

        if ($attributeType === 'price' && $currencyCode) {
            $path[] = $currencyCode;
        }

        if ($attributeType === AttributeModel::MEASUREMENT_FIELD_TYPE) {
            $path[] = 'base_data';
        }

        return $path;
    }

    /**
     * Return formatted rows of data which can be used for exporting the data to a file
     */
    public function getExportableData(array $parameters = []): array|Collection
    {
        $this->queryBuilder = $this->queryBuilder->select(
            'products.sku',
            'products.id as product_id',
            'products.parent_id',
            'products.status',
            'products.type',
            'products.created_at',
            'products.updated_at',
            'parent_products.sku as parent',
            'products.values',
            'products.variant_structure_id',
            'af.code as attribute_family',
            'products.avg_completeness_score as completeness'
        );

        $gridData = ! empty($parameters['productIds'])
            ? $this->queryBuilder->get()
            : $this->queryBuilder->paginate(
                perPage: $this->resolvePerPage($parameters['pagination']['per_page'] ?? null),
                page: $parameters['pagination']['page'] ?? 1
            );

        $exportableData = [];
        $columns = [];

        $channelsAndLocales = $this->getAllChannelsAndLocales();

        $inheritedValues = $this->resolveMergedValuesForPage(
            $gridData instanceof AbstractPaginator ? $gridData->items() : $gridData,
            'values'
        );

        $templateContexts = $this->resolveTemplateContexts($gridData, $inheritedValues);

        $remainingBytes = null;

        foreach ($gridData as $product) {
            $productArray = (array) $product;
            if (! empty($productArray['values']) && is_string($productArray['values'])) {
                $productArray['values'] = json_decode($productArray['values'], true);
            }

            $productValues = $inheritedValues[$productArray['product_id']] ?? $this->getProductValues($productArray);

            $templateContext = $templateContexts[$productArray['product_id']] ?? null;

            unset($productArray[AbstractType::PRODUCT_VALUES_KEY], $productArray['raw_values'], $productArray['completeness'], $productArray['parent_id']);

            foreach ($channelsAndLocales as [$channelCode, $localeCode]) {
                $data = $this->getInitialData($channelCode, $localeCode);

                $scopedValues = $templateContext === null
                    ? $productValues
                    : $this->productValuesRenderer()->renderOwnScope($productValues, $templateContext, $channelCode, $localeCode, $remainingBytes);

                $data += $this->formatProductColumnsData($productArray);
                $data += $this->formatProductValues($scopedValues, $localeCode, $channelCode);

                $columns = $this->getColumnsFromData($data, $columns);

                $exportableData[] = $data;
            }
        }

        return [
            'columns' => $columns,
            'records' => $exportableData,
        ];
    }

    /**
     * Resolve the merged parent and variant values of the rows that hold a template, keyed by product id.
     */
    protected function resolveTemplateContexts(iterable $products, array $inheritedValues = []): array
    {
        $contexts = [];

        foreach ($products as $product) {
            $values = $inheritedValues[$product->product_id] ?? $this->getProductValues(['values' => $product->values]);

            if (! str_contains(json_encode($values, JSON_THROW_ON_ERROR), '{{')) {
                continue;
            }

            $contexts[$product->product_id] = $values;
        }

        return $contexts;
    }

    /**
     * Get the product values renderer instance.
     */
    protected function productValuesRenderer(): ProductValuesRenderer
    {
        return $this->productValuesRenderer ??= app(ProductValuesRenderer::class);
    }

    /**
     * Format product values for quick export
     */
    protected function formatProductValues(array $productValues, string $locale, string $channel)
    {
        $values = $productValues[AbstractType::CHANNEL_LOCALE_VALUES_KEY][$channel][$locale] ?? [];

        $values += $productValues[AbstractType::CHANNEL_VALUES_KEY][$channel] ?? [];

        $values += $productValues[AbstractType::LOCALE_VALUES_KEY][$locale] ?? [];

        $values += $productValues[AbstractType::COMMON_VALUES_KEY] ?? [];

        $values = $this->valuesNormalizer->normalizeAttributes($values, ['forExport' => true]);

        $categories = $productValues[AbstractType::CATEGORY_VALUES_KEY] ?? [];

        $associations = $this->valuesNormalizer->normalizeAssociations($productValues[AbstractType::ASSOCIATION_VALUES_KEY] ?? []);

        return [
            ...$values,
            ...['categories' => implode(', ', $categories)],
            ...$associations,
        ];
    }

    /**
     * get channel and locales as iterable
     */
    protected function getAllChannelsAndLocales(): array
    {
        $pairs = [];

        foreach ($this->channelRepository->with('locales')->all() as $channel) {
            foreach ($channel->locales as $locale) {
                $pairs[] = [$channel->code, $locale->code];
            }
        }

        return $pairs;
    }

    /**
     * Add Channel and locale columns to export data
     */
    protected function getInitialData(string $channelCode, string $localeCode): array
    {
        return [
            'channel' => $channelCode,
            'locale'  => $localeCode,
        ];
    }

    /**
     * All the records columns are used to generate a total number of columns
     */
    protected function getColumnsFromData(array $data, array $columns): array
    {
        return array_unique(array_merge($columns, array_keys($data)));
    }

    /**
     * Returns product values section from the product array
     */
    protected function getProductValues(array $product): array
    {
        $values = $product[AbstractType::PRODUCT_VALUES_KEY] ?? null;

        if (empty($values)) {
            return [];
        }

        if (is_array($values)) {
            return $values;
        }

        return is_string($values) ? (json_decode($values, true) ?? []) : [];
    }

    /**
     * Set File name to be used during quick export
     */
    protected function getExportFileName(): string
    {
        return 'products';
    }

    /**
     * Process product table columns data
     */
    protected function formatProductColumnsData(array $productArray): array
    {
        $productArray['status'] = $productArray['status'] ? 'true' : 'false';

        $structureId = $productArray['variant_structure_id'] ?? null;

        $productArray['variant_structure'] = $structureId
            ? ($this->getVariantStructureCodes()[$structureId] ?? null)
            : null;

        unset($productArray['product_id']);
        unset($productArray['created_at']);
        unset($productArray['updated_at']);
        unset($productArray['variant_structure_id']);

        return $productArray;
    }

    /**
     * Variant structure codes keyed by id, loaded once per export.
     *
     * @return array<int, string>
     */
    protected function getVariantStructureCodes(): array
    {
        return $this->variantStructureCodes ??= VariantStructure::query()
            ->pluck('code', 'id')
            ->all();
    }

    public function formatData(): array
    {
        $paginator = $this->paginator->toArray();
        /**
         * TODO: need to handle this...
         */
        foreach ($this->columns as $column) {
            $column->input_type = $column->getFormInputType();

            $column->options = $column->getFormOptions();
        }

        $mergedValuesByProductId = $this->resolveMergedValuesForPage($paginator['data']);

        $this->remainingRenderedBytes = ProductValuesRenderer::MAX_READ_RENDERED_BYTES;

        $valuesByProductId = collect($paginator['data'])
            ->mapWithKeys(fn (object $record): array => [
                $record->product_id => $mergedValuesByProductId[$record->product_id] ?? $this->decodeRawValues($record),
            ])
            ->all();

        if ($this->attributeColumns !== []) {
            $this->productValuesRenderer()->preloadOptionLabels($valuesByProductId);
        }
        $this->variantSummaries = $this->isColumnDisplayed('variant_count')
            ? $this->resolveVariantSummariesForPage($paginator['data'])
            : [];

        foreach ($paginator['data'] as $record) {
            $values = $valuesByProductId[$record->product_id];

            $record = $this->sanitizeRow($record);

            $record->sku_lineage = $this->skuLineage($record);

            foreach ($this->columns as $column) {
                if (isset($this->attributeColumns[$column->index])) {
                    continue;
                }

                if ($closure = $column->closure) {
                    $record->{$column->index} = $closure($record);

                    $record->is_closure = true;
                }
            }

            $this->processRawValues($record, $values);

            unset($record->parent_id, $record->grandparent);

            $record->actions = [];

            foreach ($this->actions as $index => $action) {
                $getUrl = $action->url;

                $record->actions[] = [
                    'index'         => ! empty($action->index) ? $action->index : 'action_'.$index + 1,
                    'icon'          => $action->icon,
                    'title'         => $action->title,
                    'method'        => $action->method,
                    'url'           => $getUrl($record),
                    'frontend_view' => $action?->frontendView,
                ];
            }
        }

        return [
            'id'                 => Crypt::encryptString(get_called_class()),
            'columns'            => $this->columns,
            'actions'            => $this->actions,
            'mass_actions'       => $this->massActions,
            'search_placeholder' => __($this->searchPlaceholder),
            'records'            => $paginator['data'],
            'meta'               => [
                'primary_column'       => $this->primaryColumn,
                'select_all_enabled'   => $this->enableSelectAll,
                'mass_action_id_limit' => static::MASS_ACTION_ID_LIMIT,
                'default_order'        => $this->sortColumn,
                'from'                 => $paginator['from'],
                'to'                   => $paginator['to'],
                'total'                => $paginator['total'],
                'per_page_options'     => static::PER_PAGE_OPTIONS,
                'per_page'             => $paginator['per_page'],
                'current_page'         => $paginator['current_page'],
                'last_page'            => $paginator['last_page'],
                'default_filters'      => $this->defaultFilters,
                'managedColumn'        => [
                    'enabled' => $this->manageableColumn,
                    'columns' => $this->managedColumns,
                    'route'   => route('admin.datagrid.available_columns'),
                ],
            ],
        ];
    }

    /**
     * A common attribute set only on a row's ancestor (root parent, or a
     * variant group one level below it) must still surface as that row's
     * value in the grid. Delegates the batched, per-page ancestor-chain walk
     * to `VariantValueResolver::resolveBatch()` -- shared with the AdminApi
     * and export paths so there is one merge implementation, not several.
     *
     * `$valuesKey` is `raw_values` for grid page rows and `values` for export rows.
     *
     * @return array<int, array>
     */
    protected function resolveMergedValuesForPage(iterable $records, string $valuesKey = 'raw_values'): array
    {
        $rows = collect($records)->map(fn (object $record): array => [
            'id'        => $record->product_id,
            'parent_id' => $record->parent_id ?? null,
            'values'    => $record->{$valuesKey} ?? null,
        ]);

        return $this->variantValueResolver->resolveBatch($rows);
    }

    /**
     * Load the variant counts of the page's models and sub-models in one batch.
     *
     * @return array<int, array{url: string, total: int, complete: int, scored: int}>
     */
    protected function resolveVariantSummariesForPage(iterable $records): array
    {
        $parents = collect($records)
            ->filter(fn (object $record): bool => in_array($record->type ?? null, ProductType::VARIANT_PARENT_VALUES, true));

        $parentSkus = $parents
            ->mapWithKeys(fn (object $record): array => [(int) $record->product_id => (string) $record->sku])
            ->all();

        $summaries = [];

        foreach ($this->productRepository->getVariantSummaries(array_keys($parentSkus), app(ScoreThresholds::class)->greenFrom()) as $productId => $summary) {
            $summaries[$productId] = [
                'url' => $this->variantsUrl($parentSkus[$productId]),
            ] + $summary;
        }

        return $summaries;
    }

    /**
     * Link to the sellable descendants of a single model.
     */
    protected function variantsUrl(string $sku): string
    {
        return route('admin.catalog.products.index').'?filters[parent][]='.rawurlencode($sku)
            .'&filters[listing_view][]='.IndividualListingView::CODE;
    }

    /**
     * Render the variant count of a model or sub-model as a link to its children.
     */
    protected function renderVariantSummary(object $row): string
    {
        $summary = $this->variantSummaries[(int) $row->product_id] ?? null;

        if ($summary === null) {
            return '';
        }

        $url = $summary['url'];

        if ($summary['scored'] === 0) {
            return '<a href="'.e($url).'" class="whitespace-nowrap text-primary-600 hover:underline dark:text-primary-400" title="'
                .e(trans('admin::app.catalog.products.index.datagrid.view-variants')).'">'
                .e(trans_choice('admin::app.catalog.products.index.datagrid.variants-count', $summary['total'], ['count' => $summary['total']])).'</a>';
        }

        $levelClass = match (true) {
            $summary['complete'] >= $summary['total'] => 'pill-high',
            $summary['complete'] === 0                => 'pill-low',
            default                                   => 'pill-medium',
        };

        $title = trans('admin::app.catalog.products.index.datagrid.variants-complete', [
            'complete' => $summary['complete'],
            'total'    => $summary['total'],
        ]);

        return '<a href="'.e($url).'" title="'.e($title).'">'
            .$this->scorePill($summary['complete'].'/'.$summary['total'], $levelClass, '').'</a>';
    }

    /**
     * Render a coloured score pill, shared by the completeness and variant columns.
     */
    protected function scorePill(string $text, string $levelClass, string $widthClass = 'w-10'): string
    {
        return '<span class="inline-flex items-center justify-center text-center px-2 py-1 '.$widthClass.' rounded-md text-xs fon-base text-white '.$levelClass.'">'
            .e($text).'</span>';
    }

    /**
     * The row's parent chain (e.g. "MODEL / SUB-MODEL"), shown under the SKU to tell a variant apart.
     */
    protected function skuLineage(object $row): ?string
    {
        $lineage = array_filter(
            [$row->grandparent ?? null, $row->parent ?? null],
            fn (mixed $sku): bool => is_string($sku) && $sku !== '',
        );

        return $lineage === [] ? null : implode(' / ', $lineage);
    }

    /**
     * Whether the column is among the displayed ones.
     */
    protected function isColumnDisplayed(string $index): bool
    {
        foreach ($this->columns as $column) {
            if ($column->index === $index && $column->visible) {
                return true;
            }
        }

        return false;
    }

    /**
     * Decode the row's stored values before the row is sanitized, since stripping
     * tags from the encoded JSON corrupts it whenever a value contains "<".
     */
    protected function decodeRawValues(object $record): ?array
    {
        $rawValues = $record->raw_values ?? null;

        if (! is_string($rawValues) || $rawValues === '') {
            return null;
        }

        $decoded = json_decode($rawValues, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Process raw values and update record.
     *
     * @param  array|null  $mergedValues  The row's `values`, already merged with its
     *                                    ancestor chain by `resolveMergedValuesForPage()`.
     *                                    Falls back to the row's own `raw_values` when
     *                                    absent (e.g. a row with no parent).
     */
    protected function processRawValues(object &$record, ?array $mergedValues = null): void
    {
        if (empty($this->attributeColumns)) {
            return;
        }

        $locale = core()->getRequestedLocaleCode();
        $channel = core()->getRequestedChannelCode();

        $rawValues = $mergedValues ?? json_decode($record->raw_values ?? '', true);

        if (is_array($rawValues)) {
            $rawValues = $this->productValuesRenderer()->renderScope($rawValues, $channel, $locale, $this->remainingRenderedBytes);
        }

        $values = $this->attributeValueNormalizer->normalize($rawValues, [
            'locale'                 => $locale,
            'channel'                => $channel,
            'format'                 => 'datagrid',
            'processed_on_attribute' => ! empty($this->attributeColumns) ?? false,
            'attribute_codes'        => array_keys($this->attributeColumns),
        ]);

        unset($record->raw_values);

        foreach ($this->columns as $column) {
            $code = $column->index;
            if (! isset($this->attributeColumns[$code])) {
                continue;
            }

            $value = $values[$code] ?? null;
            if ($closure = $column->closure) {
                $record->{$column->index} = $closure($value, $record);

                continue;
            }

            $attribute = $this->attributeService->findAttributeByCode($code);

            if ($this->isSwatchAttribute($attribute)) {
                $record->{$code} = $this->processSwatchAttribute($attribute, $value, $record, $code);

                continue;
            }

            $record->{$code} = $this->stripHtmlTags($value);
        }
    }

    protected function exportData(array $requestedParams): void
    {
        $this->exportable = true;

        $gridData = $this instanceof ExportableInterface ? $this->getExportableData($requestedParams) : $this->queryBuilder->get();

        $this->setExportFile($gridData, $requestedParams['format']);
    }

    private function getSkuAttributeTranslation(): string
    {
        $skuAttributeTranslation = $this->attributeService->findAttributeByCode('sku')?->name;

        return ! empty($skuAttributeTranslation)
            ? $skuAttributeTranslation
            : trans('admin::app.catalog.products.index.datagrid.sku');
    }

    protected function processSwatchAttribute($attribute, $value, $record, string $code)
    {
        $mapSwatch = function ($optionValue) use ($attribute) {
            if (! $optionValue) {
                return null;
            }

            $cleanValue = trim($optionValue, '[]');

            $option = $attribute->options()
                ->where(function ($q) use ($cleanValue) {
                    $q->where('code', $cleanValue)
                        ->orWhereHas('translations', function ($q2) use ($cleanValue) {
                            $q2->where('label', $cleanValue)
                                ->where('locale', core()->getRequestedLocaleCode());
                        });
                })
                ->first();

            if (! $option) {
                return null;
            }

            $swatchValue = $option->swatch_value
                ? "storage/{$option->swatch_value}"
                : null;

            $imageUrl = ($swatchValue && file_exists(public_path($swatchValue)))
                ? asset($swatchValue)
                : unopim_asset('images/product-placeholders/front.svg');

            return $attribute->swatch_type === 'color'
                ? "<div style='background-color: {$option->swatch_value};' class='w-[25px] h-[25px] flex-shrink-0 rounded-md border border-gray-200 dark:border-gray-800 inline-block'></div>"
                : "<img src='".$imageUrl."' alt='".e($optionValue)."' class='w-[46px] h-[46px] flex-shrink-0 rounded-lg border border-gray-300 shadow-sm object-cover inline-block' />";
        };

        if ($attribute->type === 'multiselect') {
            if (is_string($value)) {
                $value = explode(',', $value);
            }

            return is_array($value)
                ? implode(' ', array_map($mapSwatch, $value))
                : $mapSwatch($value);
        }

        $swatchHtml = is_array($value)
            ? array_map($mapSwatch, $value)
            : $mapSwatch($value);

        return "<div class='flex flex-wrap items-center gap-2 min-w-0'>".$swatchHtml.'</div>';
    }

    protected function isSwatchAttribute($attribute): bool
    {
        return $attribute
            && in_array($attribute->type, ['select', 'multiselect'], true)
            && in_array($attribute->swatch_type, ['color', 'image'], true);
    }
}
