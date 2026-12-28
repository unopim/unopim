<?php

namespace Webkul\Admin\Exports;

use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\WithCustomCsvSettings;
use Webkul\DataTransfer\Helpers\Formatters\EscapeFormulaOperators;

class DataGridExport implements FromGenerator, WithCustomCsvSettings
{
    /**
     * Create a new instance.
     *
     * @param  mixed  $gridData
     * @return void
     */
    public function __construct(
        protected $gridData = []
    ) {}

    /**
     * generator to create large excel files without loading everything in memory at once with generator
     */
    public function generator(): \Generator
    {
        [$columns, $records] = $this->getColumnsAndRecords();

        yield $columns;

        foreach ($records as $record) {
            yield $this->getRecordData($record, $columns);
        }
    }

    /**
     * return columns and records from grid data
     */
    protected function getColumnsAndRecords(): array
    {
        if (isset($this->gridData['columns']) && is_array($this->gridData['columns'])) {
            return [
                $this->gridData['columns'],
                $this->gridData['records'],
            ];
        }

        $columns = [];

        $records = $this->gridData;

        foreach ($this->gridData as $key => $gridData) {
            $columns = array_keys((array) $gridData);

            break;
        }

        return [$columns, $records];
    }

    /**
     * Format record data in sort order of columns, escaping formula text.
     */
    protected function getRecordData(mixed $record, array $columns): array
    {
        $record = (array) $record;

        $recordData = [];

        foreach ($columns as $column) {
            $recordData[$column] = static::escape($record[$column] ?? '');
        }

        return $recordData;
    }

    /**
     * Text a spreadsheet would run as a formula, escaped; numbers, negative ones included, are kept as they are.
     */
    public static function escape(mixed $value): mixed
    {
        return is_numeric($value) ? $value : EscapeFormulaOperators::escapeValue($value);
    }

    /**
     * Settings for csv export
     */
    public function getCsvSettings(): array
    {
        return [
            'delimiter' => ',',
        ];
    }
}
