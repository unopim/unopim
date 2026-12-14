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
     * Bytes a sheet takes for each cell it may hold, with room for its styles.
     */
    protected const int BYTES_PER_CELL = 256;

    /**
     * The other parts the library reads whole.
     */
    protected const array PARTS = ['META-INF/manifest.xml', 'styles.xml', 'meta.xml', 'settings.xml'];

    protected const int PART_BYTES = 20971520;

    /**
     * Elements the library keeps an object for, besides cells and columns.
     */
    protected const array NAMED = ['named-range', 'named-expression', 'database-range'];

    /**
     * Whether this reader handles the given file extension.
     */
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
                XmlPart::fits($zip, self::CONTENT, $cells * self::BYTES_PER_CELL, (int) config('smart_import.limits.xml_tags')),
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

        throw_if($this->cellsMade($path, $cells) > $cells, UnreadableFileException::tooMuchData());
    }

    /**
     * What the library would keep in memory, in cells: every child of a row stating a value type, as often as
     * it and its row repeat, whatever the child is called, and every other child of a row once; every column a sheet declares, as often as it
     * repeats; and every merged cell and named range. More sheets than a file may hold count as too many
     * cells. Counting ends once there are more than the given number.
     */
    protected function cellsMade(string $path, int $most): int
    {
        $xml = new XMLReader;

        throw_unless(@$xml->open("zip://{$path}#".self::CONTENT, null, LIBXML_NONET | LIBXML_COMPACT), UnreadableFileException::corrupt());

        $cells = 0;
        $sheets = (int) config('smart_import.limits.sheets');
        $rowDepth = null;
        $rowRepeats = 1;

        try {
            while ($cells <= $most && @$xml->read()) {
                if ($xml->nodeType !== XMLReader::ELEMENT) {
                    continue;
                }

                if ($rowDepth !== null && $xml->depth <= $rowDepth) {
                    $rowDepth = null;
                }

                if ($xml->localName === 'table-row') {
                    $rowDepth = $xml->depth;
                    $rowRepeats = max(1, (int) $this->attribute($xml, 'number-rows-repeated'));
                } elseif ($xml->localName === 'table') {
                    $cells += --$sheets < 0 ? $most + 1 : 0;
                } elseif ($xml->localName === 'table-column') {
                    $cells += max(1, (int) $this->attribute($xml, 'number-columns-repeated'));
                } elseif ($rowDepth !== null && $xml->depth === $rowDepth + 1) {
                    $cells += $this->attribute($xml, 'value-type') === null ? 1 : $rowRepeats * max(1, (int) $this->attribute($xml, 'number-columns-repeated'));
                } elseif (in_array($xml->localName, self::NAMED, true) || $this->attribute($xml, 'number-rows-spanned') !== null || $this->attribute($xml, 'number-columns-spanned') !== null) {
                    $cells++;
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
