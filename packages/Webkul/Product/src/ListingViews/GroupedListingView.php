<?php

namespace Webkul\Product\ListingViews;

use Illuminate\Database\Query\Builder;
use Webkul\Product\Contracts\ListingView;

/**
 * One row per product: models and standalone products, without their variants.
 */
class GroupedListingView implements ListingView
{
    public const string CODE = 'top_level';

    /**
     * {@inheritdoc}
     */
    public function label(): string
    {
        return trans('product::app.listing-view.top-level');
    }

    /**
     * {@inheritdoc}
     */
    public function hint(): string
    {
        return trans('product::app.listing-view.top-level-hint');
    }

    /**
     * {@inheritdoc}
     */
    public function applyToDatabase(Builder $query, string $table): void
    {
        $query->whereNull("$table.parent_id");
    }

    /**
     * {@inheritdoc}
     */
    public function elasticSearchClause(): array
    {
        return ['bool' => ['must_not' => [['exists' => ['field' => 'parent_id']]]]];
    }
}
