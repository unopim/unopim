<?php

namespace Webkul\SmartImport\Publishing;

use Illuminate\Support\Facades\DB;
use Webkul\DataTransfer\Contracts\JobTrack;
use Webkul\DataTransfer\Helpers\Import;
use Webkul\SmartImport\Enums\RowStatus;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Services\RunChecker;

/**
 * Records on a run what the importer did with its rows.
 */
class Outcome
{
    protected const array FINISHED = [Import::STATE_COMPLETED, Import::STATE_FAILED, Import::STATE_CANCELLED];

    public function __construct(protected RunChecker $checker) {}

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
            $completed = $track->state === Import::STATE_COMPLETED;

            $run->rows()->whereNotNull('first_line')->update(['status' => $completed ? RowStatus::Imported->value : RowStatus::Failed->value]);

            $this->recordRejections($run, $track);

            $totals = $this->checker->totals($run);

            $run->update([
                'totals' => $totals,
                'state'  => match (true) {
                    ! $completed                                                 => RunState::Failed,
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
     */
    protected function recordRejections(SmartImportRun $run, JobTrack $track): void
    {
        foreach ($track->errors ?? [] as $error) {
            if (! is_string($error) || ! preg_match('/^Row\(s\) ([\d, ]+): (.*)$/s', $error, $match)) {
                continue;
            }

            foreach (array_map(intval(...), explode(',', $match[1])) as $line) {
                $row = $run->rows()->where('first_line', '<=', $line)->where('last_line', '>=', $line)->first();

                if ($row) {
                    $row->status = RowStatus::Failed;
                    $row->problems = [...$row->problems, ['code' => 'import_rejected', 'column' => null, 'value' => mb_substr($match[2], 0, 300)]];

                    $row->save();
                }
            }
        }
    }
}
