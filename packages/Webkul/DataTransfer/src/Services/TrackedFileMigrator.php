<?php

namespace Webkul\DataTransfer\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\PathTraversalDetected;
use Webkul\DataTransfer\Models\JobTrackProxy;

/**
 * Moves job-tracker files an earlier release left on the public disk to the
 * private disk the tracker controller now prefers.
 *
 * `TrackerController::download()`/`archiveJobFiles()` still fall back to the
 * public disk so those old files (and 2.x media export folders) keep
 * downloading, but they stay served from a web-reachable path
 * (public/storage) until something moves them. This is the "something".
 */
class TrackedFileMigrator
{
    /**
     * Report what `migrate()` would do without touching any file.
     *
     * A directory candidate is reported with a trailing slash so the CLI
     * output can tell it apart from a single tracked file.
     *
     * @return array<int, string> Paths still on the public disk only.
     */
    public function pending(): array
    {
        $paths = [];

        $this->eachCandidate(function (string $path, bool $isDirectory) use (&$paths): void {
            $paths[] = $isDirectory ? $path.'/' : $path;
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

        $this->eachCandidate(function (string $path, bool $isDirectory) use (&$moved, &$failed): void {
            $ok = $isDirectory
                ? $this->moveDirectory($path)
                : $this->moveFile($path);

            if ($ok) {
                $moved++;
            } else {
                $failed[] = $path;
            }
        });

        return ['moved' => $moved, 'failed' => $failed];
    }

    /**
     * Move a single tracked file from the public disk to the private disk.
     */
    protected function moveFile(string $path): bool
    {
        $stream = Storage::disk('public')->readStream($path);

        if ($stream === null) {
            return false;
        }

        $written = Storage::disk('private')->writeStream($path, $stream);

        if (is_resource($stream)) {
            fclose($stream);
        }

        if (! $written) {
            return false;
        }

        Storage::disk('public')->delete($path);

        return true;
    }

    /**
     * Move every file under a tracked folder (a 2.x media export, say) to
     * the private disk, then drop the folder once nothing is left behind.
     */
    protected function moveDirectory(string $path): bool
    {
        $files = Storage::disk('public')->allFiles($path);
        $allMoved = true;

        foreach ($files as $file) {
            if (! $this->moveFile($file)) {
                $allMoved = false;
            }
        }

        if ($allMoved) {
            Storage::disk('public')->deleteDirectory($path);
        }

        return $allMoved;
    }

    /**
     * Walk every tracked path that lives on the public disk but not yet on
     * the private one, in manageable batches so a large job_tracks table
     * does not have to be held in memory at once.
     *
     * $callback receives the path and whether it is a directory (a 2.x media
     * export) rather than a single file.
     */
    protected function eachCandidate(\Closure $callback): void
    {
        $seen = [];

        JobTrackProxy::modelClass()::query()
            ->whereNotNull('file_path')
            ->where('file_path', '!=', '')
            ->orderBy('id')
            ->select(['id', 'file_path'])
            ->chunkById(200, function (Collection $jobTracks) use ($callback, &$seen): void {
                foreach ($jobTracks as $jobTrack) {
                    $path = (string) $jobTrack->file_path;

                    if (isset($seen[$path])) {
                        continue;
                    }

                    $seen[$path] = true;

                    try {
                        if (Storage::disk('private')->fileExists($path) || Storage::disk('private')->directoryExists($path)) {
                            continue;
                        }

                        if (Storage::disk('public')->fileExists($path)) {
                            $callback($path, false);

                            continue;
                        }

                        if (Storage::disk('public')->directoryExists($path)) {
                            $callback($path, true);
                        }
                    } catch (PathTraversalDetected) {
                        // A tracked path that climbs out of the disk root can't be
                        // migrated safely either; skip it and move on to the rest.
                        continue;
                    }
                }
            });
    }
}
