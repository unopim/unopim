<?php

namespace Webkul\Product\Services\DisplayImage;

use Illuminate\Support\Facades\Storage;
use Webkul\Attribute\Contracts\Attribute;
use Webkul\Core\Rules\FileOrImageValidValue;
use Webkul\Product\Contracts\DisplayImageSource;

class GallerySource implements DisplayImageSource
{
    /**
     * Return the URL of the first image in a gallery, skipping videos.
     */
    public function url(Attribute $attribute, mixed $value): ?string
    {
        $paths = is_array($value) ? $value : array_filter(explode(',', (string) $value));

        foreach ($paths as $path) {
            if (is_string($path) && in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), FileOrImageValidValue::IMAGE_ALLOWED_EXTENSIONS, true)) {
                return Storage::url($path);
            }
        }

        return null;
    }
}
