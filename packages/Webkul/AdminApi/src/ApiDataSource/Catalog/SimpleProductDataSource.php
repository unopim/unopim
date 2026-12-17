<?php

namespace Webkul\AdminApi\ApiDataSource\Catalog;

use Webkul\Product\Database\Eloquent\Builder;
use Webkul\Product\Enums\ProductType;

class SimpleProductDataSource extends ProductDataSource
{
    /**
     * Prepares the query builder for API requests.
     *
     * @return Builder The query builder for the product repository.
     */
    public function prepareApiQueryBuilder()
    {
        [$queryBuilder] = $this->productRepository->queryBuilderFromDatabase([]);

        $this->addFilter('name', ['='], type: 'string');
        $this->addFilter('sku', [
            '=',
            'IN',
            'NOT IN',
        ]);
        $this->addFilter('parent', ['=']);
        $this->addFilter('status', ['=']);
        $this->addFilter('categories', [
            'IN',
            'NOT IN',
        ]);
        $this->addFilter('family', [
            'IN',
            'NOT IN',
        ]);
        $this->registerDateFilters();

        return $queryBuilder;
    }

    /**
     * Sets default filters for the product query builder.
     *
     * This function adds a filter to the query builder to only retrieve simple products.
     *
     * @param  Builder  $queryBuilder  The query builder for the product repository.
     * @return void
     */
    public function setDefaultFilters($queryBuilder)
    {
        $queryBuilder->where('products.type', ProductType::Simple->value);

        $this->queryBuilder = $queryBuilder;
    }
}
