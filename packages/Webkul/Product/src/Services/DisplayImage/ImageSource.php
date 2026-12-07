<?php

namespace Webkul\Product\Services\DisplayImage;

use Illuminate\Support\Facades\Storage;
use Webkul\Attribute\Contracts\Attribute;
use Webkul\Product\Contracts\DisplayImageSource;

class ImageSource implements DisplayImageSource
{
    /**
     * Return the public URL of a stored image path.
     */
    public function url(Attribute $attribute, mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? Storage::url($value) : null;
    }
}
