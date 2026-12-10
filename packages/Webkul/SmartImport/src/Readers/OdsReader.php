<?php

namespace Webkul\SmartImport\Readers;

use PhpOffice\PhpSpreadsheet\Reader\BaseReader;
use PhpOffice\PhpSpreadsheet\Reader\Ods;
use Webkul\SmartImport\Exceptions\UnreadableFileException;
use ZipArchive;

/**
 * OpenDocument spreadsheets saved by LibreOffice, OpenOffice or Google Sheets.
 */
class OdsReader extends XlsReader
{
    protected const string CONTENT = 'content.xml';

    /**
     * Bytes and tags a sheet takes for each cell it may hold, with room for its styles.
     */
    protected const int BYTES_PER_CELL = 256;

    protected const int TAGS_PER_CELL = 8;

    public static function supports(string $extension): bool
    {
        return $extension === 'ods';
    }

    protected function reader(): BaseReader
    {
        return new Ods;
    }

    /**
     * The library inflates the whole sheet into memory just to list its sheets, so it is measured first.
     */
    protected function guard(string $path): void
    {
        $cells = (int) config('smart_import.limits.memory_cells');
        $zip = new ZipArchive;

        throw_unless($zip->open($path, ZipArchive::RDONLY) === true, UnreadableFileException::corrupt());

        try {
            throw_if($zip->statName(self::CONTENT) === false, UnreadableFileException::corrupt());

            throw_unless(
                XmlPart::fits($zip, self::CONTENT, $cells * self::BYTES_PER_CELL, $cells * self::TAGS_PER_CELL),
                UnreadableFileException::tooMuchData(),
            );
        } finally {
            $zip->close();
        }
    }
}
