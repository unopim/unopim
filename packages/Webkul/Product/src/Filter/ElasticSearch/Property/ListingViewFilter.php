<?php

namespace Webkul\Product\Filter\ElasticSearch\Property;

use Webkul\ElasticSearch\Enums\FilterOperators;
use Webkul\Product\Enums\ProductListingView;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Filter\AbstractPropertyFilter;

/**
 * Narrows the product listing to one level of the variant tree for an Elasticsearch query.
 */
class ListingViewFilter extends AbstractPropertyFilter
{
    const PROPERTY = 'listing_view';

    public function __construct(
        array $supportedProperties = [self::PROPERTY],
        array $allowedOperators = [FilterOperators::IN]
    ) {
        $this->allowedOperators = $allowedOperators;
        $this->supportedProperties = $supportedProperties;
    }

    /**
     * {@inheritdoc}
     */
    public function applyPropertyFilter($property, $operator, $value, $locale = null, $channel = null, $options = []): static
    {
        throw_if($this->queryBuilder === null, \LogicException::class, 'The search query builder is not initialized in the filter.');

        if (! in_array($property, $this->supportedProperties)) {
            throw new \InvalidArgumentException(
                sprintf(
                    'Unsupported property name for listing view filter, only "%s" are supported, "%s" given',
                    implode(',', $this->supportedProperties),
                    $property
                )
            );
        }

        $views = ProductListingView::fromValues($value);

        if ($operator !== FilterOperators::IN || $views === []) {
            return $this;
        }

        $this->queryBuilder->where([
            'bool' => [
                'should' => array_map(fn (ProductListingView $view): array => match ($view) {
                    ProductListingView::TopLevel => ['bool' => ['must_not' => [['exists' => ['field' => 'parent_id']]]]],
                    ProductListingView::Sellable => ['terms' => ['type' => [ProductType::Simple->value]]],
                }, $views),
                'minimum_should_match' => 1,
            ],
        ]);

        return $this;
    }
}
