<?php

namespace Webkul\SmartImport\Media;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Webkul\SmartImport\Exceptions\UnreadableFileException;
use Webkul\SmartImport\Models\SmartImportRun;
use ZipArchive;

/**
 * Reads uploaded ZIP files, including ZIP files inside them, within the limits for image imports.
 */
class Archive
{
    protected const int DEPTH = 1;

    protected int $entries = 0;

    protected int $bytes = 0;

    /**
     * Largest table found, as path and size.
     *
     * @var array{path: string, name: string, size: int}|null
     */
    protected ?array $table = null;

    /**
     * Store supported pictures extracted alongside the supplier spreadsheet in the run's library.
     */
    public function __construct(
        protected MediaLibrary $library
    ) {}

    /**
     * Keep the images of an archive and make its largest table the run's file.
     *
     * @throws UnreadableFileException
     */
    public function unpack(SmartImportRun $run, string $path): void
    {
        $this->entries = $this->bytes = 0;
        $this->table = null;

        $this->read($run, Storage::disk('private')->path($path), 0);

        $this->library->save($run);

        throw_if($this->table === null, UnreadableFileException::noTable());

        $run->update(['file_path' => $this->table['path'], 'file_name' => mb_substr($this->table['name'], 0, 255)]);

        Storage::disk('private')->delete($path);
    }

    protected function read(SmartImportRun $run, string $file, int $depth): void
    {
        $zip = new ZipArchive;

        throw_if($zip->open($file, ZipArchive::RDONLY) !== true, UnreadableFileException::unsafeArchive());

        try {
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $stat = $zip->statIndex($index);
                $name = str_replace('\\', '/', (string) ($stat['name'] ?? ''));

                if ($stat === false || str_ends_with($name, '/') || str_starts_with($name, '__MACOSX/') || str_starts_with(basename($name), '.')) {
                    continue;
                }

                $this->readEntry($run, $zip, $index, $name, $stat, $depth);
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * @param  array<string, mixed>  $stat
     */
    protected function readEntry(SmartImportRun $run, ZipArchive $zip, int $index, string $name, array $stat, int $depth): void
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $isZip = $extension === 'zip' && $depth < self::DEPTH;
        $isTable = $extension !== 'zip' && in_array($extension, config('smart_import.extensions', []), true);

        if (! $isZip && ! $isTable && ! in_array($extension, config('image_import.allowed_extensions', []), true)) {
            return;
        }

        $limit = match (true) {
            $isZip   => (int) config('image_import.max_total_size'),
            $isTable => (int) config('smart_import.limits.file_kilobytes') * 1024,
            default  => (int) config('image_import.max_entry_size'),
        };

        if ($stat['size'] > $limit) {
            return;
        }

        $this->count((int) $stat['size'], (int) $stat['comp_size']);

        $copy = tmpfile();
        $stream = $zip->getStreamIndex($index);

        if ($stream === false) {
            return;
        }

        $written = @stream_copy_to_stream($stream, $copy, $limit + 1);

        fclose($stream);

        throw_if($written !== (int) $stat['size'], UnreadableFileException::unsafeArchive());

        if ($isZip) {
            $this->read($run, stream_get_meta_data($copy)['uri'], $depth + 1);

            return;
        }

        rewind($copy);

        if (! $isTable) {
            $this->library->add($run, $name, (string) stream_get_contents($copy));
        } elseif ($written > ($this->table['size'] ?? 0)) {
            $this->keepTable($copy, basename($name), $extension, $written);
        }
    }

    /**
     * @param  resource  $copy
     */
    protected function keepTable(mixed $copy, string $name, string $extension, int $size): void
    {
        if ($this->table !== null) {
            Storage::disk('private')->delete($this->table['path']);
        }

        $path = 'smart-imports/'.Str::uuid().'.'.$extension;

        Storage::disk('private')->put($path, $copy);

        $this->table = ['path' => $path, 'name' => $name, 'size' => $size];
    }

    /**
     * Charge an entry the size the archive states for it, before anything is inflated. The entry must then inflate
     * to exactly that size, so the limits hold for an archive that understates its entries as well.
     *
     * @throws UnreadableFileException
     */
    protected function count(int $size, int $compressed): void
    {
        $this->entries++;
        $this->bytes += $size;

        $isTooMuch = $this->entries > (int) config('image_import.max_entries')
            || $this->bytes > (int) config('image_import.max_total_size')
            || $size > max(1, $compressed) * (float) config('image_import.max_compression_ratio');

        throw_if($isTooMuch, UnreadableFileException::unsafeArchive());
    }
}
