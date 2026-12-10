<?php

namespace Webkul\SmartImport\Readers;

/**
 * Number formats that change what a number in a workbook means: leading zeros and percentages.
 */
class CellFormats
{
    public const string PERCENT = '%';

    protected const string RELATIONSHIPS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /**
     * Stream the rows holding such cells: by row number, the format of each cell by column index.
     *
     * @return \Generator<int, array<int, string>>
     */
    public function rows(string $path, string $sheet): \Generator
    {
        $zip = new \ZipArchive;

        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            return;
        }

        $styles = $this->styles($zip);
        $entry = $styles === [] ? null : $this->entry($zip, $sheet);

        $zip->close();

        $xml = new \XMLReader;

        if ($entry === null || ! @$xml->open("zip://{$path}#{$entry}", null, LIBXML_NONET | LIBXML_COMPACT)) {
            return;
        }

        try {
            yield from $this->stream($xml, $styles);
        } finally {
            $xml->close();
        }
    }

    /**
     * Every row is yielded, with or without such a cell, so the walk keeps pace with the rows being read instead
     * of running through the whole sheet for the first one. It ends once the sheet holds more rows and cells than a file may.
     *
     * @param  array<int, string>  $styles
     * @return \Generator<int, array<int, string>>
     */
    protected function stream(\XMLReader $xml, array $styles): \Generator
    {
        $budget = (int) config('smart_import.limits.stream_cells');
        $row = 0;
        $formats = [];

        while (@$xml->read()) {
            if ($xml->nodeType !== \XMLReader::ELEMENT) {
                continue;
            }

            if ($xml->localName === 'row') {
                if ($row > 0) {
                    yield $row => $formats;
                }

                if (--$budget < 0) {
                    return;
                }

                $row = (int) ($xml->getAttribute('r') ?? $row + 1);
                $formats = [];
            } elseif ($xml->localName === 'c') {
                if (--$budget < 0) {
                    return;
                }

                if (isset($styles[(int) $xml->getAttribute('s')])) {
                    $formats[$this->column((string) $xml->getAttribute('r'))] = $styles[(int) $xml->getAttribute('s')];
                }
            }
        }

        if ($row > 0) {
            yield $row => $formats;
        }
    }

    /**
     * The style indexes that matter, with the zeros to pad to or the percent mark.
     *
     * @return array<int, string>
     */
    protected function styles(\ZipArchive $zip): array
    {
        $xml = $this->parse($zip, 'xl/styles.xml');

        if (! $xml) {
            return [];
        }

        $codes = [9 => '0%', 10 => '0.00%'];

        foreach ($xml->xpath('//*[local-name()="numFmt"]') ?: [] as $format) {
            $codes[(int) $format['numFmtId']] = (string) $format['formatCode'];
        }

        $styles = [];

        foreach ($xml->xpath('//*[local-name()="cellXfs"]/*[local-name()="xf"]') ?: [] as $index => $style) {
            $code = $codes[(int) $style['numFmtId']] ?? '';

            if (preg_match('/^0{2,}$/', $code)) {
                $styles[$index] = $code;
            } elseif (preg_match('/^[#0.,]+%$/', $code)) {
                $styles[$index] = self::PERCENT;
            }
        }

        return $styles;
    }

    protected function entry(\ZipArchive $zip, string $sheet): ?string
    {
        $workbook = $this->parse($zip, 'xl/workbook.xml');
        $relations = $this->parse($zip, 'xl/_rels/workbook.xml.rels');

        foreach ($workbook ? $workbook->xpath('//*[local-name()="sheet"]') ?: [] : [] as $candidate) {
            if ((string) $candidate['name'] !== $sheet) {
                continue;
            }

            $id = (string) $candidate->attributes(self::RELATIONSHIPS)['id'];

            foreach ($relations ? $relations->xpath('//*[local-name()="Relationship"]') ?: [] : [] as $relation) {
                if ((string) $relation['Id'] === $id) {
                    $target = (string) $relation['Target'];

                    return str_starts_with($target, '/') ? ltrim($target, '/') : "xl/{$target}";
                }
            }
        }

        return null;
    }

    protected function parse(\ZipArchive $zip, string $entry): ?\SimpleXMLElement
    {
        return XmlPart::parse($zip, $entry);
    }

    protected function column(string $reference): int
    {
        $index = 0;

        foreach (str_split((string) preg_replace('/[^A-Z]/', '', $reference)) as $letter) {
            $index = $index * 26 + ord($letter ?: 'A') - 64;
        }

        return $index - 1;
    }
}
