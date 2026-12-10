<?php

namespace Webkul\SmartImport\Readers;

use Webkul\DataTransfer\Helpers\Sources\Excel;

/**
 * Exposes the core reader's check against workbooks declaring impossible dimensions.
 */
class WorkbookGuard extends Excel
{
    public function __construct() {}

    /**
     * Whether a workbook can be streamed without exhausting memory.
     */
    public function isSafe(string $path): bool
    {
        return $this->hasExcelGeometry($path);
    }
}
