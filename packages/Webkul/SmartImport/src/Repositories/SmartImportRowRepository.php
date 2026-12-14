<?php

namespace Webkul\SmartImport\Repositories;

use Webkul\Core\Eloquent\Repository;
use Webkul\SmartImport\Contracts\SmartImportRow;

class SmartImportRowRepository extends Repository
{
    public function model(): string
    {
        return SmartImportRow::class;
    }
}
