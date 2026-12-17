<?php

namespace Webkul\Product\Contracts;

use Illuminate\Database\Query\Builder;

/**
 * A way to narrow the product grid to part of the variant tree, offered in the grid's Display switch.
 *
 * Register an implementation under a unique code in the `product_listing_views` config.
 */
interface ListingView
{
    /**
     * Name shown in the Display switch.
     */
    public function label(): string;

    /**
     * One-line explanation shown when hovering the option.
     */
    public function hint(): string;

    /**
     * Constrain a database query on the given products table alias.
     */
    public function applyToDatabase(Builder $query, string $table): void;

    /**
     * Build the Elasticsearch clause that matches the same products.
     *
     * @return array<string, mixed>
     */
    public function elasticSearchClause(): array;
}
