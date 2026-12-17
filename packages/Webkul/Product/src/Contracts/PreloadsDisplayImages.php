<?php

namespace Webkul\Product\Contracts;

use Webkul\Attribute\Contracts\Attribute;

/**
 * A display image source that can load many values at once, so scanning a model's variants
 * costs one lookup per chunk instead of one per variant.
 */
interface PreloadsDisplayImages
{
    /**
     * Load whatever url() needs for these stored values of one attribute.
     *
     * @param  array<int, mixed>  $values
     */
    public function preload(Attribute $attribute, array $values): void;
}
