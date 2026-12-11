<?php

use Webkul\Admin\Exports\DataGridExport;

it('escapes exported text a spreadsheet would run as a formula', function () {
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
