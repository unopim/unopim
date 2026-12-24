<?php

namespace Webkul\Product\Contracts;

/**
 * Manager filters useable on product query builder
 */
interface FilterManager
{
    public function getPropertyFilter($property, $operator);

    public function getAttributeFilter($attribute, $operator);

    /**
     * Returns all property filters
     */
    public function getPropertyFilters();

    /**
     * Returns all attribute filters
     */
    public function getAttributeFilters();
}
