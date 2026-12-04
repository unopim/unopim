<?php

namespace Webkul\Product\Repositories;

use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Core\Eloquent\Repository;
use Webkul\Product\Contracts\Product;
use Webkul\Product\Contracts\VariantStructurePlanner as VariantStructurePlannerContract;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Services\VariantStructurePlanner;
use Webkul\Product\Type\AbstractType;

class ProductRepository extends Repository
{
    /**
     * Completeness score at which a variant counts as complete.
     */
    public const int COMPLETE_SCORE = 100;

    /**
     * Create a new repository instance.
     */
    public function __construct(
        protected AttributeRepository $attributeRepository,
        Container $container
    ) {
        parent::__construct($container);
    }

    /**
     * Specify model class name.
     */
    public function model(): string
    {
        return Product::class;
    }

    /**
     * Create product.
     *
     * @return Product
     */
    public function create(array $data)
    {
        $typeInstance = resolve(config('product_types.'.$data['type'].'.class'));

        return $typeInstance->create($data);
    }

    /**
     * Update product.
     *
     * @param  int  $id
     * @param  string  $attribute
     * @return Product
     */
    public function update(array $data, $id, $attribute = 'id')
    {
        $product = $this->findOrFail($id);

        $product = $product->getTypeInstance()->update($data, $id, $attribute);

        $product->refresh();

        if (isset($data['channels'])) {
            $product['channels'] = $data['channels'];
        }

        return $product;
    }

    /**
     * Update product with values key without processing further values
     */
    public function updateWithValues(array $data, int|string $id): Product
    {
        $product = $this->findOrFail($id);

        $product = $product->getTypeInstance()->updateWithValues($data, $id);

        $product->refresh();

        return $product;
    }

    /**
     * Updates the status of product.
     */
    public function updateStatus(bool $status, int $id): Product
    {
        $product = $this->findOrFail($id);

        $product->wasDirtyOnUpdate = ((bool) $product->status) !== $status;

        $product->status = (int) $status;

        if ($product->wasDirtyOnUpdate) {
            $product->save();
        }

        return $product;
    }

    /**
     * Delete the given products as one unit, so a failure part way leaves every product in place.
     *
     * One transaction also means one durable commit for the chunk instead of several per product.
     * The after events wait for that commit, so their listeners never queue work against rows that may roll back.
     *
     * @param  array<int>  $productIds
     */
    public function massDelete(array $productIds): void
    {
        Event::defer(fn () => DB::transaction(function () use ($productIds): void {
            foreach ($productIds as $productId) {
                $product = $this->find($productId);

                if (! isset($product)) {
                    continue;
                }

                Event::dispatch('catalog.product.delete.before', $productId);

                $this->delete($productId);

                Event::dispatch('catalog.product.delete.after', $productId);
            }
        }), ['catalog.product.delete.after']);
    }

    /**
     * Update the status of the given products as one unit, so a failure part way leaves every status unchanged.
     *
     * One transaction also means one durable commit for the chunk instead of several per product.
     * The after events wait for that commit, so their listeners never queue work against rows that may roll back.
     *
     * @param  array<int>  $productIds
     */
    public function massUpdateStatus(array $productIds, bool $status): void
    {
        Event::defer(fn () => DB::transaction(function () use ($productIds, $status): void {
            foreach ($productIds as $productId) {
                Event::dispatch('catalog.product.update.before', $productId);

                $product = $this->updateStatus($status, $productId);

                Event::dispatch('catalog.product.update.after', $product);
            }
        }), ['catalog.product.update.after']);
    }

    /**
     * Copy product.
     *
     * @param  int  $id
     * @return Product
     */
    public function copy($id)
    {
        $product = $this->with([
            'attribute_family',
        ])->findOrFail($id);

        if ($product->parent_id) {
            throw new \Exception(trans('product::app.datagrid.variant-already-exist-message'));
        }

        return DB::transaction(fn () => $product->getTypeInstance()->copy());
    }

