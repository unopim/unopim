<?php

use Webkul\Product\Services\DisplayImage\GallerySource;
use Webkul\Product\Services\DisplayImage\ImageSource;

return [
    'image' => [
        'source' => ImageSource::class,
        'sort'   => 10,
    ],

    'gallery' => [
        'source' => GallerySource::class,
        'sort'   => 20,
    ],
];
