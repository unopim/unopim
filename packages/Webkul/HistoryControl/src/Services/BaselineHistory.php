<?php

namespace Webkul\HistoryControl\Services;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Konekt\Concord\Proxies\ModelProxy;
use OwenIt\Auditing\Contracts\Auditable;
use Webkul\Core\Eloquent\TranslatableModel;
use Webkul\HistoryControl\Contracts\HasBaselineHistoryRelations;
use Webkul\HistoryControl\Contracts\HistoryAuditable;

class BaselineHistory
{
    protected const CHUNK_SIZE = 200;

    /**
     * Models registered by the packages, kept beside the configuration for when it is cached.
     *
     * @var array<int, class-string>
     */
    protected array $models = [];

    /**
     * Register models whose records should receive a baseline version.
     *
     * @param  array<int, class-string>  $models
     */
    public function addModels(array $models): void
    {
        $this->models = [...$this->models, ...array_values($models)];
    }

    /**
     * Get every model registered for a baseline, from the configuration and the packages.
     *
     * @return array<int, class-string>
     */
    public function models(): array
    {
        return array_values(array_unique([...Config::get('history.baseline_models', []), ...$this->models]));
    }

    /**
     * Give every record of the given (or registered) models that has no history a version 1 entry.
     *
     * Rows written straight to the database (installer seeders, older installs) never fire
     * the auditing events, so their History tab stays empty until someone edits them.
     *
     * @param  array<int, class-string>|null  $models
     * @param  array<int, class-string>  $except
     */
    public function recordMissing(?array $models = null, array $except = []): int
    {
        if (! Config::get('audit.enabled', true)) {
            return 0;
        }

        $excluded = array_filter(array_map($this->resolveModelClass(...), $except));

        $classes = array_unique(array_filter(array_map($this->resolveModelClass(...), $models ?? $this->models())));

        $recorded = 0;

        foreach (array_diff($classes, $excluded) as $class) {
            $recorded += $this->recordMissingFor($class);
        }

        return $recorded;
    }

    /**
     * Record a baseline for each record of one model that has no history yet.
     *
     * @param  class-string<Model&HistoryAuditable>  $class
     */
    protected function recordMissingFor(string $class): int
    {
        $prototype = new $class;
        $tag = implode(',', $prototype->generateTags());
        $table = $prototype->getTable();
        $key = $prototype->getKeyName();
        $relations = $this->baselineRelations($prototype);
        $recorded = 0;

        $class::query()
            ->when($relations !== [], fn (EloquentBuilder $query): EloquentBuilder => $query->with($relations))
            ->whereNotExists(fn (Builder $query): Builder => $query
                ->select(DB::raw(1))
                ->from('audits')
                ->where('audits.tags', $tag)
                ->whereColumn('audits.history_id', "{$table}.{$key}"))
            ->chunkById(self::CHUNK_SIZE, function (Collection $records) use (&$recorded, $relations): void {
                foreach ($records as $record) {
                    $recorded += $this->recordBaseline($record, $relations) ? 1 : 0;
                }
            }, "{$table}.{$key}", $key);

        return $recorded;
    }

    /**
     * Get the relations whose records belong in a model's baseline version.
     *
     * @return array<int, string>
     */
    protected function baselineRelations(Model $prototype): array
    {
        return array_values(array_unique([
            ...($prototype instanceof TranslatableModel ? ['translations'] : []),
            ...($prototype instanceof HasBaselineHistoryRelations ? $prototype->historyBaselineRelations() : []),
        ]));
    }

    /**
     * Write the created audits of a record and its baseline relations in one transaction under
     * one timestamp, so the version trigger files them as a single version.
     *
     * @param  array<int, string>  $relations
     */
    protected function recordBaseline(Model $record, array $relations): bool
    {
        $at = Date::parse($record->getAttribute('updated_at') ?? $record->getAttribute('created_at') ?? now());

        $implementation = Config::get('audit.implementation');

        return DB::transaction(function () use ($record, $relations, $at, $implementation): bool {
            $written = false;

            foreach ($this->auditables($record, $relations) as $auditable) {
                $auditable->setAuditEvent('created');

                if (! $auditable->readyForAuditing()) {
                    continue;
                }

                (new $implementation)
                    ->forceFill($auditable->toAudit() + ['created_at' => $at, 'updated_at' => $at])
                    ->save();

                $written = true;
            }

            return $written;
        });
    }

    /**
     * Collect a record and every auditable model loaded along its baseline relations, each once.
     *
     * @param  array<int, string>  $relations
     * @return array<string, Model&Auditable>
     */
    protected function auditables(Model $record, array $relations): array
    {
        $auditables = [];

        $collect = function (Model $model) use (&$auditables): void {
            if ($model instanceof Auditable) {
                $auditables[$model::class.'#'.$model->getKey()] ??= $model;
            }
        };

        $collect($record);

        foreach ($relations as $path) {
            $level = [$record];

            foreach (explode('.', $path) as $relation) {
                $next = [];

                foreach ($level as $model) {
                    if (! $model->relationLoaded($relation)) {
                        continue;
                    }

                    $related = $model->getRelation($relation);

                    foreach ($related instanceof Model ? [$related] : ($related ?? []) as $child) {
                        $collect($child);

                        $next[] = $child;
                    }
                }

                $level = $next;
            }
        }

        return $auditables;
    }

    /**
     * Resolve a proxy or model class to an auditable history model class, or null when it is unavailable.
     *
     * @return class-string<Model&HistoryAuditable>|null
     */
    protected function resolveModelClass(string $model): ?string
    {
        if (! class_exists($model)) {
            return null;
        }

        $class = is_subclass_of($model, ModelProxy::class) ? $model::modelClass() : $model;

        return is_subclass_of($class, Model::class) && is_subclass_of($class, HistoryAuditable::class)
            ? $class
            : null;
    }
}