    /**
     * Checks variant configurable attributes uniqueness according to configurable product
     *
     * Each key of `$configAttributes` is concatenated into a `values->common->…` JSON
     * path, and the Postgres grammar wraps a path segment without escaping it, so a key
     * is rejected here unless it has the plain `^\w+$` attribute-code shape the core Code
     * rule enforces — before the query is built, so a hostile key never reaches the grammar.
     *
     * @throws \InvalidArgumentException
     */
    public function isUniqueVariantForProduct(string|int $productId, array $configAttributes, ?string $sku = null, string|int|null $variantId = '', ?string $type = null): bool
    {
        foreach (array_keys($configAttributes) as $variantAttribute) {
            if (! preg_match('/^[A-Za-z0-9_]+$/', (string) $variantAttribute)) {
                throw new \InvalidArgumentException('Malformed variant attribute code supplied to the variant uniqueness check.');
            }
        }

        $query = $this->where('parent_id', $productId);

        if ($type !== null) {
            $query = $query->where('type', $type);
        }

        $query = $query->where(function ($subQuery) use ($configAttributes, $sku) {
            $subQuery->where(function ($attrQuery) use ($configAttributes) {
                foreach ($configAttributes as $variantAttribute => $value) {
                    $attrQuery->where('values->common->'.$variantAttribute, $value);
                }
            });

            if ($sku) {
                $subQuery->orWhere('sku', $sku);
            }
        });

        if (! in_array($variantId, ['', '0', 0], true)) {
            $query = $query->where('id', '<>', $variantId);
        }

        try {
            return $query->count() < 1;
        } catch (\Exception $e) {
            report($e);

            return false;
        }
    }

    /**
     * Guard a variant-level write: reject a change to an ancestor-owned attribute,
     * allow an own-level one. An own-axis rename runs the duplicate check and the
     * persist closure in one locked transaction, so a concurrent rename cannot slip
     * between check and write. {@see AbstractType::update()} skips a root configurable.
     *
     * @return array<string, mixed>
     */
    public function guardVariantLevelWrite(Product $product, array $submittedCommon, ?\Closure $onGuarded = null, ?VariantStructurePlannerContract $planner = null): array
    {
        $planner ??= resolve(VariantStructurePlanner::class);

        $structure = $planner->structureFor($product);

        if (! $structure) {
            if ($onGuarded) {
                $onGuarded();
            }

            return $submittedCommon;
        }

        $resolved = $product->resolvedValues()['common'] ?? [];

        $ownAxisCodes = array_values(array_filter(
            $planner->allAxisCodes($structure),
            fn (string $code): bool => $planner->ownsAtOwnLevel($product, $code)
        ));

        $violations = [];
        $renamed = [];

        foreach ($submittedCommon as $code => $newValue) {
            if ($code === 'sku') {
                continue;
            }

            if (! $planner->ownsAtOwnLevel($product, $code)) {
                $currentValue = $resolved[$code] ?? null;

                if (! $this->variantValueEquals($newValue, $currentValue)) {
                    $violations[] = $code;
                }

                continue;
            }

            if (in_array($code, $ownAxisCodes, true)) {
                $currentOwnValue = $product->values['common'][$code] ?? null;

                if (! $this->variantValueEquals($newValue, $currentOwnValue)) {
                    $renamed[$code] = $newValue;
                }
            }
        }

        if ($violations !== []) {
            throw ValidationException::withMessages([
                'immutable' => [trans('admin::app.catalog.products.immutable-fields', ['fields' => implode(', ', $violations)])],
            ]);
        }

        if ($renamed === [] || ! $product->parent_id) {
            if ($onGuarded) {
                $onGuarded();
            }

            return $submittedCommon;
        }

        $newTuple = array_merge(
            array_intersect_key($product->values['common'] ?? [], array_flip($ownAxisCodes)),
            $renamed
        );

        DB::transaction(function () use ($product, $newTuple, $onGuarded): void {
            $this->getModel()::query()->whereKey($product->parent_id)->lockForUpdate()->exists();

            if (! $this->isUniqueVariantForProduct($product->parent_id, $newTuple, null, $product->id, $product->type)) {
                throw ValidationException::withMessages([
                    'axis' => [trans('admin::app.catalog.products.edit.types.configurable.variant-given-exists', ['variants' => json_encode($newTuple)])],
                ]);
            }

            if ($onGuarded) {
                $onGuarded();
            }
        });

        return $submittedCommon;
    }

