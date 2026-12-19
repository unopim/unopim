<?php

namespace Webkul\DataGrid;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Webkul\Admin\Exports\DataGridExport;
use Webkul\DataGrid\Contracts\ExportableInterface;
use Webkul\DataGrid\Enums\ColumnTypeEnum;

abstract class DataGrid
{
    /**
     * Upper bound on the number of ids a single "select all matching" request will resolve.
     * Guards against unbounded payloads and stays within Elasticsearch's default result window.
     */
    const MASS_ACTION_ID_LIMIT = 10000;

    /**
     * The page sizes the grid toolbar offers; the largest is also the most a request may ask for.
     *
     * @var list<int>
     */
    public const array PER_PAGE_OPTIONS = [10, 20, 30, 40, 50];

    /**
     * The most rows a page number may skip, so a request cannot ask for an arbitrarily deep offset.
     */
    public const int MAX_PAGE_OFFSET = 10_000_000;

    /**
     * Rows fetched per round trip while streaming the ids behind a "select all matching" mass action.
     */
    const MATCHING_IDS_BATCH_SIZE = 1000;

    protected const HTML_TAG_PATTERN = '/<!--.*?-->|<\/?[a-z][a-z0-9-]*(?:\s[^<>]*)?\/?>/is';

    /**
     * Primary column.
     *
     * @var string
     */
    protected $primaryColumn = 'id';

    /**
     * Whether the grid offers the "select all matching records across pages" option.
     * Grids where a whole-result-set mass action is unsafe or meaningless can disable it.
     */
    protected bool $enableSelectAll = true;

    /**
     * Whether non-closure columns render as escaped text (the shared datagrid table's v-text cells).
     * Such grids show a stored "<" (e.g. "Washer <5mm thick") and drop only real HTML tags; keep it
     * false for a grid whose view prints plain columns with v-html.
     */
    protected bool $plainTextColumns = false;

    /**
     * Default sort column of datagrid.
     *
     * @var ?string
     */
    protected $sortColumn;

    /**
     * Default sort order of datagrid.
     *
     * @var string
     */
    protected $sortOrder = 'desc';

    /**
     * Default items per page.
     *
     * @var int
     */
    protected $itemsPerPage = 10;

    /**
     * Columns.
     *
     * @var array
     */
    protected $columns = [];

    /**
     * Actions.
     *
     * @var array
     */
    protected $actions = [];

    /**
     * Mass action.
     *
     * @var array
     */
    protected $massActions = [];

    /**
     * Query builder instance.
     *
     * @var object
     */
    protected $queryBuilder;

    /**
     * Search Placeholder
     *
     * @var string
     */
    protected $searchPlaceholder = 'admin::app.components.datagrid.toolbar.search.title';

    /**
     * Paginator instance.
     */
    protected LengthAwarePaginator $paginator;

    /**
     * Exportable.
     */
    protected bool $exportable = false;

    /**
     * Every matching primary-key value for the current filter/search context.
     *
     * Populated only when the request asks for a "select all matching" id list,
     * so mass actions can act on the whole filtered set rather than one page.
     *
     * @var ?array<int, mixed>
     */
    protected ?array $massActionIds = null;

    /**
     * Export meta information.
     */
    protected mixed $exportFile = null;

    /**
     * Prepare query builder.
     */
    abstract public function prepareQueryBuilder();

    /**
     * Prepare columns.
     */
    abstract public function prepareColumns();

    /**
     * Prepare actions.
     */
    public function prepareActions() {}

    /**
     * Prepare mass actions.
     */
    public function prepareMassActions() {}

    /**
     * Get columns.
     */
    public function getColumns(): array
    {
        return $this->columns;
    }

    /**
     * Get actions.
     */
    public function getActions(): array
    {
        return $this->actions;
    }

    /**
     * Get mass actions.
     */
    public function getMassActions(): array
    {
        return $this->massActions;
    }

