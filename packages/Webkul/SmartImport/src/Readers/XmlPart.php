<?php

namespace Webkul\SmartImport\Readers;

use SimpleXMLElement;
use ZipArchive;

/**
 * An XML part of a zipped workbook, measured by the work parsing it takes rather than by its size in the archive.
 */
class XmlPart
{
    protected const string RELATIONSHIPS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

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

        $xml = simplexml_load_string((string) $zip->getFromName($entry), options: LIBXML_NONET | LIBXML_COMPACT | LIBXML_NOERROR | LIBXML_NOWARNING);

        return $xml === false ? null : $xml;
    }

    /**
     * The name and the part of every sheet a workbook lists, or null when the workbook does not say or
     * names a relationship twice, which readers settle differently.
     *
     * @return list<array{name: string, part: string}>|null
     */
    public static function sheets(ZipArchive $zip): ?array
    {
        $relations = self::parse($zip, 'xl/_rels/workbook.xml.rels');

        if (! $relations instanceof SimpleXMLElement) {
            return null;
        }

        $targets = [];

        foreach ($relations->xpath('//*[local-name()="Relationship"]') ?: [] as $relation) {
            $target = (string) $relation['Target'];

            if (isset($targets[(string) $relation['Id']])) {
                return null;
            }

            $targets[(string) $relation['Id']] = str_starts_with($target, '/') ? ltrim($target, '/') : "xl/{$target}";
        }

        unset($relations);

        $workbook = self::parse($zip, 'xl/workbook.xml');

        if (! $workbook instanceof SimpleXMLElement) {
            return null;
        }

        $parts = [];

        foreach ($workbook->xpath('//*[local-name()="sheet"]') ?: [] as $sheet) {
            $parts[] = [
                'name' => (string) $sheet['name'],
                'part' => $targets[(string) $sheet->attributes(self::RELATIONSHIPS)['id']] ?? '',
            ];
        }

        return $parts;
    }

    /**
     * Whether a part inflates to no more than these bytes, and these tags and attributes together, which size
     * the tree a parser builds. It is read as a stream, so an archive that understates the size of a part is caught as well.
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
                $tags -= substr_count($chunk, '<') + substr_count($chunk, '=');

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
