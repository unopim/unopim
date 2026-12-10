<?php

namespace Webkul\SmartImport\Readers;

use PhpOffice\PhpSpreadsheet\Reader\BaseReader;
use PhpOffice\PhpSpreadsheet\Reader\Ods;

/**
 * OpenDocument spreadsheets saved by LibreOffice, OpenOffice or Google Sheets.
 */
class OdsReader extends XlsReader
{
    public static function supports(string $extension): bool
    {
        return $extension === 'ods';
    }

    protected function reader(): BaseReader
    {
        return new Ods;
    }
}
