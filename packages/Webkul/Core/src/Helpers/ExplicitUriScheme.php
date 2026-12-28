<?php

namespace Webkul\Core\Helpers;

use HTMLPurifier_URIFilter;

class ExplicitUriScheme extends HTMLPurifier_URIFilter
{
    public $name = 'ExplicitUriScheme';

    /**
     * Allow local paths but require an explicit scheme for network locations.
     */
    public function filter(mixed &$uri, mixed $config, mixed $context): bool
    {
        if ($uri->scheme === null && $uri->host !== null && $context->get('EmbeddedURI', true)) {
            $uri->scheme = 'https';
        }

        return $uri->scheme !== null || ($uri->host === null && ! str_starts_with(str_replace('\\', '/', $uri->path), '//'));
    }
}