    /**
     * Add column.
     *
     * @param  array<string, mixed>  $column
     */
    public function addColumn(array $column): void
    {
        $this->columns[] = new Column(
            index: $column['index'],
            label: $column['label'],
            type: $column['type'],
            options: $column['options'] ?? null,
            searchable: $column['searchable'],
            filterable: $column['filterable'],
            sortable: $column['sortable'],
            closure: $column['closure'] ?? null,
            visible: $column['visible'] ?? true,
            attribute_type: isset($column['attribute_type']) && is_string($column['attribute_type']) ? $column['attribute_type'] : null,
            operators: isset($column['operators']) && is_array($column['operators']) ? array_values($column['operators']) : null,
            filter_label: isset($column['filter_label']) && is_string($column['filter_label']) ? $column['filter_label'] : null,
            default_filter: (bool) ($column['default_filter'] ?? true),
            removable_filter: (bool) ($column['removable_filter'] ?? false),
            scope: isset($column['scope']) && is_string($column['scope']) ? $column['scope'] : null,
        );
    }

    /**
     * Add action.
     *
     * @param  array<string, mixed>  $action
     */
    public function addAction(array $action): void
    {
        $this->actions[] = new Action(
            index: $action['index'] ?? '',
            icon: $action['icon'] ?? '',
            title: $action['title'],
            method: $action['method'],
            url: $action['url'],
            frontendView: $action['frontend_view'] ?? '',
            condition: $action['condition'] ?? null,
        );
    }

    /**
     * Add mass action.
     *
     * @param  array<string, mixed>  $massAction
     */
    public function addMassAction(array $massAction): void
    {
        $this->massActions[] = new MassAction(
            icon: $massAction['icon'] ?? '',
            title: $massAction['title'],
            method: $massAction['method'],
            url: $massAction['url'],
            options: $massAction['options'] ?? [],
            supportsSelectAll: (bool) ($massAction['supports_select_all'] ?? false),
        );
    }

    /**
     * Map your filter.
     */
    public function addFilter(string $datagridColumn, mixed $queryColumn): void
    {
        foreach ($this->columns as $column) {
            if ($column->index === $datagridColumn) {
                $column->setDatabaseColumnName($queryColumn);

                break;
            }
        }
    }

    /**
     * Set query builder.
     *
     * @param  mixed  $queryBuilder
     */
    public function setQueryBuilder($queryBuilder = null): void
    {
        $this->queryBuilder = $queryBuilder ?: $this->prepareQueryBuilder();
    }

    /**
     * Validated request.
     */
    public function validatedRequest(): array
    {
        request()->validate([
            'filters'             => ['sometimes', 'required', 'array'],
            'filters.*'           => ['array'],
            'sort'                => ['sometimes', 'required', 'array'],
            'sort.column'         => ['sometimes', 'nullable', 'string', 'max:255'],
            'sort.order'          => ['sometimes', 'nullable', 'in:asc,desc'],
            'pagination'          => ['sometimes', 'required', 'array'],
            'pagination.per_page' => ['sometimes', 'integer', 'min:1'],
            'pagination.page'     => ['sometimes', 'integer', 'min:1'],
            'export'              => ['sometimes', 'required', 'boolean'],
            'format'              => ['required_with:export', 'in:csv,xls,xlsx'],
            'productIds'          => ['sometimes', 'array'],
            'mass_action_ids'     => ['sometimes', 'required', 'boolean'],
        ]);

        $params = request()->only(['filters', 'sort', 'pagination', 'export', 'format', 'productIds', 'mass_action_ids']);

        if (isset($params['pagination']['page'])) {
            $lastPage = intdiv(static::MAX_PAGE_OFFSET, $this->resolvePerPage($params['pagination']['per_page'] ?? null)) + 1;

            $params['pagination']['page'] = min((int) $params['pagination']['page'], $lastPage);
        }

        return $params;
    }

