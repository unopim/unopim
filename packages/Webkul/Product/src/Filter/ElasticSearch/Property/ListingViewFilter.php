<?php

namespace Webkul\Product\Filter\ElasticSearch\Property;

use Webkul\Product\Contracts\ListingView;
use Webkul\Product\Filter\AbstractListingViewFilter;

/**
 * Applies the selected Display views to an Elasticsearch product query.
 */
class ListingViewFilter extends AbstractListingViewFilter
{
    /**
     * {@inheritdoc}
     */
    protected function applyViews(array $views, array $options): void
    {
        $this->queryBuilder->where([
            'bool' => [
                'should'               => array_map(fn (ListingView $view): array => $view->elasticSearchClause(), $views),
                'minimum_should_match' => 1,
            ],
        ]);
    }
}
