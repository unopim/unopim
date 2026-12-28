<?php

namespace Webkul\SmartImport\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Webkul\Core\Platform\Module;
use Webkul\Core\Platform\ModuleGate;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Http\Requests\UploadRequest;
use Webkul\SmartImport\Jobs\AnalyseRun;
use Webkul\SmartImport\Repositories\SmartImportRunRepository;
use Webkul\SmartImport\Services\FeedFetcher;
use Webkul\User\Models\AdminProxy;

#[Description('Import the newest file of every Smart Import feed, or of the one named')]
#[Signature('unopim:smart-import:feed {feed? : Name of a feed in smart_import.feeds}')]
class RunFeed extends Command
{
    /**
     * Start a run for the newest new file of each feed.
     */
    public function handle(FeedFetcher $fetcher, SmartImportRunRepository $runs): int
    {
        if (! resolve(ModuleGate::class)->enabled(Module::Pim)) {
            $this->error(trans('data_transfer::app.job.module-disabled', ['type' => 'products']));

            return self::FAILURE;
        }

        $feeds = config('smart_import.feeds', []);
        $only = $this->argument('feed');

        if ($only !== null) {
            if (! isset($feeds[$only])) {
                $this->error(trans('smart-import::app.feeds.unknown', ['name' => $only]));

                return self::FAILURE;
            }

            $feeds = [$only => $feeds[$only]];
        }

        $status = self::SUCCESS;

        foreach ($feeds as $name => $feed) {
            $admin = (AdminProxy::modelClass())::query()->where('email', (string) ($feed['user'] ?? ''))->where('status', 1)->first();

            if ($admin === null) {
                $this->error(trans('smart-import::app.feeds.no-user', ['name' => $name]));
                $status = self::FAILURE;

                continue;
            }

            $latest = $fetcher->latest($feed);

            if ($latest === null) {
                $this->warn(trans('smart-import::app.feeds.no-file', ['name' => $name]));

                continue;
            }

            if ($runs->hasFeedVersion((string) $name, $latest['version'])) {
                $this->info(trans('smart-import::app.feeds.unchanged', ['name' => $name, 'file' => basename($latest['file'])]));

                continue;
            }

            $file = $latest['size'] > UploadRequest::maxKilobytes(pathinfo($latest['file'], PATHINFO_EXTENSION)) * 1024
                ? null
                : $fetcher->copy($feed, $latest['file']);

            if ($file === null) {
                $this->error(trans('smart-import::app.feeds.too-large', ['name' => $name, 'file' => basename($latest['file'])]));
                $status = self::FAILURE;

                continue;
            }

            $run = null;

            try {
                $run = $runs->claimFeed($admin->id, (string) $name, $latest['version'], $file);
            } finally {
                if ($run === null) {
                    Storage::disk('private')->delete($file['path']);
                }
            }

            if ($run === null) {
                $this->info(trans('smart-import::app.feeds.unchanged', ['name' => $name, 'file' => $file['name']]));

                continue;
            }

            try {
                AnalyseRun::dispatch($run);
            } catch (\Throwable $exception) {
                $runs->move($run->id, [RunState::Uploaded], RunState::Failed);

                throw $exception;
            }

            $this->info(trans('smart-import::app.feeds.started', ['name' => $name, 'file' => $file['name'], 'id' => $run->id]));
        }

        return $status;
    }
}
