<?php

namespace Webkul\SmartImport\Media;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Mime\MimeTypes;
use Webkul\Core\Helpers\MediaContent;
use Webkul\SmartImport\Enums\RowStatus;
use Webkul\SmartImport\Models\SmartImportRun;

/**
 * Files that came with a run or were downloaded for it, kept where the importer copies them to the products from.
 */
class MediaLibrary
{
    /**
     * @var array<int, list<array{name: string, path: string, row: int|null}>>
     */
    protected array $files = [];

    /**
     * Files of a run by how they can be referred to.
     *
     * @var array<int, array<string, list<int>>>
     */
    protected array $index = [];

    /**
     * Read the saved list of media files associated with this run.
     *
     * @return list<array{name: string, path: string, row: int|null}>
     */
    public function files(SmartImportRun $run): array
    {
        if ($run->media_path === null) {
            return [];
        }

        return $this->files[$run->id] ??= json_decode((string) Storage::disk('private')->get($this->listPath($run)), true) ?? [];
    }

    /**
     * Keep a file whose content is of an allowed type, or return null.
     */
    public function add(SmartImportRun $run, string $name, string $contents, ?int $row = null): ?string
    {
        $extension = $this->extension($name, $contents);

        if ($extension === null || $this->isActive($extension, $contents)) {
            return null;
        }

        if ($run->media_path === null) {
            $run->update(['media_path' => 'import-images/smart-import-'.$run->id.'-'.Str::lower(Str::random(12))]);
        }

        $title = Str::limit(Str::slug(pathinfo(basename(str_replace('\\', '/', $name)), PATHINFO_FILENAME)), 80, '') ?: 'image';
        $path = substr(hash('xxh128', $contents), 0, 16)."/{$title}.{$extension}";

        Storage::disk('public')->put("{$run->media_path}/{$path}", $contents);

        $this->files($run);

        $this->files[$run->id][] = $file = ['name' => $name, 'path' => $path, 'row' => $row];

        if (isset($this->index[$run->id])) {
            $this->indexFile($this->index[$run->id], array_key_last($this->files[$run->id]), $file);
        }

        return $path;
    }

    /**
     * Keep the list of the run's files with the run.
     */
    public function save(SmartImportRun $run): void
    {
        if ($run->media_path !== null && isset($this->files[$run->id])) {
            Storage::disk('private')->put($this->listPath($run), (string) json_encode($this->files[$run->id], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        }
    }

    /**
     * Forget the pictures placed on rows, since another sheet has other rows.
     */
    public function forgetRows(SmartImportRun $run): void
    {
        if ($this->files($run) !== []) {
            $this->files[$run->id] = array_values(array_filter($this->files($run), fn (array $file): bool => $file['row'] === null));

            unset($this->index[$run->id]);
        }
    }

    /**
     * Stored path of the file a cell refers to by address, path or name; several files of one name are told apart by the product.
     *
     * @param  list<string>  $hints
     */
    public function find(SmartImportRun $run, string $reference, array $hints = []): ?string
    {
        $files = $this->files($run);
        $index = $this->index[$run->id] ??= $this->buildIndex($files);
        $name = preg_replace('/^attachment:[^:]+:/i', '', $reference);
        $key = $this->key((string) $name);

        $found = $index[$key] ?? $index[$this->key(basename($key))] ?? [];

        if (count($found) > 1) {
            $found = array_values(array_filter($found, fn (int $number): bool => array_any(
                $hints,
                fn (string $hint): bool => $hint !== '' && in_array(Str::slug($hint), array_map(Str::slug(...), explode('/', $files[$number]['name'])), true),
            )));
        }

        $paths = array_unique(array_map(fn (int $number): string => $files[$number]['path'], $found));

        return count($paths) === 1 ? array_first($paths) : null;
    }

    /**
     * What a cell refers to; a file whose name holds a separator is one reference, unless every part names a file of its own.
     *
     * @param  list<string>  $hints
     * @return list<string>
     */
    public function references(SmartImportRun $run, string $value, array $hints = []): array
    {
        $found = [];

        foreach (explode("\n", $value) as $line) {
            $parts = References::in($line);
            $isOne = (count($parts) < 2 || ! array_all($parts, fn (string $part): bool => $this->find($run, $part, $hints) !== null))
                && $this->find($run, $line, $hints) !== null;

            array_push($found, ...$isOne ? [$line] : $parts);
        }

        return array_values(array_unique($found));
    }

    /**
     * Forget the run's files; imported products point at the images themselves, so those stay once any row was imported.
     */
    public function delete(SmartImportRun $run): void
    {
        if ($run->media_path === null) {
            return;
        }

        Storage::disk('private')->delete($this->listPath($run));

        if (! $run->rows()->where('status', RowStatus::Imported)->exists()) {
            Storage::disk('public')->deleteDirectory($run->media_path);
        }
    }

    /**
     * @param  list<array{name: string, path: string, row: int|null}>  $files
     * @return array<string, list<int>>
     */
    protected function buildIndex(array $files): array
    {
        $index = [];

        foreach ($files as $number => $file) {
            $this->indexFile($index, $number, $file);
        }

        return $index;
    }

    /**
     * Add one file to an index under every way it can be referred to.
     *
     * @param  array<string, list<int>>  $index
     * @param  array{name: string, path: string, row: int|null}  $file
     */
    protected function indexFile(array &$index, int $number, array $file): void
    {
        $key = $this->key($file['name']);
        $keys = [$this->key($file['path']), $key, $this->key(basename($key)), $this->key(pathinfo($key, PATHINFO_FILENAME))];

        for ($rest = $key; str_contains($rest, '/');) {
            $rest = explode('/', $rest, 2)[1];
            $keys[] = $rest;
        }

        foreach (array_unique($keys) as $entry) {
            $index[$entry][] = $number;
        }
    }

    protected function key(string $name): string
    {
        return mb_strtolower(ltrim(str_replace('\\', '/', rawurldecode(trim($name))), './'));
    }

    /**
     * The content decides the type; the name only chooses between endings of that type.
     */
    protected function extension(string $name, string $contents): ?string
    {
        $mime = (string) new \finfo(FILEINFO_MIME_TYPE)->buffer($contents);
        $fitting = array_values(array_intersect(MimeTypes::getDefault()->getExtensions($mime), array_diff(config('image_import.allowed_extensions', []), config('smart_import.extensions', []))));
        $stated = strtolower(pathinfo((string) (parse_url($name, PHP_URL_PATH) ?: $name), PATHINFO_EXTENSION));

        return in_array($stated, $fitting, true) ? $stated : $fitting[0] ?? null;
    }

    protected function isActive(string $extension, string $contents): bool
    {
        if (str_starts_with((string) MimeTypes::getDefault()->getMimeTypes($extension)[0], 'image/')) {
            return false;
        }

        $file = tmpfile();

        fwrite($file, $contents);
        fflush($file);

        return MediaContent::activeContentReason($extension, stream_get_meta_data($file)['uri']) !== null;
    }

    protected function listPath(SmartImportRun $run): string
    {
        return 'smart-imports/media/'.basename((string) $run->media_path).'.json';
    }
}
