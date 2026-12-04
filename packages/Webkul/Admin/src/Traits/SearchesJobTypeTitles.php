<?php

namespace Webkul\Admin\Traits;

use Illuminate\Database\Query\Builder;
use Webkul\DataGrid\Column;
use Webkul\DataGrid\Enums\ColumnTypeEnum;

/**
 * Lets a data transfer grid search its `entity_type` column by the translated title it shows.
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
     * Translated titles of the visible job types, keyed by entity type.
     *
     * @var array<string, list<string>>|null
     */
    protected ?array $jobTypeTitles = null;

    /**
     * The registries (`importers`, `exporters`) whose job types the grid lists.
     *
     * @return list<string>
     */
    abstract protected function jobTypeRegistries(): array;

    /**
     * Process requested filters.
     *
     * @return Builder
     */
    public function processRequestedFilters(array $requestedFilters)
    {
        $typeColumn = collect($this->columns)->first(fn (Column $column): bool => $column->index === 'entity_type');

        if (! $typeColumn) {
            return parent::processRequestedFilters($requestedFilters);
        }

        if (isset($requestedFilters['all'])) {
            $values = (array) $requestedFilters['all'];

            unset($requestedFilters['all']);

            $searchableColumns = collect($this->columns)
                ->filter(fn (Column $column): bool => $column->searchable && $column->type !== ColumnTypeEnum::BOOLEAN->value);

            $this->queryBuilder->where(function (Builder $query) use ($values, $searchableColumns, $typeColumn): void {
                foreach ($values as $value) {
                    foreach ($searchableColumns as $column) {
                        $column === $typeColumn
                            ? $this->orWhereJobTypeMatches($query, $column->getDatabaseColumnName(), (string) $value)
                            : $query->orWhereLike($column->getDatabaseColumnName(), '%'.$value.'%', false);
                    }
                }
            });
        }

        if (
            isset($requestedFilters['entity_type'])
            && ! $this->extractRequestedCondition((array) $requestedFilters['entity_type'])
        ) {
            $values = (array) $requestedFilters['entity_type'];

            unset($requestedFilters['entity_type']);

            $this->queryBuilder->where(function (Builder $query) use ($values, $typeColumn): void {
                foreach ($values as $value) {
                    $this->orWhereJobTypeMatches($query, $typeColumn->getDatabaseColumnName(), (string) $value);
                }
            });
        }

        return parent::processRequestedFilters($requestedFilters);
    }

    /**
     * The translated title of a job type, or its key when it has none.
     */
    protected function jobTypeTitle(?string $entityType): ?string
    {
        return $this->jobTypeTitles()[$entityType][0] ?? $entityType;
    }

    /**
     * Match a job type by its stored key or by its translated title, ignoring case.
     */
    protected function orWhereJobTypeMatches(Builder $query, string $column, string $value): void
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
    protected function jobTypeTitles(): array
    {
        if ($this->jobTypeTitles !== null) {
            return $this->jobTypeTitles;
        }

        $titles = [];

        foreach ($this->jobTypeRegistries() as $registry) {
            foreach ($this->visibleJobTypes($registry) as $entityType => $jobType) {
                if (! empty($jobType['title'])) {
                    $titles[$entityType][] = trans($jobType['title']);
                }
            }
        }

        return $this->jobTypeTitles = array_map(fn (array $list): array => array_values(array_unique($list)), $titles);
    }
}