    /**
     * Compares two variant attribute values for equality, normalizing array values
     * (e.g. multiselect) via JSON encoding instead of a naive string cast, which
     * would otherwise collapse any two arrays to the literal string "Array".
     */
    private function variantValueEquals(mixed $a, mixed $b): bool
    {
        if (is_array($a) || is_array($b)) {
            return json_encode($a) === json_encode($b);
        }

        return (string) $a === (string) $b;
    }

    /**
     * Retrieve product from slug without throwing an exception.
     *
     * @param  string  $slug
     * @return Product
     */
    public function findBySlug($slug)
    {
        return $this->findByAttributeCode('url_key', $slug);
    }

    /**
     * Retrieve product from slug.
     *
     * @param  string  $slug
     * @return Product
     */
    public function findBySlugOrFail($slug)
    {
        $product = $this->findBySlug($slug);

        if (! $product) {
            throw (new ModelNotFoundException)->setModel(
                $this->model::class, $slug
            );
        }

        return $product;
    }

    /**
     * SKUs starting with the prefix, case-insensitively, in id order.
     *
     * @return Collection<int, string>
     */
    public function skusStartingWith(string $prefix, int $limit): Collection
    {
        return $this->getModel()->newQuery()
            ->whereLike('sku', addcslashes($prefix, '%_\\').'%')
            ->orderBy('id')
            ->limit($limit)
            ->pluck('sku');
    }

    /**
     * Count each parent's sellable variants and how many of them are fully complete.
     *
     * Two grouped queries cover a whole page: variants directly under a parent, and
     * variants under its sub-models. `complete` counts the variants scoring at least
     * `$completeFrom`; `scored` counts the variants that have a score.
     *
     * @param  array<int, int>  $parentIds
     * @return array<int, array{total: int, complete: int, scored: int}>
     */
    public function getVariantSummaries(array $parentIds, float $completeFrom = self::COMPLETE_SCORE): array
    {
        $parentIds = array_values(array_unique(array_map(intval(...), $parentIds)));

        if ($parentIds === []) {
            return [];
        }

        $table = $this->getModel()->getTable();

        $direct = $this->variantSummaryQuery($table, $table, $completeFrom)
            ->addSelect("$table.parent_id as owner_id")
            ->whereIn("$table.parent_id", $parentIds)
            ->groupBy("$table.parent_id")
            ->get();

        $nested = $this->variantSummaryQuery("$table as variants", 'variants', $completeFrom)
            ->join("$table as sub_models", 'variants.parent_id', '=', 'sub_models.id')
            ->addSelect('sub_models.parent_id as owner_id')
            ->whereIn('sub_models.parent_id', $parentIds)
            ->groupBy('sub_models.parent_id')
            ->get();

        $summaries = [];

        foreach ($direct->concat($nested) as $row) {
            $ownerId = (int) $row->owner_id;

            $summaries[$ownerId] ??= ['total' => 0, 'complete' => 0, 'scored' => 0];

            $summaries[$ownerId]['total'] += (int) $row->total;
            $summaries[$ownerId]['complete'] += (int) $row->complete;
            $summaries[$ownerId]['scored'] += (int) $row->scored;
        }

        return $summaries;
    }

