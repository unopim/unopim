<?php

namespace Webkul\DataTransfer\Services;

use Illuminate\Support\Facades\Storage;
use Webkul\DataTransfer\Models\JobTrackProxy;

/**
 * Moves job-tracker files an earlier release left on the public disk to the
 * private disk the tracker controller now prefers.
 *
 * `TrackerController::download()` still falls back to the public disk so
 * those old files keep downloading, but they stay served from a web-reachable
 * path (public/storage) until something moves them. This is the "something".
 */
class TrackedFileMigrator
{
    /**
     * Report what `migrate()` would do without touching any file.
     *
     * @return array<int, string> Paths still on the public disk only.
     */
    public function pending(): array
    {
        $paths = [];

        $this->eachCandidate(function (string $path) use (&$paths): void {
            $paths[] = $path;
        });

        return $paths;
    }

    /**
     * Move every tracked path that exists only on the public disk to the
     * private disk, leaving anything already private or missing untouched.
     *
     * @return array{moved: int, failed: array<int, string>}
     */
    public function migrate(): array
    {
        $moved = 0;
        $failed = [];

        $this->eachCandidate(function (string $path) use (&$moved, &$failed): void {
            $stream = Storage::disk('public')->readStream($path);

            if (
                $stream === null
                || ! Storage::disk('private')->writeStream($path, $stream)
            ) {
                $failed[] = $path;

                return;
            }

            if (is_resource($stream)) {
                fclose($stream);
            }

            Storage::disk('public')->delete($path);

            $moved++;
        });

        return ['moved' => $moved, 'failed' => $failed];
    }

    /**
     * Walk every tracked path that lives on the public disk but not yet on
     * the private one, in manageable batches so a large job_tracks table
     * does not have to be held in memory at once.
     */
    protected function eachCandidate(\Closure $callback): void
    {
        JobTrackProxy::modelClass()::query()
            ->whereNotNull('file_path')
            ->where('file_path', '!=', '')
            ->orderBy('id')
            ->select(['id', 'file_path'])
            ->chunkById(200, function ($jobTracks) use ($callback): void {
                /** @var array<int, string> $seen de-dupes a path tracked by several jobs (e.g. a shared export folder) */
                static $seen = [];

                foreach ($jobTracks as $jobTrack) {
                    $path = (string) $jobTrack->file_path;

                    if (isset($seen[$path])) {
                        continue;
                    }

                    $seen[$path] = true;

                    if (Storage::disk('private')->fileExists($path)) {
                        continue;
                    }

                    if (! Storage::disk('public')->fileExists($path)) {
                        continue;
                    }

                    $callback($path);
                }
            });
    }
}
