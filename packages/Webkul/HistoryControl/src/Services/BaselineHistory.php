<?php

namespace Webkul\HistoryControl\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Konekt\Concord\Proxies\ModelProxy;
use OwenIt\Auditing\Contracts\Auditable;
use Webkul\Core\Eloquent\TranslatableModel;
use Webkul\HistoryControl\Contracts\HistoryAuditable;

class BaselineHistory
{
    protected const CHUNK_SIZE = 200;

    /**
     * Give every record of the configured models that has no history a version 1 entry.
     *
     * Rows written straight to the database (installer seeders, older installs) never fire
     * the auditing events, so their History tab stays empty until someone edits them.
     *
     * @return int The number of records that received a baseline.
     */
    public function recordMissing(?array $models = null): int
    {
        if (! Config::get('audit.enabled', true)) {
            return 0;
        }

        $recorded = 0;

        foreach ($models ?? Config::get('history.baseline_models', []) as $model) {
            $class = $this->resolveModelClass($model);

            if ($class) {
                $recorded += $this->recordMissingFor($class);
            }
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
        $recorded = 0;

        $class::query()
            ->when($prototype instanceof TranslatableModel, fn ($query) => $query->with('translations'))
            ->whereNotExists(fn (Builder $query): Builder => $query
                ->select(DB::raw(1))
                ->from('audits')
                ->where('audits.tags', $tag)
                ->whereColumn('audits.history_id', "{$table}.{$key}"))
            ->chunkById(self::CHUNK_SIZE, function ($records) use (&$recorded): void {
                foreach ($records as $record) {
                    $recorded += $this->recordBaseline($record) ? 1 : 0;
                }
            }, "{$table}.{$key}", $key);

        return $recorded;
    }

    /**
     * Write the created audits of a record and its translations under one timestamp,
     * so the version trigger files them as a single version.
     */
    protected function recordBaseline(Model $record): bool
    {
        $at = Date::parse($record->getAttribute('created_at') ?? now());

        $auditables = [$record];

        if ($record instanceof TranslatableModel) {
            array_push($auditables, ...$record->translations->all());
        }

        $written = false;

        foreach ($auditables as $auditable) {
            if (! $auditable instanceof Auditable) {
                continue;
            }

            $auditable->setAuditEvent('created');

            if (! $auditable->readyForAuditing()) {
                continue;
            }

            $audit = Config::get('audit.implementation');

            (new $audit)
                ->forceFill($auditable->toAudit() + ['created_at' => $at, 'updated_at' => $at])
                ->save();

            $written = true;
        }

        return $written;
    }

    /**
     * Resolve a configured proxy or model class to an auditable model class, or null when it is unavailable.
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
