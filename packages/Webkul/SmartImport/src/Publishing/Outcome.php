<?php

namespace Webkul\SmartImport\Publishing;

use Illuminate\Support\Facades\DB;
use Webkul\DataTransfer\Contracts\JobTrack;
use Webkul\DataTransfer\Helpers\Import;
use Webkul\SmartImport\Checks\CheckContext;
use Webkul\SmartImport\Enums\RowStatus;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Services\RunChecker;

/**
 * Records on a run what the importer did with its rows.
 */
class Outcome
{
    protected const int WINDOW = 1000;

    protected const array FINISHED = [Import::STATE_COMPLETED, Import::STATE_FAILED, Import::STATE_CANCELLED];

    /**
     * Recalculate review totals after applying the importer result to staged rows.
     */
    public function __construct(
        protected RunChecker $checker
    ) {}

    /**
     * Update a run whose import has ended; anything else is left alone.
     */
    public function record(SmartImportRun $run): void
    {
        $track = $run->jobTrack;

        if ($run->state !== RunState::Importing || ! $track instanceof JobTrack || ! in_array($track->state, self::FINISHED, true)) {
            return;
        }

        DB::transaction(function () use ($run, $track): void {
            $attempt = $run->newQuery()->whereKey($run->id)
                ->where('state', RunState::Importing)
                ->where('job_track_id', $track->id)
                ->where('chain', (int) $run->chain)
                ->lockForUpdate()->first(['id']);

            if ($attempt === null) {
                return;
            }

            $completed = $track->state === Import::STATE_COMPLETED;

            $run->rows()->whereNotNull('first_line')->update(['status' => $completed ? RowStatus::Imported->value : RowStatus::Failed->value]);

            $this->recordRejections($run, $track);
            $this->recordLinkIssues($run, $track);

            $totals = $this->checker->totals($run);

            $run->update([
                'totals' => $totals,
                'state'  => match (true) {
                    ! $completed                                                 => RunState::Failed,
                    $track->errors_count > 0                                     => RunState::CompletedWithErrors,
                    $totals['held'] + $totals['failed'] + $totals['warning'] > 0 => RunState::CompletedWithErrors,
                    $this->missesMedia($totals)                                  => RunState::CompletedWithWarnings,
                    default                                                      => RunState::Completed,
                },
            ]);
        });
    }

    /**
     * Rows of a run whose images could not be fetched, which were imported without them.
     *
     * @param  array<string, mixed>  $totals
     */
    public static function mediaMissing(array $totals): int
    {
        return (int) collect($totals['problems'] ?? [])->whereIn('code', ['media_failed', 'media_missing'])->sum('rows');
    }

    /**
     * @param  array<string, mixed>  $totals
     */
    protected function missesMedia(array $totals): bool
    {
        return self::mediaMissing($totals) > 0;
    }

    /**
     * The importer reports rejected lines as "Row(s) 1, 2: reason".
     * Rows are loaded once for each window of nearby lines rather than once for every line.
     */
    protected function recordRejections(SmartImportRun $run, JobTrack $track): void
    {
        $problems = [];

        foreach ($track->errors ?? [] as $error) {
            if (! is_string($error) || ! preg_match('/^Row\(s\) ([\d, ]+): (.*)$/s', $error, $match)) {
                continue;
            }

            foreach (array_map(intval(...), explode(',', $match[1])) as $line) {
                $problems[$line][] = ['code' => 'import_rejected', 'column' => null, 'value' => mb_substr($match[2], 0, 300)];
            }
        }

        $this->applyLineProblems($run, $problems);
    }

    /**
     * Associate link outcomes with their original published lines, reading only affected batch summaries.
     */
    protected function recordLinkIssues(SmartImportRun $run, JobTrack $track): void
    {
        foreach ($track->batches()->whereNotNull('summary->link_issues')->select(['id', 'summary'])->lazyById(10) as $batch) {
            $problems = [];
            foreach ($batch->summary['link_issues'] as $issue) {
                if (! is_int($issue['line'] ?? null)) {
                    continue;
                }
                if ($issue['source_missing'] ?? false) {
                    $message = ($issue['parent_missing'] ?? false)
                        ? trans('data_transfer::app.importers.products.validation.errors.parent-not-exist')
                        : sprintf(trans('data_transfer::app.importers.product-associations.validation.errors.sku-not-found'), $issue['sku']);
                    $problem = ['code' => 'import_rejected', 'column' => null, 'value' => $message];
                } else {
                    $problem = ['code' => 'related_unknown', 'column' => $issue['section'], 'value' => $issue['missing'], 'level' => CheckContext::WARN];
                }
                $problems[$issue['line']][] = $problem;
            }
            $this->applyLineProblems($run, $problems);
        }
    }

    /**
     * Apply diagnostics to supplier rows in bounded line ranges, including rows expanded into several products.
     */
    protected function applyLineProblems(SmartImportRun $run, array $problems): void
    {
        ksort($problems);
        foreach ($this->windows(array_keys($problems)) as $lines) {
            $rows = $run->rows()->where('first_line', '<=', end($lines))->where('last_line', '>=', $lines[0])->lockForUpdate()->get();
            $changes = [];

            foreach ($rows as $row) {
                $found = [];

                foreach ($lines as $line) {
                    if ($line >= $row->first_line && $line <= $row->last_line) {
                        array_push($found, ...$problems[$line]);
                    }
                }

                if ($found === []) {
                    continue;
                }

                if (array_any($found, fn (array $problem): bool => $problem['code'] === 'import_rejected')) {
                    $row->status = RowStatus::Failed;
                }
                $row->problems = array_values(array_unique([...$row->problems, ...$found], SORT_REGULAR));

                $changes[] = $row->getAttributes();
            }

            foreach (array_chunk($changes, 100) as $batch) {
                $run->rows()->upsert($batch, ['id'], ['status', 'problems']);
            }
        }
    }

    /**
     * Sorted lines in windows spanning at most a chunk of lines, so one window never loads more rows than that.
     *
     * @param  list<int>  $lines
     * @return list<non-empty-list<int>>
     */
    protected function windows(array $lines): array
    {
        $windows = [];
        $window = [];

        foreach ($lines as $line) {
            if ($window !== [] && $line - $window[0] >= self::WINDOW) {
                $windows[] = $window;
                $window = [];
            }

            $window[] = $line;
        }

        return $window === [] ? $windows : [...$windows, $window];
    }
}
