<?php

namespace Webkul\Webhook\Services;

use Generator;
use Illuminate\Database\Eloquent\Collection;
use Webkul\Product\Contracts\VariantStructurePlanner;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Models\Product;
use Webkul\Product\Models\ProductProxy;

class ProductVariantStructureResolver
{
    public function __construct(protected VariantStructurePlanner $planner) {}

    /**
     * Resolve variant fields for one delivery, keyed by product ID.
     */
    public function resolve(iterable $products): array
    {
        $nodes = Collection::make($products)
            ->filter(fn (Product $product): bool => $product->type === ProductType::Configurable->value || $product->parent_id !== null)
            ->map(fn (Product $product): Product => clone $product);

        $nodes->whereNotNull('parent_id')->load([
            'parent:id,parent_id,sku,type,variant_structure_id,attribute_family_id,values',
            'parent.parent:id,sku,type,variant_structure_id,attribute_family_id',
        ]);

        $roots = new Collection;
        $children = [];
        $fields = [];
        $parents = [];

        foreach ($nodes as $node) {
            if ($node->type === ProductType::Configurable->value) {
                $fields[$node->id] = ['variants' => []];
                $parents[$node->id] = $node->id;
                $roots->put($node->id, $node);

                continue;
            }

            $fields[$node->id]['parent'] = $node->parent?->sku;
            $root = $node->parent?->type === ProductType::VariantGroup->value ? $node->parent->parent : $node->parent;

            if ($root?->type === ProductType::Configurable->value && $node->attribute_family_id === $root->attribute_family_id) {
                $roots->put($root->id, $root);
                $fields[$node->id]['root_parent'] = $root->sku;
                $children[$root->id][] = $node;
            }
        }

        $roots->load('variantStructure.axes.attribute:id,code');
        $roots->whereNull('variant_structure_id')->load('super_attributes:id,code');

        foreach ($roots as $id => $root) {
            $definition = $this->definition($root);

            if (! $definition) {
                continue;
            }

            $axes = array_map(array_keys(...), $definition['axes']);

            if (isset($parents[$id])) {
                $fields[$id]['variant_axes'] = $axes;
                $fields[$id]['variant_structure'] = $definition;
            }

            foreach ($children[$id] ?? [] as $child) {
                $data = $this->childStructure($child, $root, $definition);

                if ($data) {
                    $fields[$child->id]['variant_axes'] = $axes;
                    $fields[$child->id]['variant_structure'] = $data;
                }
            }
        }

        $this->collectVariants($parents, $roots, $fields);

        return $fields;
    }

    /**
     * Resolve only the assignments on this child's path to its configurable product.
     */
    protected function childStructure(Product $child, Product $root, array $data): ?array
    {
        $first = $child->parent_id === $root->id ? $child : $child->parent;

        if (! $this->matchesLevel($first, $data['levels']) || $first->attribute_family_id !== $root->attribute_family_id) {
            return null;
        }

        $data['parent_sku'] = $root->sku;
        $this->addValues($data, 'level_1', $first);

        if ($first !== $child) {
            if ($child->type !== ProductType::Simple->value) {
                return null;
            }

            $this->addValues($data, 'level_2', $child);
        }

        return $data;
    }

    /**
     * Initialize ordered axes with no assigned options.
     */
    protected function definition(Product $root): ?array
    {
        $structure = $root->variantStructure;
        if ($structure && $structure->attribute_family_id !== $root->attribute_family_id) {
            return null;
        }

        $codes = $structure
            ? $this->planner->axisCodesByLevel($structure)
            : ['level_1' => $root->super_attributes->pluck('code')->all()];

        if (empty($codes['level_1']) || ($structure?->levels === 2 && empty($codes['level_2']))) {
            return null;
        }

        ksort($codes, SORT_NATURAL);

        return [
            'code'   => $structure?->code,
            'levels' => $structure?->levels ?? 1,
            'axes'   => array_map(fn (array $level): array => array_fill_keys($level, []), $codes),
        ];
    }

    /**
     * Stream descendants by level while preserving the existing direct variant list.
     */
    protected function collectVariants(array $parents, Collection $roots, array &$fields): void
    {
        foreach (['level_1', 'level_2'] as $level) {
            $groups = [];

            foreach ($this->descendants(array_keys($parents)) as $child) {
                $id = $parents[$child->parent_id];

                if ($level === 'level_1') {
                    $fields[$id]['variants'][] = ['sku' => $child->sku, 'status' => (bool) $child->status];
                }

                $levels = $fields[$id]['variant_structure']['levels'] ?? null;
                if (! $levels || $child->attribute_family_id !== $roots[$id]->attribute_family_id
                    || ! $this->matchesLevel($child, $level === 'level_1' ? $levels : 1)) {
                    continue;
                }

                $this->addValues($fields[$id]['variant_structure'], $level, $child);

                if ($child->type === ProductType::VariantGroup->value) {
                    $groups[$child->id] = $id;
                }
            }

            $parents = $groups;
        }

        foreach ($fields as $id => $entry) {
            foreach ($entry['variant_structure']['axes'] ?? [] as $level => $axes) {
                $fields[$id]['variant_structure']['axes'][$level] = array_map(array_values(...), $axes);
            }
        }
    }

    /**
     * Read only the columns needed to build a batch of variant summaries.
     */
    protected function descendants(array $parentIds): Generator
    {
        foreach (array_chunk($parentIds, 1000) as $ids) {
            yield from ProductProxy::modelClass()::query()
                ->select(['id', 'parent_id', 'sku', 'status', 'type', 'attribute_family_id', 'values'])
                ->whereIn('parent_id', $ids)
                ->lazyById(100);
        }
    }

    /**
     * Check the expected child type for the remaining depth.
     */
    protected function matchesLevel(Product $child, int $levels): bool
    {
        return $child->type === ($levels === 2 ? ProductType::VariantGroup : ProductType::Simple)->value;
    }

    /**
     * Include only option codes owned by this level.
     */
    protected function addValues(array &$data, string $level, Product $node): void
    {
        $values = $node->values['common'] ?? [];

        foreach (array_keys($data['axes'][$level] ?? []) as $code) {
            $value = $values[$code] ?? null;

            if (is_string($value) && $value !== '') {
                $data['axes'][$level][$code][$value] = $value;
            }
        }
    }
}
