<?php

namespace Webkul\Product\Contracts;

use Webkul\Attribute\Contracts\Attribute;

interface DisplayImageSource
{
    /**
     * Return the URL of the image to show for a stored attribute value, or null when the value holds none.
     */
    public function url(Attribute $attribute, mixed $value): ?string;
}
