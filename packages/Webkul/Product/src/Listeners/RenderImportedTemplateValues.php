<?php

namespace Webkul\Product\Listeners;

use Webkul\Product\Templates\RenderedValueIndexer;

class RenderImportedTemplateValues
{
    /**
     * Create a new listener instance.
     */
    public function __construct(
        protected RenderedValueIndexer $indexer
    ) {}

    /**
     * Render the template values of the products an import batch saved, with their variants.
     */
    public function handle(array $productIds): void
    {
        $this->indexer->sync($productIds, inline: true);
    }
}
