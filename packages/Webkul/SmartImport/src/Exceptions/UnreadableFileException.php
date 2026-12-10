<?php

namespace Webkul\SmartImport\Exceptions;

class UnreadableFileException extends \RuntimeException
{
    /**
     * The file cannot be opened as the type its name claims.
     */
    public static function corrupt(): self
    {
        return new self(trans('smart-import::app.errors.unreadable-file'));
    }

    /**
     * An archive is damaged or holds more than allowed.
     */
    public static function unsafeArchive(): self
    {
        return new self(trans('smart-import::app.errors.unsafe-archive'));
    }

    /**
     * The characters of a text file cannot be told with certainty.
     */
    public static function unknownEncoding(): self
    {
        return new self(trans('smart-import::app.errors.unknown-encoding'));
    }

    /**
     * No reader is registered for the file type.
     */
    public static function unsupported(string $extension): self
    {
        return new self(trans('smart-import::app.errors.unsupported-file', ['extension' => $extension]));
    }

    /**
     * The file holds no table with a header and data.
     */
    public static function noTable(): self
    {
        return new self(trans('smart-import::app.errors.no-table'));
    }

    /**
     * The file is larger than the configured limit.
     */
    public static function tooLarge(string $limit, int $max): self
    {
        return new self(trans('smart-import::app.errors.too-many-'.$limit, ['max' => $max]));
    }
}
