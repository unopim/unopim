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

    public function __construct() {}

    /**
     * Whether a workbook can be streamed without exhausting memory.
     */
    public function isSafe(string $path): bool
    {
        return $this->hasExcelGeometry($path);
    }

    /**
     * Whether the workbook holds no more merged ranges than a reader may keep in memory. Every XML part is
     * counted, since a workbook names the parts of its sheets itself.
     */
    public function fitsMergedRanges(string $path): bool
    {
        $left = (int) config('smart_import.limits.merged_ranges');
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }

        try {
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = (string) $zip->getNameIndex($index);
                $stream = str_ends_with(strtolower($name), '.xml') ? $zip->getStream($name) : null;

                if ($stream === null) {
                    continue;
                }

                if ($stream === false) {
                    return false;
                }

                try {
                    $left -= $this->countMergedRanges($stream, $left);
                } finally {
                    fclose($stream);
                }

                if ($left < 0) {
                    return false;
                }
            }
        } finally {
            $zip->close();
        }

        return true;
    }

    /**
     * Merged ranges in a part, read in pieces; counting ends once there are more than the given number.
     *
     * @param  resource  $stream
     */
    protected function countMergedRanges($stream, int $most): int
    {
        $found = 0;
        $carry = '';

        while (! feof($stream) && $found <= $most) {
            $text = $carry.fread($stream, static::GEOMETRY_SCAN_CHUNK);

            $found += (int) preg_match_all(self::MERGED_RANGE, $text);

            $carry = substr($text, -self::MERGED_RANGE_CARRY);
        }

        return $found;
    }
}