    /**
     * Process all requested filters.
     *
     * @return Builder
     */
    public function processRequestedFilters(array $requestedFilters)
    {
        foreach ($requestedFilters as $requestedColumn => $requestedValues) {
            if ($requestedColumn === 'all') {
                $this->queryBuilder->where(function ($scopeQueryBuilder) use ($requestedValues): void {
                    foreach ($requestedValues as $value) {
                        collect($this->columns)
                            ->filter(fn ($column): bool => $column->searchable && $column->type !== ColumnTypeEnum::BOOLEAN->value)
                            ->each(function (Column $column) use ($scopeQueryBuilder, $value): void {
                                $this->searchColumn($scopeQueryBuilder, $column, (string) $value);
                            });
                    }
                });
            } else {
                $column = collect($this->columns)->first(fn ($c): bool => $c->index === $requestedColumn);

                if (! $column) {
                    continue;
                }

                if ($condition = $this->extractRequestedCondition($requestedValues)) {
                    $this->applyConditionFilter($column, $condition);

                    continue;
                }

                match ($column->type) {
                    ColumnTypeEnum::STRING->value => $this->queryBuilder->where(function ($scopeQueryBuilder) use ($column, $requestedValues): void {
                        foreach ($requestedValues as $value) {
                            $this->searchColumn($scopeQueryBuilder, $column, (string) $value);
                        }
                    }),
                    ColumnTypeEnum::INTEGER->value => $this->queryBuilder->where(function ($scopeQueryBuilder) use ($column, $requestedValues): void {
                        foreach ($requestedValues as $value) {
                            $scopeQueryBuilder->orWhere($column->getDatabaseColumnName(), $value);
                        }
                    }),
                    ColumnTypeEnum::DROPDOWN->value => $this->queryBuilder->where(function ($scopeQueryBuilder) use ($column, $requestedValues): void {
                        foreach ($requestedValues as $value) {
                            $scopeQueryBuilder->orWhere($column->getDatabaseColumnName(), $value);
                        }
                    }),
                    ColumnTypeEnum::DATE_RANGE->value => $this->queryBuilder->where(function ($scopeQueryBuilder) use ($column, $requestedValues): void {
                        foreach ($requestedValues as $value) {
                            $scopeQueryBuilder->whereBetween($column->getDatabaseColumnName(), [
                                ($value[0] ?? '').' 00:00:01',
                                ($value[1] ?? '').' 23:59:59',
                            ]);
                        }
                    }),
                    ColumnTypeEnum::DATE_TIME_RANGE->value => $this->queryBuilder->where(function ($scopeQueryBuilder) use ($column, $requestedValues): void {
                        foreach ($requestedValues as $value) {
                            $scopeQueryBuilder->whereBetween($column->getDatabaseColumnName(), [$value[0] ?? '', $value[1] ?? '']);
                        }
                    }),
                    ColumnTypeEnum::BOOLEAN->value => $this->queryBuilder->where(function ($scopeQueryBuilder) use ($column, $requestedValues): void {
                        foreach ($requestedValues as $value) {
                            $scopeQueryBuilder->orWhere($column->getDatabaseColumnName(), 'LIKE', '%'.DB::rawQueryGrammar()->getBooleanValue($value).'%');
                        }
                    }),
                    default => $this->queryBuilder->where(function ($scopeQueryBuilder) use ($column, $requestedValues): void {
                        foreach ($requestedValues as $value) {
                            $this->searchColumn($scopeQueryBuilder, $column, (string) $value);
                        }
                    }),
                };
            }
        }

        return $this->queryBuilder;
    }

    /**
     * Match the rows whose column contains the value, for the search box and the text filters.
     *
     * Override it to search a column by something other than its stored value.
     */
    protected function searchColumn(Builder|EloquentBuilder $query, Column $column, string $value): void
    {
        $query->orWhereLike($column->getDatabaseColumnName(), '%'.$value.'%', false);
    }

    /**
     * Filters carrying an operator arrive as a single {operator, value, value2}
     * payload rather than a list of plain values.
     *
     * @param  array<array-key, mixed>  $requestedValues
     * @return array<string, mixed>|null
     */
    protected function extractRequestedCondition(array $requestedValues): ?array
    {
        $condition = reset($requestedValues);

        return is_array($condition) && ! empty($condition['operator']) ? $condition : null;
    }

