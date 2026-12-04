<?php

namespace Webkul\Product\Filter\Database\Property;

use Illuminate\Database\Query\Builder;
use Webkul\Product\Enums\ProductListingView;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Filter\AbstractListingViewFilter;

/**
 * Narrows the product listing to one level of the variant tree for a database query.
 */
class ListingViewFilter extends AbstractListingViewFilter
{
    /**
     * {@inheritdoc}
     */
    protected function applyViews(array $views, array $options): void
    {
        $table = $this->getSearchTablePath($options);

        $this->queryBuilder->where(function (Builder $query) use ($views, $table): void {
            foreach ($views as $view) {
                match ($view) {
                    ProductListingView::TopLevel => $query->orWhereNull("$table.parent_id"),
                    ProductListingView::Sellable => $query->orWhere("$table.type", ProductType::Simple->value),
                };
            }
        });
    }
}
