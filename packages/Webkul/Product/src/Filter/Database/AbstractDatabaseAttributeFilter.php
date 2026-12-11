<?php

namespace Webkul\Product\Filter\Database;

use Illuminate\Support\Facades\DB;
use Webkul\Attribute\Contracts\Attribute;
use Webkul\Product\Filter\AbstractAttributeFilter;
use Webkul\Product\Traits\ReadsRenderedTemplateValues;

abstract class AbstractDatabaseAttributeFilter extends AbstractAttributeFilter
{
    use ReadsRenderedTemplateValues;

    const COMPARISONS = [
        'lt'  => '<',
        'lte' => '<=',
        'gt'  => '>',
        'gte' => '>=',
    ];

    private const PRODUCT_CHAIN_TABLES = ['products', 'parent_products', 'grandparent_products'];

    /**
     * A database filter always works against a database query builder; the
     * inherited guard would instead demand an ElasticSearchQuery whenever the
     * elasticsearch config flag happens to be on.
     */
    public function setQueryManager($queryBuilder): void
    {
        $this->queryBuilder = $queryBuilder;
    }

    protected function scalarValue(mixed $value): mixed
    {
        return is_array($value) ? reset($value) : $value;
    }

    protected function getScopedAttributePath($attribute, ?string $locale = null, ?string $channel = null)
    {
        return explode('.', $attribute->getScope($locale, $channel).'.'.$attribute->code);
    }

    protected function getSearchTablePath(array $options = [])
    {
        return $options['search_table_path'] ?? DB::getTablePrefix().'products.values';
    }

    /**
     * Build the SQL expression of an attribute value as the grid shows it: its rendered template value, else its own value, else its parent's, else its grandparent's.
     */
    protected function attributeValueExpression(array $attributePath, array $options = [], ?Attribute $attribute = null): string
    {
        $grammar = DB::rawQueryGrammar();

        if (isset($options['search_table_path'])) {
            return $grammar->jsonExtract($options['search_table_path'], ...$attributePath);
        }

        $this->joinProductAncestors();

        $expressions = array_map(
            fn (string $table): string => $grammar->jsonExtract(DB::getTablePrefix().$table.'.values', ...$attributePath),
            self::PRODUCT_CHAIN_TABLES,
        );

        if ($attribute?->canHoldTemplate() && $this->joinRenderedTemplateValues($this->queryBuilder, $options['channel'] ?? null, $options['locale'] ?? null)) {
            array_unshift($expressions, $this->renderedTemplateValueExpression($attributePath));
        }

        return $grammar->coalesce($expressions);
    }

    /**
     * Build the SQL expression of one key of an attribute's value object, read from the nearest product in the chain that holds the attribute, as VariantValueResolver merges it.
     */
    protected function attributeValueKeyExpression(array $attributePath, string $key, array $options = []): string
    {
        $grammar = DB::rawQueryGrammar();

        if (isset($options['search_table_path'])) {
            return $grammar->jsonExtract($options['search_table_path'], ...[...$attributePath, $key]);
        }

        $this->joinProductAncestors();

        $branches = array_map(
            fn (string $table): string => sprintf(
                'WHEN %s IS NOT NULL THEN %s',
                $grammar->jsonExtract(DB::getTablePrefix().$table.'.values', ...$attributePath),
                $grammar->jsonExtract(DB::getTablePrefix().$table.'.values', ...[...$attributePath, $key]),
            ),
            self::PRODUCT_CHAIN_TABLES,
        );

        return 'CASE '.implode(' ', $branches).' END';
    }

    /**
     * Join the parent and grandparent products once, so a variant can be matched by the values it inherits.
     */
    protected function joinProductAncestors(): void
    {
        $this->joinProductAs('parent_products', 'products.parent_id');
        $this->joinProductAs('grandparent_products', 'parent_products.parent_id');
    }

    private function joinProductAs(string $alias, string $childColumn): void
    {
        $isJoined = collect($this->queryBuilder->joins ?? [])->contains(
            fn (object $join): bool => is_string($join->table) && str_ends_with($join->table, ' as '.$alias),
        );

        if (! $isJoined) {
            $this->queryBuilder->leftJoin('products as '.$alias, $childColumn, '=', $alias.'.id');
        }
    }
}