    /**
     * @param  array<string, mixed>  $condition
     */
    protected function applyConditionFilter(Column $column, array $condition): void
    {
        $name = $column->getDatabaseColumnName();
        $value = $condition['value'] ?? '';
        $value2 = $condition['value2'] ?? '';

        match ($condition['operator']) {
            'eq'             => $this->queryBuilder->where($name, $value),
            'neq'            => $this->queryBuilder->where($name, '!=', $value),
            'gt'             => $this->queryBuilder->where($name, '>', $value),
            'gte'            => $this->queryBuilder->where($name, '>=', $value),
            'lt'             => $this->queryBuilder->where($name, '<', $value),
            'lte'            => $this->queryBuilder->where($name, '<=', $value),
            'in_list'        => $this->queryBuilder->whereIn($name, (array) $value),
            'not_in_list'    => $this->queryBuilder->whereNotIn($name, (array) $value),
            'within_range'   => $this->queryBuilder->whereBetween($name, [$value, $value2]),
            'outside_range'  => $this->queryBuilder->whereNotBetween($name, [$value, $value2]),
            'blank'          => $this->queryBuilder->where(fn ($query) => $query->whereNull($name)->orWhere($name, '')),
            'not_blank'      => $this->queryBuilder->whereNotNull($name)->where($name, '!=', ''),
            'missing'        => $this->queryBuilder->where(fn ($query) => $query->whereNull($name)->orWhere($name, 'NOT LIKE', '%'.$value.'%')),
            default          => $this->queryBuilder->where($name, 'LIKE', '%'.$value.'%'),
        };
    }

    /**
     * Process requested sorting.
     *
     * @param  array<string, mixed>  $requestedSort
     * @return Builder
     */
    public function processRequestedSorting(array $requestedSort)
    {
        if (! $this->sortColumn) {
            $this->sortColumn = $this->primaryColumn;
        }

        $sortColumn = collect($this->columns)
            ->first(fn (Column $column): bool => $column->sortable && $column->index === ($requestedSort['column'] ?? null))
            ?->index ?? $this->sortColumn;

        $sortOrder = strtolower((string) ($requestedSort['order'] ?? $this->sortOrder)) === 'asc' ? 'asc' : 'desc';

        return $this->queryBuilder->orderBy($sortColumn, $sortOrder);
    }

    /**
     * Process requested pagination.
     *
     * @param  array<string, mixed>  $requestedPagination
     */
    public function processRequestedPagination(array $requestedPagination): LengthAwarePaginator
    {
        return $this->queryBuilder->paginate(
            $this->resolvePerPage($requestedPagination['per_page'] ?? null),
            ['*'],
            'page',
            $requestedPagination['page'] ?? 1
        );
    }

    /**
     * Resolve the page size to query: the requested one, or the grid default, never above the largest offered option.
     */
    protected function resolvePerPage(mixed $requested): int
    {
        return max(1, min((int) ($requested ?? $this->itemsPerPage), max(static::PER_PAGE_OPTIONS)));
    }

    /**
     * Whether `productIds` may narrow this grid to specific rows of the `products` table.
     * Only grids that select from `products` opt in; every other grid ignores the parameter.
     */
    protected function supportsProductIdScope(): bool
    {
        return false;
    }

