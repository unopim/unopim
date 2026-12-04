<?php

namespace Webkul\Product\Filter\Database\Property;

use Illuminate\Database\Query\Builder;
use Webkul\ElasticSearch\Enums\FilterOperators;
use Webkul\Product\Enums\ProductListingView;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Filter\AbstractPropertyFilter;

/**
 * Narrows the product listing to one level of the variant tree for a database query.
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

        $table = $this->getSearchTablePath($options);

        $this->queryBuilder->where(function (Builder $query) use ($views, $table): void {
            foreach ($views as $view) {
                match ($view) {
                    ProductListingView::TopLevel => $query->orWhereNull("$table.parent_id"),
                    ProductListingView::Sellable => $query->orWhere("$table.type", ProductType::Simple->value),
                };
            }
        });

        return $this;
    }
}
