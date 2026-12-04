<?php

namespace Webkul\Product\Filter;

use Webkul\ElasticSearch\Enums\FilterOperators;
use Webkul\Product\Enums\ProductListingView;

/**
 * Narrows the product listing to one or more levels of the variant tree; each engine supplies the clause.
 */
abstract class AbstractListingViewFilter extends AbstractPropertyFilter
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

        throw_unless(
            $this->supportsProperty($property),
            \InvalidArgumentException::class,
            sprintf('Unsupported property name for listing view filter, only "%s" are supported, "%s" given', implode(',', $this->supportedProperties), $property)
        );

        $views = ProductListingView::fromValues($value);

        if ($operator === FilterOperators::IN && $views !== []) {
            $this->applyViews($views, $options);
        }

        return $this;
    }

    /**
     * Restrict the query to products matching any of the given views.
     *
     * @param  array<int, ProductListingView>  $views
     */
    abstract protected function applyViews(array $views, array $options): void;
}
