<?php

namespace Webkul\DataTransfer\Tests\Support;

class StageRequiredTestImporter extends FilelessTestImporter
{
    /**
     * Require the link step through the method only, leaving $linkingRequired unset.
     */
    public function isLinkingRequired(): bool
    {
        return true;
    }

    /**
     * Require the index step through the method only, leaving $indexingRequired unset.
     */
    public function isIndexingRequired(): bool
    {
        return true;
    }
}
