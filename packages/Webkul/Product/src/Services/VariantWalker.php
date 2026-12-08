<?php

namespace Webkul\Product\Services;

use Illuminate\Support\Collection;
use Webkul\Product\Contracts\VariantWalker as VariantWalkerContract;
use Webkul\Product\Models\Product;

/**
 * Reads a product's variants one level at a time, in chunks of ids, parent ids and values only,
 * so a lookup over a large model never loads the whole tree. Subclasses tune the limits by
 * redeclaring the constants.
 */
class VariantWalker implements VariantWalkerContract
{
    /**
     * Deepest variant level below a product model; also ends a corrupt parent_id cycle.
     */
    protected const MAX_DEPTH = 3;

    /**
     * Number of variants read per query.
     */
    protected const CHUNK_SIZE = 100;

    /**
     * Most variants read for one lookup, so a large model without a match stays cheap.
     */
    protected const SCAN_LIMIT = 1000;

    /**
     * {@inheritDoc}
     */
    public function first(Product $product, callable $find, ?callable $beforeChunk = null): mixed
    {
        if (! $product->id) {
            return null;
        }

        $visited = [(int) $product->id => true];

        $parentIds = [(int) $product->id];

        $found = null;

        $scanned = 0;

        for ($depth = 1; $depth <= static::MAX_DEPTH && $parentIds !== [] && $found === null && $scanned < static::SCAN_LIMIT; $depth++) {
            $childIds = [];

            $product->newQuery()
                ->select(['id', 'parent_id', 'values'])
                ->whereIn('parent_id', $parentIds)
                ->chunkById(static::CHUNK_SIZE, function (Collection $variants) use (&$found, &$visited, &$childIds, &$scanned, $find, $beforeChunk): bool {
                    $variants = $variants
                        ->reject(fn (Product $variant): bool => isset($visited[(int) $variant->id]))
                        ->take(static::SCAN_LIMIT - $scanned);

                    if ($beforeChunk) {
                        $beforeChunk($variants);
                    }

                    foreach ($variants as $variant) {
                        $visited[(int) $variant->id] = true;

                        $scanned++;

                        $found = $find($variant);

                        if ($found !== null) {
                            return false;
                        }

                        $childIds[] = (int) $variant->id;
                    }

                    return $scanned < static::SCAN_LIMIT;
                });

            $parentIds = $childIds;
        }

        return $found;
    }
}
