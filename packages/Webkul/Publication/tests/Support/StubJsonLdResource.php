<?php

namespace Webkul\Publication\Tests\Support;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Stands in for a type's JSON-LD resource so the route tests can tell a negotiated JSON-LD
 * response from the HTML page without depending on the ProductPassport package.
 */
class StubJsonLdResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type'    => 'Product',
            'material' => $this->resource['material'] ?? null,
        ];
    }
}
