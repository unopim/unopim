<?php

namespace Webkul\Product\Filter\ElasticSearch\Property;

use Webkul\ElasticSearch\Enums\FilterOperators;
use Webkul\Product\Filter\AbstractPropertyFilter;

/**
 * Parent filter for an Elasticsearch query
 */
class ParentFilter extends AbstractPropertyFilter
{
    const PROPERTY = 'parent';

    public function __construct(
        array $supportedProperties = [self::PROPERTY],
        array $allowedOperators = [FilterOperators::IN, FilterOperators::CONTAINS]
    ) {
        $this->allowedOperators = $allowedOperators;
        $this->supportedProperties = $supportedProperties;
    }

    /**
     * {@inheritdoc}
     */
    public function applyPropertyFilter($property, $operator, $value, $locale = null, $channel = null, $options = []): static
    {
        if (is_array($locale) && ! empty($locale['include_sub_models'])) {
            $options['include_sub_models'] = true;
        }

        throw_if($this->queryBuilder === null, \LogicException::class, 'The search query builder is not initialized in the filter.');

        if (! in_array($property, $this->supportedProperties)) {
            throw new \InvalidArgumentException(
                sprintf(
                    'Unsupported property name for parent filter, only "%s" are supported, "%s" given',
                    implode(',', $this->supportedProperties),
                    $property
                )
            );
        }

        switch ($operator) {
            case FilterOperators::IN:
            case FilterOperators::CONTAINS:

                $clause = [
                    'terms' => [
                        'parent_id' => $this->getParentIdsBySkus($value, $options),
                    ],
                ];

                $this->queryBuilder->where($clause);
                break;
        }

        return $this;
    }
}
