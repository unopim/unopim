<?php

namespace Webkul\SmartImport\Repositories;

use Webkul\Core\Eloquent\Repository;
use Webkul\SmartImport\Contracts\SmartImportRun;

class SmartImportRunRepository extends Repository
{
    public function model(): string
    {
        return SmartImportRun::class;
    }

    /**
     * Version of the file the latest run of a feed took.
     */
    public function lastFeedVersion(string $feed): ?string
    {
        return $this->getModel()->newQuery()->where('feed', mb_substr($feed, 0, 100))->latest('id')->value('feed_version');
    }
}
