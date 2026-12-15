<?php

namespace Webkul\SmartImport\Analysis;

final readonly class DetectedTable
{
    /**
     * Keep the sheet, header position and column order used when reading table rows.
     *
     * @param  int  $headerRow  Row number holding the column names
     * @param  list<string>  $columns  Unique column names, by cell index
     */
    public function __construct(
        public string $sheet,
        public int $headerRow,
        public array $columns,
    ) {}

    /**
     * Hash identifying files with the same columns, whatever their order or letter case.
     */
    public function fingerprint(): string
    {
        $columns = array_map(mb_strtolower(...), $this->columns);

        sort($columns);

        return hash('sha256', implode("\n", $columns));
    }
}
