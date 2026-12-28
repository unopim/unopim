<?php

namespace Webkul\DataTransfer\Jobs\Export\File;

use Illuminate\Support\Facades\File;
use Webkul\DataTransfer\Contracts\JobTrack as JobTrackContract;

class JSONFileBuffer implements \Iterator
{
    const FILE_PREFIX = 'unopim_buffer_';

    /**
     * Job track meta key that remembers the export's buffer file across a pause.
     */
    public const META_KEY = 'export_buffer';

    /** @var string */
    protected $filename;

    /** @var \SplFileObject|null */
    protected $file;

    public function __construct(?string $filename = null)
    {
        $this->filename = tempnam(sys_get_temp_dir(), $filename ?? self::FILE_PREFIX);
        $this->openFile();
    }

    public static function initialize($export): self
    {
        $filename = sprintf('%s%s_', JSONFileBuffer::FILE_PREFIX, $export->id);

        return new self($filename);
    }

    /**
     * Reopen the buffer an earlier run of the export left in the temp directory, if it is still there.
     */
    public static function reopen(JobTrackContract $export): ?self
    {
        $path = self::storedPath($export);

        return $path === null ? null : self::load($path);
    }

    /**
     * Remember the buffer on the export by file name only, so the server's temp path never reaches the browser.
     */
    public function rememberOn(JobTrackContract $export): void
    {
        $export->forceFill([
            'meta' => array_merge((array) $export->meta, [self::META_KEY => basename($this->filename)]),
        ])->save();
    }

    /**
     * Delete the buffer remembered on the export and forget it.
     */
    public static function discard(JobTrackContract $export): void
    {
        $meta = (array) $export->meta;

        if (! array_key_exists(self::META_KEY, $meta)) {
            return;
        }

        $path = self::storedPath($export);

        if ($path !== null) {
            File::delete($path);
        }

        unset($meta[self::META_KEY]);

        $export->forceFill(['meta' => $meta])->save();
    }

    /**
     * Whether the export remembers a buffer from an earlier run.
     */
    public static function isRememberedOn(JobTrackContract $export): bool
    {
        return array_key_exists(self::META_KEY, (array) $export->meta);
    }

    /**
     * Resolve the remembered file name inside the temp directory, accepting only this export's buffer files.
     */
    protected static function storedPath(JobTrackContract $export): ?string
    {
        $name = ((array) $export->meta)[self::META_KEY] ?? null;

        if (! is_string($name) || $name === '') {
            return null;
        }

        $name = basename($name);

        if (! str_starts_with($name, sprintf('%s%s_', self::FILE_PREFIX, $export->id))) {
            return null;
        }

        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.$name;

        return is_file($path) ? $path : null;
    }

    protected function openFile(): void
    {
        $this->file = new \SplFileObject($this->filename, 'a+');
        $this->file->setFlags(\SplFileObject::READ_AHEAD | \SplFileObject::SKIP_EMPTY);
    }

    public static function load(string $filename): self
    {
        throw_unless(file_exists($filename), \InvalidArgumentException::class, "File not found: {$filename}");

        $instance = (new \ReflectionClass(self::class))->newInstanceWithoutConstructor();
        $instance->filename = $filename;
        $instance->openFile();

        return $instance;
    }

    public function write($item, array $options = []): void
    {
        if (! is_array($item) && ! is_scalar($item)) {
            throw new \Exception(
                sprintf('%s only supports items of type scalar or array', self::class)
            );
        }

        $this->file->fwrite(json_encode($item).PHP_EOL);
    }

    public function current(): mixed
    {
        return json_decode($this->file->current(), true);
    }

    public function next(): void
    {
        $this->file->next();
    }

    public function key(): int
    {
        return $this->file->key();
    }

    public function valid(): bool
    {
        return $this->file->valid();
    }

    public function rewind(): void
    {
        $this->file->rewind();
    }

    public function getFilename(): string
    {
        return $this->filename;
    }

    public function delete(): void
    {
        $this->file = null;

        if ($this->filename && is_file($this->filename)) {
            @unlink($this->filename);
        }

        $this->filename = '';
    }

    public function __sleep(): array
    {
        return ['filename'];
    }

    public function __wakeup(): void
    {
        $this->openFile();
    }

    public function __destruct()
    {
        $this->file = null;
    }
}