    /**
     * Get the SKUs of the sub-models (variant groups) under each of the given parents.
     *
     * @param  array<int, int>  $parentIds
     * @return array<int, array<int, string>>
     */
    public function getSubModelSkus(array $parentIds): array
    {
        $parentIds = array_values(array_unique(array_map(intval(...), $parentIds)));

        if ($parentIds === []) {
            return [];
        }

        $table = $this->getModel()->getTable();

        return DB::table($table)
            ->select('parent_id', 'sku')
            ->whereIn('parent_id', $parentIds)
            ->where('type', ProductType::VariantGroup->value)
            ->orderBy('sku')
            ->get()
            ->groupBy('parent_id')
            ->map(fn (Collection $rows): array => $rows->pluck('sku')->map(strval(...))->all())
            ->mapWithKeys(fn (array $skus, int|string $parentId): array => [(int) $parentId => $skus])
            ->all();
    }

    /**
     * Aggregate the simple products of the given table alias by completeness.
     */
    protected function variantSummaryQuery(string $from, string $alias, float $completeFrom): QueryBuilder
    {
        $score = DB::getQueryGrammar()->wrap("$alias.avg_completeness_score");

        return DB::table($from)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN $score >= ? THEN 1 ELSE 0 END) as complete", [$completeFrom])
            ->selectRaw("COUNT($score) as scored")
            ->where("$alias.type", ProductType::Simple->value);
    }

    /**
     * Get all products.
     *
     * To Do (@devansh-webkul): Need to reduce all the request query from this repo and provide
     * good request parameter with an array type as an argument. Make a clean pull request for
     * this to have track record.
     *
     * @return Collection
     */
    public function getAll()
    {
        return $this->searchFromDatabase();
    }

    /**
     * Search product from database.
     *
     * @return Collection
     */
    public function searchFromDatabase()
    {
        $params = array_merge([
            'status'               => 1,
            'visible_individually' => 1,
            'url_key'              => null,
        ], request()->input());

        if (! empty($params['query'])) {
            $params['sku'] = $params['query'];
        }

        [$query] = $this->queryBuilderFromDatabase($params);

        $limit = $this->getPerPageLimit($params);

        return $query->paginate($limit);
    }

    public function queryBuilderFromDatabase($params): array
    {
        $query = $this->with([
            'attribute_family',
            'parent',
            'super_attributes',
            'variants',
        ])->scopeQuery(function ($query) use ($params) {
            $qb = $query->select('products.*');

            if (! empty($params['type'])) {
                $qb->where('products.type', $params['type']);
            }

            if (! empty($params['sku'])) {
                $qb->where('products.sku', 'like', '%'.addcslashes($params['sku'], '\\%_').'%');
            }

            if (! empty($params['ids'])) {
                $qb->whereIn('products.id', array_filter((array) $params['ids'], 'is_numeric'));
            }

            if (! empty($params['skipSku'])) {
                $qb->whereNotIn('products.sku', is_string($params['skipSku']) ? [$params['skipSku']] : $params['skipSku']);
            }

            return $qb;
        });

        return [$query];
    }

    /**
     * Fetch per page limit from toolbar helper. Adapter for this repository.
     */
    public function getPerPageLimit(array $params): int
    {
        return product_toolbar()->getLimit($params);
    }

    /**
     * Fetch sort option from toolbar helper. Adapter for this repository.
     */
    public function getSortOptions(array $params): array
    {
        return product_toolbar()->getOrder($params);
    }

    /**
     * Returns product's super attribute with options.
     *
     * @param  Product  $product
     */
    public function getSuperAttributes($product): array
    {
        $superAttributes = [];

        foreach ($product->super_attributes as $key => $attribute) {
            $superAttributes[$key] = $attribute->toArray();

            foreach ($attribute->options as $option) {
                $superAttributes[$key]['options'][] = [
                    'id'           => $option->id,
                    'admin_name'   => $option->admin_name,
                    'sort_order'   => $option->sort_order,
                    'swatch_value' => $option->swatch_value,
                ];
            }
        }

        return $superAttributes;
    }
}
