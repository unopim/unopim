<?php

namespace Webkul\Admin\Traits;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Webkul\DataGrid\Column;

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
     * Translated titles of the visible job types, keyed by registry and entity type.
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
            'closure'    => fn (object $row): ?string => $this->jobTypeTitles()[$this->registryForRow($row)][$row->entity_type][0] ?? $row->entity_type,
        ]);
    }

    /**
     * Search the job type column by its stored key and by the titles it shows, and other columns as usual.
     */
    protected function searchColumn(Builder|EloquentBuilder $query, Column $column, string $value): void
    {
        if ($column->index !== 'entity_type') {
            parent::searchColumn($query, $column, $value);

            return;
        }

        $this->orWhereJobTypeMatches($query, $column->getDatabaseColumnName(), $value);
    }

    /**
     * Match a job type by its stored key or by its translated title, ignoring case.
     */
    private function orWhereJobTypeMatches(Builder|EloquentBuilder $query, string $column, string $value): void
    {
        $needle = trim($value);

        if ($needle === '') {
            return;
        }

        $query->orWhereLike($column, '%'.$needle.'%', false);

        foreach ($this->jobTypeTitles() as $registry => $types) {
            $matchedTypes = array_keys(array_filter(
                $types,
                fn (array $titles): bool => collect($titles)->contains(fn (string $title): bool => mb_stripos($title, $needle) !== false),
            ));

            if ($matchedTypes === []) {
                continue;
            }

            if (count($this->jobTypeRegistries) > 1) {
                $jobType = $this->jobTypeValueForRegistry($registry);
                $query->orWhere(fn ($nested) => $nested->whereIn($column, $matchedTypes)->where('job.type', $jobType));
            } else {
                $query->orWhereIn($column, $matchedTypes);
            }
        }
    }

    /**
     * Translated titles of the grid's configured job types, keyed by registry and entity type.
     *
     * @return array<string, array<string, list<string>>>
     */
    private function jobTypeTitles(): array
    {
        if ($this->jobTypeTitles !== null) {
            return $this->jobTypeTitles;
        }

        $titles = [];

        foreach ($this->jobTypeRegistries as $registry) {
            $property = $registry === 'importers' ? 'importers' : 'exporters';

            foreach ($this->{$property} ?? [] as $entityType => $jobType) {
                if (! empty($jobType['title'])) {
                    $titles[$registry][$entityType][] = trans($jobType['title']);
                }
            }
        }

        return $this->jobTypeTitles = array_map(
            fn (array $types): array => array_map(fn (array $list): array => array_values(array_unique($list)), $types),
            $titles,
        );
    }

    private function registryForRow(object $row): string
    {
        if (count($this->jobTypeRegistries) > 1 && isset($row->type)) {
            return $row->type === 'export' ? 'exporters' : 'importers';
        }

        return $this->jobTypeRegistries[0] ?? 'importers';
    }

    private function jobTypeValueForRegistry(string $registry): string
    {
        return $registry === 'exporters' ? 'export' : 'import';
    }
}
