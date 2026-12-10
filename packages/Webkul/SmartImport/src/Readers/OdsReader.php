<?php

namespace Webkul\SmartImport\Readers;

use PhpOffice\PhpSpreadsheet\Reader\BaseReader;
use PhpOffice\PhpSpreadsheet\Reader\Ods;
use Webkul\SmartImport\Exceptions\UnreadableFileException;
use XMLReader;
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

    /**
     * The other parts the library reads whole.
     */
    protected const array PARTS = ['META-INF/manifest.xml', 'styles.xml', 'meta.xml', 'settings.xml'];

    protected const int PART_BYTES = 20971520;

    public static function supports(string $extension): bool
    {
        return $extension === 'ods';
    }

    protected function reader(): BaseReader
    {
        return new Ods;
    }

    /**
     * The library inflates every part into memory, the first of them just to tell the file type, so all are
     * measured first. It then makes a cell of whatever a row holds, so the cells are counted the same way.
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

            foreach (self::PARTS as $part) {
                throw_unless(
                    $zip->statName($part) === false || XmlPart::fits($zip, $part, self::PART_BYTES, (int) config('smart_import.limits.xml_tags')),
                    UnreadableFileException::tooMuchData(),
                );
            }
        } finally {
            $zip->close();
        }

        throw_if($this->valuedCells($path, $cells) > $cells, UnreadableFileException::tooMuchData());
    }

    /**
     * Cells the library would create: every child of a row stating a value type, as often as it and its row
     * repeat, whatever the child is called. Counting ends once there are more than the given number.
     */
    protected function valuedCells(string $path, int $most): int
    {
        $xml = new XMLReader;

        throw_unless(@$xml->open("zip://{$path}#".self::CONTENT, null, LIBXML_NONET | LIBXML_COMPACT), UnreadableFileException::corrupt());

        $cells = 0;
        $rowDepth = null;
        $rowRepeats = 1;

        try {
            while ($cells <= $most && @$xml->read()) {
                if ($xml->nodeType !== XMLReader::ELEMENT) {
                    continue;
                }

                if ($xml->localName === 'table-row') {
                    $rowDepth = $xml->depth;
                    $rowRepeats = max(1, (int) $this->attribute($xml, 'number-rows-repeated'));
                } elseif ($rowDepth !== null && $xml->depth <= $rowDepth) {
                    $rowDepth = null;
                } elseif ($xml->depth === $rowDepth + 1 && $rowDepth !== null && $this->attribute($xml, 'value-type') !== null) {
                    $cells += $rowRepeats * max(1, (int) $this->attribute($xml, 'number-columns-repeated'));
                }
            }
        } finally {
            $xml->close();
        }

        return $cells;
    }

    /**
     * An attribute of the current element by its name alone, since a file chooses its own prefixes.
     */
    protected function attribute(XMLReader $xml, string $name): ?string
    {
        $value = null;

        for ($has = $xml->moveToFirstAttribute(); $has && $value === null; $has = $xml->moveToNextAttribute()) {
            $value = $xml->localName === $name ? $xml->value : null;
        }

        $xml->moveToElement();

        return $value;
    }
}
