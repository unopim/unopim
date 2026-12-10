<?php

namespace Webkul\SmartImport\Contracts;

use Webkul\SmartImport\Exceptions\UnreadableFileException;
use Webkul\SmartImport\Readers\RawRow;

interface TableReader
{
    /**
     * Whether this reader handles the given file extension.
     */
    public static function supports(string $extension): bool;

    /**
     * Open the file at the given absolute path.
     *
     * @throws UnreadableFileException
     */
    public function open(string $path): static;

    /**
     * Names of the tables the file holds, in file order.
     *
     * @return list<string>
     */
    public function sheets(): array;

    /**
     * Stream the rows of a sheet that hold at least one value.
     *
     * @return iterable<RawRow>
     */
    public function rows(string $sheet): iterable;
}
