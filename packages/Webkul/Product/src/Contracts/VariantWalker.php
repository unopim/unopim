<?php

namespace Webkul\Product\Contracts;

use Illuminate\Support\Collection;
use Webkul\Product\Models\Product;

interface VariantWalker
{
    /**
     * Return the first non-null result of $find over the product's variants, nearest level first.
     *
     * $beforeChunk receives each chunk of variants before $find does, so callers can load what
     * they need for the whole chunk in one query.
     *
     * @template TResult
     *
     * @param  callable(Product): (TResult|null)  $find
     * @param  (callable(Collection<int, Product>): void)|null  $beforeChunk
     * @return TResult|null
     */
    public function first(Product $product, callable $find, ?callable $beforeChunk = null): mixed;
}
