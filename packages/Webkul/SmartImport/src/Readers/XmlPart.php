<?php

namespace Webkul\SmartImport\Readers;

use SimpleXMLElement;
use ZipArchive;

/**
 * An XML part of a zipped workbook, measured by the work parsing it takes rather than by its size in the archive.
 */
class XmlPart
{
    protected const int BYTES = 20971520;

    protected const int CHUNK = 1048576;

    /**
     * The parsed part, or null when it is missing, malformed or holds more than a parser should build in memory.
     */
    public static function parse(ZipArchive $zip, string $entry): ?SimpleXMLElement
    {
        if (! self::fits($zip, $entry, self::BYTES, (int) config('smart_import.limits.xml_tags'))) {
            return null;
        }

        $xml = simplexml_load_string((string) $zip->getFromName($entry), options: LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return $xml === false ? null : $xml;
    }

    /**
     * Whether a part inflates to no more than these bytes and tags. It is read as a stream, so an archive
     * that understates the size of a part is caught as well.
     */
    public static function fits(ZipArchive $zip, string $entry, int $bytes, int $tags): bool
    {
        $size = (int) ($zip->statName($entry)['size'] ?? 0);

        $stream = $size === 0 || $size > $bytes ? false : $zip->getStream($entry);

        if ($stream === false) {
            return false;
        }

        try {
            while (! feof($stream)) {
                $chunk = (string) fread($stream, self::CHUNK);

                $bytes -= strlen($chunk);
                $tags -= substr_count($chunk, '<');

                if ($bytes < 0 || $tags < 0) {
                    return false;
                }
            }
        } finally {
            fclose($stream);
        }

        return true;
    }
}
