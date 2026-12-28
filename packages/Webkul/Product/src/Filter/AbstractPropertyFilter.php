<?php

namespace Webkul\Product\Filter;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Webkul\ElasticSearch\Contracts\PropertyFilter as PropertyFilterContract;
use Webkul\Product\Enums\ProductType;

abstract class AbstractPropertyFilter extends AbstractFilter implements PropertyFilterContract
{
    /** @var array */
    protected $supportedProperties = [];

    /**
     * {@inheritdoc}
     */
    public function supportsProperty($property)
    {
        return in_array($property, $this->supportedProperties);
    }

    /**
     * Filter values arrive as a list even for single-value operators.
     */
    protected function scalarValue(mixed $value): mixed
    {
        return is_array($value) ? reset($value) : $value;
    }

    /**
     * Retrieves the search table path based on the provided options.
     */
    protected function getSearchTablePath(array $options = [])
    {
        return $options['search_table_path'] ?? 'products';
    }

    /**
     * Retrieves the IDs of parent products associated with the given SKUs.
     */
    protected function getParentIdsBySkus(array $skus, array $options = [])
    {
        $table = $this->getSearchTablePath($options);

        return $this->parentQuery($skus, $table)->pluck('id')->all();
    }

    /**
     * Select direct parents and, for individual listings, their variant groups.
     */
    protected function parentQuery(array $skus, string $table, bool $includeSubModels = false): Builder
    {
        $parents = DB::table($table)->select('id')->whereIn('sku', $skus)->whereIn('type', ProductType::VARIANT_PARENT_VALUES);

        if (! $includeSubModels) {
            return $parents;
        }

        $groups = DB::table($table)->select('id')->where('type', ProductType::VariantGroup->value)->whereIn('parent_id', clone $parents);

        return $parents->unionAll($groups);
    }

    /**
     * {@inheritdoc}
     */
    public function getProperties()
    {
        return $this->supportedProperties;
    }
}
