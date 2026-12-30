<?php

namespace Webkul\Product\ListingViews;

use Illuminate\Database\Query\Builder;
use Webkul\Product\Contracts\ListingView;
use Webkul\Product\Enums\ProductType;

/**
 * One row per sellable SKU: variants and standalone simple products.
 */
class IndividualListingView implements ListingView
{
    public const string CODE = 'sellable';

    /**
     * {@inheritdoc}
     */
    public function label(): string
    {
        return trans('product::app.listing-view.sellable');
    }

    /**
     * {@inheritdoc}
     */
    public function hint(): string
    {
        return trans('product::app.listing-view.sellable-hint');
    }

    /**
     * {@inheritdoc}
     */
    public function applyToDatabase(Builder $query, string $table): void
    {
        $query->where("$table.type", ProductType::Simple->value);
    }

    /**
     * {@inheritdoc}
     */
    public function elasticSearchClause(): array
    {
        return ['terms' => ['type' => [ProductType::Simple->value]]];
    }
}
