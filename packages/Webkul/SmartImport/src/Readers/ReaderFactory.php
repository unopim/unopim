<?php

namespace Webkul\SmartImport\Readers;

use Webkul\SmartImport\Contracts\TableReader;
use Webkul\SmartImport\Exceptions\UnreadableFileException;

class ReaderFactory
{
    /**
     * Open a file with the first registered reader that handles its extension.
     *
     * @throws UnreadableFileException
     */
    public function make(string $path): TableReader
    {
        $extension = $this->typeOf($path);

        foreach (config('smart_import.readers', []) as $reader) {
            if (is_a($reader, TableReader::class, true) && $reader::supports($extension)) {
                return resolve($reader)->open($path);
            }
        }

        throw UnreadableFileException::unsupported($extension);
    }

    /**
     * The file's extension, unless it is a workbook saved under a text file's name.
     */
    protected function typeOf(string $path): string
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if (! in_array($extension, ['csv', 'txt', 'tsv'], true) || ! is_file($path)) {
            return $extension;
        }

        return match ((string) file_get_contents($path, length: 4)) {
            "PK\x03\x04"       => 'xlsx',
            "\xD0\xCF\x11\xE0" => 'xls',
            default            => $extension,
        };
    }
}
