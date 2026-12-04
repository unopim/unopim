<?php

namespace Webkul\Product\Filter\ElasticSearch\Property;

use Webkul\Product\Enums\ProductListingView;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Filter\AbstractListingViewFilter;

/**
 * Narrows the product listing to one level of the variant tree for an Elasticsearch query.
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
                'should' => array_map(fn (ProductListingView $view): array => match ($view) {
                    ProductListingView::TopLevel => ['bool' => ['must_not' => [['exists' => ['field' => 'parent_id']]]]],
                    ProductListingView::Sellable => ['terms' => ['type' => [ProductType::Simple->value]]],
                }, $views),
                'minimum_should_match' => 1,
            ],
        ]);
    }
}
