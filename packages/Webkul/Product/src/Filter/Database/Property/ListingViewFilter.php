<?php

namespace Webkul\Product\Filter\Database\Property;

use Illuminate\Database\Query\Builder;
use Webkul\Product\Filter\AbstractListingViewFilter;

/**
 * Applies the selected Display views to a database product query.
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
                $query->orWhere(function (Builder $clause) use ($view, $table): void {
                    $view->applyToDatabase($clause, $table);
                });
            }
        });
    }
}
