<?php

namespace Webkul\Admin\Traits;

use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Webkul\DataGrid\Column;
use Webkul\DataGrid\Enums\ColumnTypeEnum;

/**
 * Lets a data transfer grid search its job type column by the translated title it shows.
 *
 * The column shows the title of a job type (e.g. "Category Fields") while the database holds its
 * key (e.g. `category-fields`), so a plain `LIKE` on the column misses every multi-word type. The
 * search box and the type filter match the titles, ignoring case, as well as the stored key.
 *
 * Used alongside {@see GatesJobTypes}.
 */
trait SearchesJobTypeTitles
{
    /**
     * The registries (`importers`, `exporters`) whose job types the grid lists.
     *
     * @var list<string>
     */
    private array $jobTypeRegistries = [];

    /**
     * Translated titles of the visible job types, keyed by entity type.
     *
     * @var array<string, list<string>>|null
     */
    private ?array $jobTypeTitles = null;

    /**
     * Add the `entity_type` column, showing the title of each job type of the given registries.
     */
    protected function addJobTypeColumn(string $label, string ...$registries): void
    {
        $this->jobTypeRegistries = $registries;

        $this->addColumn([
            'index'      => 'entity_type',
            'label'      => $label,
            'type'       => 'text',
            'searchable' => true,
            'filterable' => true,
            'sortable'   => true,
            'closure'    => fn ($row) => $this->jobTypeTitles()[$row->entity_type][0] ?? $row->entity_type,
        ]);
    }

    /**
     * Process requested filters.
     *
     * @return Builder
     */
    public function processRequestedFilters(array $requestedFilters)
    {
        $typeColumn = collect($this->columns)->first(fn (Column $column): bool => $column->index === 'entity_type');

        if ($typeColumn && isset($requestedFilters['all'])) {
            $searchableColumns = collect($this->columns)
                ->filter(fn (Column $column): bool => $column->searchable && $column->type !== ColumnTypeEnum::BOOLEAN->value);

            $this->whereAnyValueMatches(Arr::pull($requestedFilters, 'all'), function (Builder $query, string $value) use ($searchableColumns, $typeColumn): void {
                foreach ($searchableColumns as $column) {
                    $column === $typeColumn
                        ? $this->orWhereJobTypeMatches($query, $column->getDatabaseColumnName(), $value)
                        : $query->orWhereLike($column->getDatabaseColumnName(), '%'.$value.'%', false);
                }
            });
        }

        if (
            $typeColumn
            && isset($requestedFilters['entity_type'])
            && ! $this->extractRequestedCondition((array) $requestedFilters['entity_type'])
        ) {
            $this->whereAnyValueMatches(
                Arr::pull($requestedFilters, 'entity_type'),
                fn (Builder $query, string $value) => $this->orWhereJobTypeMatches($query, $typeColumn->getDatabaseColumnName(), $value),
            );
        }

        return parent::processRequestedFilters($requestedFilters);
    }

    /**
     * Keep the rows matching any of the requested values.
     */
    private function whereAnyValueMatches(mixed $values, Closure $matcher): void
    {
        $this->queryBuilder->where(function (Builder $query) use ($values, $matcher): void {
            foreach ((array) $values as $value) {
                $matcher($query, (string) $value);
            }
        });
    }

    /**
     * Match a job type by its stored key or by its translated title, ignoring case.
     */
    private function orWhereJobTypeMatches(Builder $query, string $column, string $value): void
    {
        $query->orWhereLike($column, '%'.$value.'%', false);

        $needle = trim($value);

        $matchedTypes = array_keys(array_filter(
            $this->jobTypeTitles(),
            fn (array $titles): bool => collect($titles)->contains(fn (string $title): bool => mb_stripos($title, $needle) !== false),
        ));

        if ($matchedTypes !== []) {
            $query->orWhereIn($column, $matchedTypes);
        }
    }

    /**
     * Translated titles of the visible job types of the grid's registries, keyed by entity type.
     *
     * @return array<string, list<string>>
     */
    private function jobTypeTitles(): array
    {
        if ($this->jobTypeTitles !== null) {
            return $this->jobTypeTitles;
        }

        $titles = [];

        foreach ($this->jobTypeRegistries as $registry) {
            foreach ($this->visibleJobTypes($registry) as $entityType => $jobType) {
                if (! empty($jobType['title'])) {
                    $titles[$entityType][] = trans($jobType['title']);
                }
            }
        }

        return $this->jobTypeTitles = array_map(fn (array $list): array => array_values(array_unique($list)), $titles);
    }
}
