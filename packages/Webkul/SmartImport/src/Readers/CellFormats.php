<?php

namespace Webkul\SmartImport\Readers;

/**
 * Number formats that change what a number in a workbook means: leading zeros and percentages.
 */
class CellFormats
{
    public const string PERCENT = '%';

    /**
     * The most leading zeros a format may pad a number to; longer codes are ignored.
     */
    public const int MAX_ZEROS = 32;

    /**
     * The zero padding or percent mark a number format code stands for, or null when it changes nothing.
     */
    public static function rule(string $code): ?string
    {
        if (preg_match('/^0{2,'.self::MAX_ZEROS.'}$/', $code)) {
            return $code;
        }

        return preg_match('/^[#0.,]+%$/', $code) ? self::PERCENT : null;
    }

    /**
     * @var array<string, array{styles: array<int, string>, entries: array<string, string>}>
     */
    protected array $parts = [];

    /**
     * Stream the rows holding such cells: by row number, the format of each cell by column index.
     *
     * @return \Generator<int, array<int, string>>
     */
    public function rows(string $path, string $sheet): \Generator
    {
        ['styles' => $styles, 'entries' => $entries] = $this->parts[$path] ??= $this->parts($path);
        $entry = $styles === [] ? null : $entries[$sheet] ?? null;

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

            if (($rule = self::rule($code)) !== null) {
                $styles[$index] = $rule;
            }
        }

        return $styles;
    }

    /**
     * The styles and the part of every sheet, read once per file however many sheets are walked.
     *
     * @return array{styles: array<int, string>, entries: array<string, string>}
     */
    protected function parts(string $path): array
    {
        $zip = new \ZipArchive;

        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            return ['styles' => [], 'entries' => []];
        }

        $styles = $this->styles($zip);
        $entries = $styles === [] ? [] : array_filter(array_column(XmlPart::sheets($zip) ?? [], 'part', 'name'), fn (string $part): bool => $part !== '');

        $zip->close();

        return ['styles' => $styles, 'entries' => $entries];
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
