<?php

namespace Webkul\SmartImport\Services;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Finds the newest file a feed offers, on any filesystem disk: a local folder, SFTP or FTP.
 */
class FeedFetcher
{
    /**
     * The newest matching file and a version that changes whenever the file does; null when the feed offers none.
     *
     * @param  array<string, mixed>  $feed
     * @return array{file: string, version: string, size: int}|null
     */
    public function latest(array $feed): ?array
    {
        $source = $this->disk($feed);
        $newest = null;
        $newestTime = 0;

        foreach ($source->files((string) ($feed['path'] ?? '')) as $file) {
            if (! $this->wanted($file, (string) ($feed['pattern'] ?? '*'))) {
                continue;
            }

            $time = $source->lastModified($file);

            if ($newest === null || $time > $newestTime) {
                [$newest, $newestTime] = [$file, $time];
            }
        }

        if ($newest === null) {
            return null;
        }

        $size = $source->size($newest);

        return ['file' => $newest, 'version' => hash('sha256', $newest.'|'.$newestTime.'|'.$size), 'size' => $size];
    }

    /**
     * Copy a file of the feed to the private disk.
     *
     * @param  array<string, mixed>  $feed
     * @return array{name: string, path: string}
     */
    public function copy(array $feed, string $file): array
    {
        $path = 'smart-imports/'.Str::uuid().'.'.strtolower(pathinfo($file, PATHINFO_EXTENSION));

        Storage::disk('private')->writeStream($path, $this->disk($feed)->readStream($file));

        return ['name' => mb_substr(basename($file), 0, 255), 'path' => $path];
    }

    /**
     * A disk named in config/filesystems.php, or one described in the feed itself.
     *
     * @param  array<string, mixed>  $feed
     */
    protected function disk(array $feed): Filesystem
    {
        return is_array($feed['disk'] ?? null) ? Storage::build($feed['disk']) : Storage::disk((string) ($feed['disk'] ?? 'local'));
    }

    protected function wanted(string $file, string $pattern): bool
    {
        return fnmatch($pattern, basename($file), FNM_CASEFOLD)
            && in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), config('smart_import.extensions', []), true);
    }
}
