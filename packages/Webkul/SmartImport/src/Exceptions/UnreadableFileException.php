<?php

namespace Webkul\SmartImport\Exceptions;

class UnreadableFileException extends \RuntimeException
{
    /**
     * The message is kept as a key too, so a run that failed shows it in the language of whoever reads it.
     *
     * @param  array<string, mixed>  $replace
     */
    public function __construct(public readonly string $key, public readonly array $replace = [])
    {
        parent::__construct(trans($key, $replace));
    }

    /**
     * The file cannot be opened as the type its name claims.
     */
    public static function corrupt(): self
    {
        return new self('smart-import::app.errors.unreadable-file');
    }

    /**
     * An archive is damaged or holds more than allowed.
     */
    public static function unsafeArchive(): self
    {
        return new self('smart-import::app.errors.unsafe-archive');
    }

    /**
     * The characters of a text file cannot be told with certainty.
     */
    public static function unknownEncoding(): self
    {
        return new self('smart-import::app.errors.unknown-encoding');
    }

    /**
     * No reader is registered for the file type.
     */
    public static function unsupported(string $extension): self
    {
        return new self('smart-import::app.errors.unsupported-file', ['extension' => $extension]);
    }

    /**
     * The file holds no table with a header and data.
     */
    public static function noTable(): self
    {
        return new self('smart-import::app.errors.no-table');
    }

    /**
     * The file is larger than the configured limit.
     */
    public static function tooLarge(string $limit, int $max): self
    {
        return new self('smart-import::app.errors.too-many-'.$limit, ['max' => $max]);
    }

    /**
     * Reading the file would take more memory or time than a worker has, whatever its size on disk.
     */
    public static function tooMuchData(): self
    {
        return new self('smart-import::app.errors.too-much-data');
    }

    /**
     * One row or cell is longer than a reader may hold, usually because a quote is never closed.
     */
    public static function rowTooLong(): self
    {
        return new self('smart-import::app.errors.too-long-row');
    }
}
