<?php

namespace Webkul\Product\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Webkul\Product\Listeners\CopyVariantStructure;
use Webkul\Product\Listeners\RenderImportedTemplateValues;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event handler mappings for the application.
     *
     * @var array
     */
    protected $listen = [
        'catalog.attribute_family.copied' => [
            CopyVariantStructure::class.'@handle',
        ],

        'data_transfer.imports.batch.product.save.after' => [
            RenderImportedTemplateValues::class.'@handle',
        ],
    ];
}
