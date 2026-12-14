<?php

namespace Webkul\SmartImport\Jobs;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Models\SmartImportRunProxy;
use Webkul\SmartImport\Services\RunChecker;

/**
 * Checks again before importing, since the catalog or the user's permissions may have changed since the review.
 * A run first waits for runs that started importing before it and share some of its products, so it finds them made
 * and updates them instead of creating them a second time; ordering by start means two runs never wait for each other.
 * A queue that runs jobs at once cannot delay, so there the run goes ahead without waiting.
 */
class PublishRun extends RunJob
{
    /**
     * Seconds between looks at the runs ahead.
     */
    protected const int WAIT_SECONDS = 10;

    /**
     * Longest wait, after which a run goes ahead even if a run ahead seems stuck.
     */
    protected const int MAX_WAIT_SECONDS = 1800;

    /**
     * @param  array{0: string, 1: int, 2?: int}|null  $from
     */
    public function __construct(SmartImportRun $run, public ?array $from = null, public ?int $waitingSince = null)
    {
        parent::__construct($run);
    }

    protected function work(): void
    {
        if ($this->from === null && $this->waitsForEarlierRun()) {
            $this->run->touch();

            $this->next(new self($this->run, null, $this->waitingSince ?? now()->getTimestamp()))->delay(self::WAIT_SECONDS);

            return;
        }

        $checker = resolve(RunChecker::class);
        $from = $checker->checkSlice($this->run, $this->from, self::SLICE_SECONDS);

        if ($from !== null) {
            $this->run->touch();

            $this->next(new self($this->run, $from));

            return;
        }

        $this->run->update(['totals' => $checker->totals($this->run)]);

        if (! bouncer()->hasPermission('data_transfer.smart_imports.execute')) {
            $this->run->update(['state' => RunState::Failed, 'error' => SmartImportRun::failure('smart-import::app.errors.nothing-to-import')]);

            return;
        }

        $this->next(new FetchMedia($this->run));
    }

    protected function waitsForEarlierRun(): bool
    {
        if (! $this->queueCanDelay() || ($this->waitingSince !== null && now()->getTimestamp() - $this->waitingSince > self::MAX_WAIT_SECONDS)) {
            return false;
        }

        $since = $this->run->importing_since ?? now();

        $earlier = SmartImportRunProxy::query()
            ->where('state', RunState::Importing)
            ->whereKeyNot($this->run->id)
            ->where(fn (Builder $query): Builder => $query->where('importing_since', '<', $since)
                ->orWhere(fn (Builder $query): Builder => $query->where('importing_since', $since)->where('id', '<', $this->run->id)))
            ->pluck('id');

        return $earlier->isNotEmpty() && DB::table('smart_import_rows as mine')
            ->join('smart_import_rows as theirs', 'theirs.sku', '=', 'mine.sku')
            ->where('mine.run_id', $this->run->id)
            ->whereIn('theirs.run_id', $earlier)
            ->exists();
    }

    protected function queueCanDelay(): bool
    {
        $connection = $this->connection ?? config('queue.default');

        return config("queue.connections.{$connection}.driver") !== 'sync';
    }

    /**
     * @return list<RunState>
     */
    protected function states(): array
    {
        return [RunState::Importing];
    }
}