    /**
     * Process request.
     *
     * The `export` flag is read with `isset()` plus a bool cast rather than `empty()`, since
     * `validatedRequest()` lets it through as the string "0" or "1".
     */
    public function processRequest(): void
    {
        /**
         * Store all request parameters in this variable; avoid using direct request helpers afterward.
         */
        $requestedParams = $this->validatedRequest();

        if (! empty($requestedParams['productIds']) && $this->supportsProductIdScope()) {
            $this->queryBuilder->whereIn('products.id', $requestedParams['productIds']);
        } else {
            $this->queryBuilder = $this->processRequestedFilters($requestedParams['filters'] ?? []);
            $this->queryBuilder = $this->processRequestedSorting($requestedParams['sort'] ?? []);
        }

        if (isset($requestedParams['export']) && (bool) $requestedParams['export']) {
            $this->exportable = true;

            $gridData = $this instanceof ExportableInterface ? $this->getExportableData($requestedParams) : $this->queryBuilder->get();

            $this->setExportFile($gridData, $requestedParams['format']);

            return;
        }

        /**
         * A "select all matching" request only needs the primary-key values of the whole
         * filtered set, not the paginated, formatted rows. `pluck` on the builder would drop
         * the grid's aliased primary column (e.g. `products.id as product_id`), so resolve the
         * ids from the executed result set instead.
         */
        if (isset($requestedParams['mass_action_ids']) && (bool) $requestedParams['mass_action_ids']) {
            $this->massActionIds = $this->queryBuilder
                ->limit(self::MASS_ACTION_ID_LIMIT)
                ->get()
                ->pluck($this->primaryColumn)
                ->all();

            return;
        }

        $this->paginator = $this->processRequestedPagination($requestedParams['pagination'] ?? []);
    }

    /**
     * Stream the primary key of every record matching the requested filters.
     *
     * Backs "select all matching" mass actions, which carry the grid's filters instead of an
     * id list, so the selection is not bounded by what a single response can hold.
     *
     * @return LazyCollection<int, mixed>
     */
    public function getMatchingIds(): LazyCollection
    {
        $this->prepareColumns();

        $this->setQueryBuilder();

        $this->queryBuilder = $this->processRequestedFilters($this->validatedRequest()['filters'] ?? []);

        return $this->queryBuilder
            ->reorder()
            ->lazyById(static::MATCHING_IDS_BATCH_SIZE, $this->getPrimaryDatabaseColumn(), $this->primaryColumn)
            ->pluck($this->primaryColumn);
    }

    /**
     * @return LazyCollection<int, mixed>
     */
    public function getSelectedIds(): LazyCollection
    {
        $matchingIds = $this->getMatchingIds();

        $excludedIds = array_flip(array_map(strval(...), array_filter((array) request()->input('excluded_indices', []), is_scalar(...))));

        if ($excludedIds === []) {
            return $matchingIds;
        }

        return $matchingIds->reject(fn ($id): bool => isset($excludedIds[(string) $id]));
    }

    /**
     * Build the export rows for the given records, one slice of a queued "select all matching" export.
     *
     * @param  array<int, int|string>  $ids
     * @return array{columns: array<int, string>, records: array<int, array<string, mixed>>}
     */
    public function getExportableRows(array $ids): array
    {
        $this->prepareColumns();

        $this->setQueryBuilder();

        $this->queryBuilder->whereIn($this->getPrimaryDatabaseColumn(), $ids);

        $gridData = $this instanceof ExportableInterface
            ? $this->getExportableData(['productIds' => $ids])
            : $this->queryBuilder->get();

        if (isset($gridData['columns'], $gridData['records']) && is_array($gridData['columns'])) {
            return [
                'columns' => array_values($gridData['columns']),
                'records' => array_map(fn ($record): array => (array) $record, [...$gridData['records']]),
            ];
        }

        $records = collect($gridData)->map(fn ($record): array => (array) $record)->values()->all();

        return [
            'columns' => array_keys($records[0] ?? []),
            'records' => $records,
        ];
    }

    /**
     * Qualified database column behind the primary column, used to page through matching records.
     */
    protected function getPrimaryDatabaseColumn(): string
    {
        $name = collect($this->columns)
            ->first(fn ($column): bool => $column->index === $this->primaryColumn)
            ?->getDatabaseColumnName();

        return is_string($name) ? $name : $this->primaryColumn;
    }

    /**
     * Set export file.
     *
     * @param  Collection  $records
     * @param  string  $format
     */
    public function setExportFile($records, $format = 'csv'): void
    {
        $this->exportFile = Excel::download(new DataGridExport($records), $this->getExportFileName().'.'.$format);
    }

