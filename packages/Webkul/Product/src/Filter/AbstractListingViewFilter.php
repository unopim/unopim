<?php

namespace Webkul\Product\Filter;

use Webkul\ElasticSearch\Enums\FilterOperators;
use Webkul\Product\Contracts\ListingView;
use Webkul\Product\ListingViews\ListingViewRegistry;

/**
 * Narrows the product listing to the Display views registered in the `product_listing_views` config.
 */
abstract class AbstractListingViewFilter extends AbstractPropertyFilter
{
    const PROPERTY = 'listing_view';

    /**
     * Register the supported listing properties and operators.
     */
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
    public function applyPropertyFilter(mixed $property, mixed $operator, mixed $value, mixed $locale = null, mixed $channel = null, mixed $options = []): static
    {
        throw_if($this->queryBuilder === null, \LogicException::class, 'The search query builder is not initialized in the filter.');

        throw_unless(
            $this->supportsProperty($property),
            \InvalidArgumentException::class,
            sprintf('Unsupported property name for listing view filter, only "%s" are supported, "%s" given', implode(',', $this->supportedProperties), $property)
        );

        $views = resolve(ListingViewRegistry::class)->resolve($value);

        if ($operator === FilterOperators::IN && $views !== []) {
            $this->applyViews(array_values($views), $options);
        }

        return $this;
    }

    /**
     * Restrict the query to products matching any of the given views.
     *
     * @param  array<int, ListingView>  $views
     */
    abstract protected function applyViews(array $views, array $options): void;
}
