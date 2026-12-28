<?php

namespace Webkul\SmartImport\Media;

use Illuminate\Support\Facades\Storage;
use SimpleXMLElement;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Readers\XmlPart;
use ZipArchive;

/**
 * Pictures placed on the rows of an XLSX sheet.
 */
class SheetPictures
{
    protected const string RELATIONS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    protected const string DRAWING = 'http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing';

    protected const string MAIN = 'http://schemas.openxmlformats.org/drawingml/2006/main';

    /**
     * Store worksheet pictures with their row positions in the run's media library.
     */
    public function __construct(
        protected MediaLibrary $library
    ) {}

    /**
     * Keep the pictures placed on the sheet's rows as files of the run.
     */
    public function collect(SmartImportRun $run, string $sheet): void
    {
        $this->library->forgetRows($run);

        $zip = new ZipArchive;

        if (! str_ends_with((string) $run->file_path, '.xlsx') || $zip->open(Storage::disk('private')->path($run->file_path), ZipArchive::RDONLY) !== true) {
            return;
        }

        try {
            $this->read($run, $zip, $sheet);
        } finally {
            $zip->close();
        }

        $this->library->save($run);
    }

    protected function read(SmartImportRun $run, ZipArchive $zip, string $sheet): void
    {
        $workbook = $this->xml($zip, 'xl/workbook.xml');
        $bytes = 0;
        $left = (int) config('image_import.max_entries');
        $read = [];

        foreach ($workbook->sheets->sheet ?? [] as $entry) {
            if ((string) $entry['name'] !== $sheet) {
                continue;
            }

            $part = $this->relations($zip, 'xl/workbook.xml')[(string) $entry->attributes(self::RELATIONS)['id']]['part'] ?? '';

            foreach ($this->relations($zip, $part) as $relation) {
                if (str_ends_with($relation['type'], '/drawing') && ! isset($read[$relation['part']])) {
                    $read[$relation['part']] = true;

                    $this->readDrawing($run, $zip, $relation['part'], $bytes, $left);
                }
            }
        }
    }

    /**
     * A sheet may name the same drawing, and a drawing the same picture, any number of times, so each drawing is
     * read once and all of them share the bytes and pictures one sheet may bring.
     */
    protected function readDrawing(SmartImportRun $run, ZipArchive $zip, string $part, int &$bytes, int &$left): void
    {
        $drawing = $this->xml($zip, $part);
        $pictures = $this->relations($zip, $part);

        $drawing?->registerXPathNamespace('d', self::DRAWING);

        foreach ($drawing?->xpath('//d:twoCellAnchor|//d:oneCellAnchor') ?: [] as $anchor) {
            $anchor->registerXPathNamespace('a', self::MAIN);

            $row = (int) ($anchor->children(self::DRAWING)->from->row ?? 0) + 1;

            foreach ($anchor->xpath('.//a:blip') ?: [] as $blip) {
                $name = $pictures[(string) $blip->attributes(self::RELATIONS)['embed']]['part'] ?? '';
                $size = (int) ($zip->statName($name)['size'] ?? 0);
                $bytes += $size;

                if ($size === 0 || $size > (int) config('image_import.max_entry_size')) {
                    continue;
                }

                if ($left-- <= 0 || $bytes > (int) config('image_import.max_total_size')) {
                    return;
                }

                $this->library->add($run, $name, (string) $zip->getFromName($name), $row);
            }
        }
    }

    /**
     * Parts a part refers to, by relation id.
     *
     * @return array<string, array{type: string, part: string}>
     */
    protected function relations(ZipArchive $zip, string $part): array
    {
        $found = [];

        foreach ($this->xml($zip, dirname($part).'/_rels/'.basename($part).'.rels')->Relationship ?? [] as $relation) {
            $found[(string) $relation['Id']] = [
                'type' => (string) $relation['Type'],
                'part' => $this->resolve(dirname($part), (string) $relation['Target']),
            ];
        }

        return $found;
    }

    protected function resolve(string $folder, string $target): string
    {
        $path = [];

        foreach (explode('/', str_starts_with($target, '/') ? $target : "{$folder}/{$target}") as $segment) {
            match ($segment) {
                '', '.' => null,
                '..'    => array_pop($path),
                default => $path[] = $segment,
            };
        }

        return implode('/', $path);
    }

    protected function xml(ZipArchive $zip, string $part): ?SimpleXMLElement
    {
        return XmlPart::parse($zip, $part);
    }
}