    /**
     * Download export file.
     *
     * @return BinaryFileResponse
     */
    public function downloadExportFile()
    {
        return $this->exportFile;
    }

    /**
     * Format data.
     */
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

        foreach ($paginator['data'] as $record) {
            $storedRecord = clone $record;

            $record = $this->sanitizeRow($record);

            foreach ($this->columns as $column) {
                if ($closure = $column->closure) {
                    $record->{$column->index} = $closure($record);

                    $record->is_closure = true;
                }
            }

            $this->restorePlainTextColumns($record, $storedRecord);

            $record->actions = [];

            foreach ($this->actions as $index => $action) {
                if (is_callable($action->condition) && ! ($action->condition)($record)) {
                    continue;
                }

                $getUrl = $action->url;

                $record->actions[] = [
                    'index'         => empty($action->index) ? 'action_'.$index + 1 : $action->index,
                    'icon'          => $action->icon,
                    'title'         => $action->title,
                    'method'        => $action->method,
                    'url'           => $getUrl($record),
                    'frontend_view' => $action?->frontendView,
                ];
            }
        }

        return [
            'id'                 => Crypt::encryptString(static::class),
            'columns'            => $this->columns,
            'actions'            => $this->actions,
            'mass_actions'       => $this->massActions,
            'search_placeholder' => __($this->searchPlaceholder),
            'records'            => $paginator['data'],
            'meta'               => [
                'primary_column'       => $this->primaryColumn,
                'select_all_enabled'   => $this->enableSelectAll,
                'mass_action_id_limit' => static::MASS_ACTION_ID_LIMIT,
                'from'                 => $paginator['from'],
                'to'                   => $paginator['to'],
                'total'                => $paginator['total'],
                'per_page_options'     => static::PER_PAGE_OPTIONS,
                'per_page'             => $paginator['per_page'],
                'current_page'         => $paginator['current_page'],
                'last_page'            => $paginator['last_page'],
            ],
        ];
    }

    /**
     * Prepare all the setup for datagrid.
     */
    public function prepare(): void
    {
        $this->prepareColumns();

        $this->prepareActions();

        $this->prepareMassActions();

        $this->setQueryBuilder();

        $this->processRequest();
    }

    /**
     * Show plain-text columns as stored minus real HTML tags; closure columns keep the fully sanitized row.
     */
    protected function restorePlainTextColumns(object $record, object $storedRecord): void
    {
        if (! $this->plainTextColumns) {
            return;
        }

        foreach ($this->columns as $column) {
            $index = $column->index;

            if ($column->closure || ! is_string($storedRecord->{$index} ?? null)) {
                continue;
            }

            $record->{$index} = $this->stripHtmlTags($storedRecord->{$index});
        }
    }

    /**
     * Remove only well-formed HTML tags and comments, so a stray "<" such as "<5mm" stays visible.
     */
    protected function stripHtmlTags(mixed $value): mixed
    {
        return is_string($value) ? (preg_replace(self::HTML_TAG_PATTERN, '', $value) ?? $value) : $value;
    }

    /**
     * Prepare all the setup for datagrid.
     */
    public function sanitizeRow($row): \stdClass
    {
        /**
         * Convert stdClass to array.
         */
        $tempRow = json_decode(json_encode($row), true);

        foreach ($tempRow as $column => $value) {
            if (! is_string($tempRow[$column])) {
                continue;
            }

            if (is_array($value)) {
                return $this->sanitizeRow($tempRow[$column]);
            }
            $row->{$column} = strip_tags((string) $value);
        }

        return $row;
    }

    /**
     * To json.
     */
    public function toJson()
    {
        $this->prepare();

        if ($this->exportable) {
            return $this->downloadExportFile();
        }

        if (! is_null($this->massActionIds)) {
            return response()->json(['ids' => $this->massActionIds]);
        }

        return response()->json($this->formatData());
    }

    /**
     * Set File name to be used during quick export
     */
    protected function getExportFileName(): string
    {
        return Str::random(36);
    }
}
