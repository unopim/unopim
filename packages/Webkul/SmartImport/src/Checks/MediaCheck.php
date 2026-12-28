<?php

namespace Webkul\SmartImport\Checks;

use Illuminate\Support\Collection;
use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Contracts\RowCheck;
use Webkul\SmartImport\Media\MediaLibrary;
use Webkul\SmartImport\Media\References;

/**
 * Files named in the rows should have been uploaded; links are only tried when importing.
 */
class MediaCheck implements RowCheck
{
    /**
     * Use catalog media types and the files attached to this run to resolve references.
     */
    public function __construct(
        protected Catalog $catalog,
        protected MediaLibrary $library,
    ) {}

    /**
     * Warn when a media reference cannot be matched to a link or stored file.
     */
    public function check(CheckContext $context, Collection $rows): void
    {
        $attributes = $this->catalog->mediaAttributes();

        foreach ($rows as $row) {
            $hints = [(string) $row->sku, (string) $row->value('name')];

            foreach ($row->fields as $field) {
                foreach (isset($attributes[$field['to']]) ? $this->library->references($context->run, $field['value'], $hints) : [] as $reference) {
                    $isKnown = References::isLink($reference)
                        || str_starts_with(strtolower($reference), 'data:image/')
                        || $this->library->find($context->run, $reference, $hints) !== null;

                    if (! $isKnown) {
                        $context->note($row, 'media_missing', $field['to'], mb_substr($reference, 0, 300));
                    }
                }
            }
        }
    }
}
