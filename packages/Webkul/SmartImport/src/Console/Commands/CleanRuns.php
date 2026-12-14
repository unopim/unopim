<?php

namespace Webkul\SmartImport\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Media\MediaLibrary;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Models\SmartImportRunProxy;
use Webkul\SmartImport\Publishing\Publisher;

#[Description('Remove the uploaded files of Smart Import runs older than smart_import.limits.keep_days')]
#[Signature('unopim:smart-import:clean')]
class CleanRuns extends Command
{
    /**
     * Remove the files of runs past their keep time.
     */
    public function handle(MediaLibrary $library, Publisher $publisher): int
    {
        $busy = array_filter(RunState::cases(), fn (RunState $state): bool => $state->isBusy());
        $count = 0;

        $runs = SmartImportRunProxy::query()
            ->whereNotNull('file_path')
            ->whereNotIn('state', $busy)
            ->where('updated_at', '<', now()->subDays((int) config('smart_import.limits.keep_days')));

        $runs->lazyById(200)->each(function (SmartImportRun $run) use ($library, $publisher, &$count): void {
            Storage::disk('private')->delete($run->file_path);

            $library->delete($run);

            $publisher->discard($run);

            $run->update(['file_path' => null]);

            $count++;
        });

        $this->info(trans_choice('smart-import::app.clean.done', $count));

        return self::SUCCESS;
    }
}
