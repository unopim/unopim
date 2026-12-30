<?php

namespace Webkul\Product\Filter;

use Illuminate\Database\Query\Builder;
use Webkul\ElasticSearch\Filter\AbstractFilter as BaseAbstractFilter;

abstract class AbstractFilter extends BaseAbstractFilter
{
    /**
     * {@inheritdoc}
     */
    public function setQueryManager($queryBuilder): void
    {
        if (config('elasticsearch.enabled') && ! $queryBuilder instanceof Builder) {
            parent::setQueryManager($queryBuilder);

            return;
        }

        $this->queryBuilder = $queryBuilder;
    }
}
