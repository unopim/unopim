<?php

namespace Webkul\SmartImport\Readers;

use Webkul\DataTransfer\Helpers\Sources\Excel;
use ZipArchive;

/**
 * Exposes the core reader's check against workbooks declaring impossible dimensions.
 */
class WorkbookGuard extends Excel
{
    protected const string MERGED_RANGE = '/<(?:[\w.-]+:)?mergeCell[\s\/>]/';

    /**
     * Shorter than the shortest match, so a range is never counted in two pieces.
     */
    protected const int MERGED_RANGE_CARRY = 10;

    /**
     * The only place the geometry scan looks for sheets.
     */
    protected const string SHEET_PART = '#^xl/worksheets/[^/]+\.xml$#i';

    /**
     * Inspect workbook geometry without opening the import source in the parent constructor.
     */
    public function __construct() {}

    /**
     * Whether a workbook can be streamed without exhausting memory.
     */
    public function isSafe(string $path): bool
    {
        return $this->hasExcelGeometry($path);
    }

    /**
     * Whether the file opens as an archive at all.
     */
    public function isArchive(string $path): bool
    {
        $zip = new ZipArchive;

        return $zip->open($path, ZipArchive::RDONLY) === true && $zip->close();
    }

    /**
     * Whether the workbook inflates to no more bytes than a file may ask a reader to go through, and holds
     * no more merged ranges than a reader may keep in memory. Every entry is measured as it inflates, since
     * a workbook names the parts of its sheets itself and an archive may understate their size.
     */
    public function fits(string $path): bool
    {
        $ranges = (int) config('smart_import.limits.merged_ranges');
        $bytes = (int) config('smart_import.limits.workbook_kilobytes') * 1024;
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }

        try {
            for ($index = 0; $index < $zip->numFiles; $index++) {
                if (str_ends_with((string) $zip->getNameIndex($index), '/')) {
                    continue;
                }

                $stream = $zip->getStreamIndex($index);

                if ($stream === false) {
                    return false;
                }

                try {
                    $this->measure($stream, $ranges, $bytes);
                } finally {
                    fclose($stream);
                }

                if ($ranges < 0 || $bytes < 0) {
                    return false;
                }
            }

            return $this->hasOwnParts($zip);
        } finally {
            $zip->close();
        }
    }

    /**
     * Whether the workbook lists no more sheets than a reader may open, each kept in a part of its own. A
     * reader goes through the part of every sheet it lists, so sheets sharing one would multiply that work.
     * A sheet kept outside xl/worksheets/ is refused too, as the geometry scan never reads it.
     */
    protected function hasOwnParts(ZipArchive $zip): bool
    {
        $sheets = XmlPart::sheets($zip);

        return $sheets !== null
            && count($sheets) <= (int) config('smart_import.limits.sheets')
            && count(array_unique(array_column($sheets, 'part'))) === count($sheets)
            && array_filter(array_column($sheets, 'part'), fn (string $part): bool => ! preg_match(self::SHEET_PART, $part)) === [];
    }

    /**
     * Take the bytes and merged ranges of an entry off what is left of both, read in pieces; reading ends
     * once either is spent.
     *
     * @param  resource  $stream
     */
    protected function measure($stream, int &$ranges, int &$bytes): void
    {
        $carry = '';

        while (! feof($stream) && $ranges >= 0 && $bytes >= 0) {
            $chunk = (string) fread($stream, static::GEOMETRY_SCAN_CHUNK);
            $text = $carry.$chunk;

            $bytes -= strlen($chunk);
            $ranges -= (int) preg_match_all(self::MERGED_RANGE, $text);

            $carry = substr($text, -self::MERGED_RANGE_CARRY);
        }
    }
}
