<?php

use Webkul\Admin\Exports\DataGridExport;
use Webkul\Admin\Jobs\ExportDataGridSelection;

it('escapes exported text a spreadsheet would run as a formula', function (): void {
    $export = new DataGridExport([
        ['sku' => '=HYPERLINK("http://x")', 'name' => '@SUM(A1)', 'price' => '-5.00', 'qty' => 3, 'note' => 'plain'],
    ]);

    $rows = iterator_to_array($export->generator(), false);

    expect($rows[1])->toBe([
        'sku'   => '\'=HYPERLINK("http://x")\'',
        'name'  => "'@SUM(A1)'",
        'price' => '-5.00',
        'qty'   => 3,
        'note'  => 'plain',
    ]);
});

it('escapes formula text in the csv a queued selection export writes', function (): void {
    $job = new class extends ExportDataGridSelection
    {
        public function __construct() {}

        public function csvCell(mixed $value): string
        {
            return $this->cell($value);
        }
    };

    expect($job->csvCell('=1+1'))->toBe("'=1+1'")
        ->and($job->csvCell('-5.00'))->toBe('-5.00')
        ->and($job->csvCell(['a' => 1]))->toBe('{"a":1}');
});
