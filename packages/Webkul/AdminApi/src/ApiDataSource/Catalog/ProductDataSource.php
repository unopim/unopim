<?php

namespace Webkul\AdminApi\ApiDataSource\Catalog;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Webkul\AdminApi\ApiDataSource;
use Webkul\Attribute\Contracts\DerivedValueResolver;
use Webkul\Attribute\Repositories\AttributeFamilyRepository;
use Webkul\Attribute\Support\ProductContext;
use Webkul\Completeness\Repositories\ProductCompletenessScoreRepository;
use Webkul\Core\Repositories\ChannelRepository;
use Webkul\Product\Contracts\ProductValuesRenderer;
use Webkul\Product\Contracts\VariantValueResolver;
use Webkul\Product\Database\Eloquent\Builder;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Repositories\ProductAssociationRepository;
use Webkul\Product\Repositories\ProductRepository;

class ProductDataSource extends ApiDataSource
{
    /**
     * Default sort column of datagrid.
     *
     * @var ?string
     */
    protected $sortColumn = 'products.id';

    protected ?VariantValueResolver $variantValueResolver = null;

    protected ?ProductValuesRenderer $productValuesRenderer = null;

    protected int $remainingRenderedBytes = ProductValuesRenderer::MAX_READ_RENDERED_BYTES;

    /**
     * @var array{render: bool, channel: ?string, locale: ?string}|null
     */
    protected ?array $templateRenderScope = null;

    protected ?DerivedValueResolver $derivedValueResolver = null;

    /**
     * @var array<string, array<int, string>>|null
     */
    protected ?array $channelsAndLocales = null;

    /**
     * Create a new DataSource instance.
     *
     * @return void
     */
    public function __construct(
        protected ProductRepository $productRepository,
        protected AttributeFamilyRepository $attributeFamilyRepository,
        protected ProductCompletenessScoreRepository $productCompletenessScoreRepository,
        protected ProductAssociationRepository $productAssociationRepository
    ) {}

    protected function variantValueResolver(): VariantValueResolver
    {
        return $this->variantValueResolver ??= app(VariantValueResolver::class);
    }

    /**
     * Get the product values renderer instance.
     */
    protected function productValuesRenderer(): ProductValuesRenderer
    {
        return $this->productValuesRenderer ??= app(ProductValuesRenderer::class);
    }

    /**
     * Resolve the requested template rendering, rejecting an unknown channel, an inactive locale, a locale the channel does not have or a render flag other than 0, 1, true or false.
     *
     * @return array{render: bool, channel: ?string, locale: ?string}
     */
    protected function templateRenderScope(): array
    {
        if ($this->templateRenderScope !== null) {
            return $this->templateRenderScope;
        }

        $channelLocales = $this->channelLocaleCodes(request()->input('channel'));

        $scope = Validator::make(request()->only(['channel', 'locale', 'render_templates']), [
            'channel' => ['nullable', 'string', Rule::exists('channels', 'code')],
            'locale'  => [
                'nullable',
                'string',
                Rule::exists('locales', 'code')->where('status', 1),
                Rule::when($channelLocales !== null, [Rule::in($channelLocales ?? [])]),
            ],
            'render_templates' => ['nullable', Rule::in(['0', '1', 'true', 'false'])],
        ])->validate();

        return $this->templateRenderScope = [
            'render'  => filter_var($scope['render_templates'] ?? true, FILTER_VALIDATE_BOOLEAN),
            'channel' => $scope['channel'] ?? null,
            'locale'  => $scope['locale'] ?? null,
        ];
    }

    protected function channelLocaleCodes(mixed $channel): ?array
    {
        if (! is_string($channel) || $channel === '') {
            return null;
        }

        return app(ChannelRepository::class)->findOneByField('code', $channel)?->locales->pluck('code')->all();
    }

    /**
     * Render the template sources of the values unless the request asks for the stored sources.
     */
    protected function responseValues(?array $values): ?array
    {
        $scope = $this->templateRenderScope();

        return $values !== null && $scope['render']
            ? $this->productValuesRenderer()->renderAllScopes($values, $scope['channel'], $scope['locale'], $this->remainingRenderedBytes)
            : $values;
    }

    /**
     * Prepares the query builder for API requests.
     *
     * @return \Illuminate\Database\Query\Builder The query builder for the product repository.
     */
    public function prepareApiQueryBuilder()
    {
        [$queryBuilder] = $this->productRepository->queryBuilderFromDatabase([]);

        $this->addFilter('sku', [
            '=',
            'IN',
            'NOT IN',
        ]);
        $this->registerStatusFilter();
        $this->registerDateFilters();

        return $queryBuilder;
    }

    /**
     * Registers the delta-sync filters shared by every product listing endpoint.
     */
    protected function registerDateFilters(): void
    {
        $operators = ['>', '>=', '<', '<=', 'BETWEEN'];

        $this->addFilter('updated_at', $operators, null, 'datetime');
        $this->addFilter('created_at', $operators, null, 'datetime');
    }

    /**
     * Registers the product status filter with boolean value validation.
     */
    protected function registerStatusFilter(): void
    {
        $this->addFilter('status', ['='], null, 'boolean');
    }

    /**
     * Format data for API response.
     *
     * @return array An array of formatted category field data.
     *
     * @throws \Exception If the paginator data is not in the expected format.
     */
    public function formatData(): array
    {
        $this->templateRenderScope();

        $this->remainingRenderedBytes = ProductValuesRenderer::MAX_READ_RENDERED_BYTES;

        $paginator = $this->paginator->toArray();

        $withCompleteness = filter_var(request()->input('with_completeness', false), FILTER_VALIDATE_BOOLEAN);

        $withCalculated = $this->wantsCalculatedValues();

        $rows = $paginator['data'] ?? [];

        $completenessByProduct = $withCompleteness
            ? $this->completenessScoresByProduct(array_column($rows, 'id'))
            : null;

        $mergedValuesById = $this->variantValueResolver()->resolveBatch($rows);

        if ($this->templateRenderScope()['render']) {
            $this->productValuesRenderer()->preloadOptionLabels(array_map(
                fn (array $item): ?array => $mergedValuesById[$item['id']] ?? $item['values'],
                $rows,
            ));
        }

        return array_map(
            fn (array $item): array => $this->normalizeProduct(
                $item,
                $withCompleteness,
                $completenessByProduct,
                mergedValues: $mergedValuesById[$item['id']] ?? null,
                withCalculated: $withCalculated,
            ),
            $rows,
        );
    }

    /**
     * Get category field by its code.
     *
     * Always includes the `associations` block — one extra query per request, unlike
     * the listing in `formatData()`, which omits it to avoid an N+1 query per row.
     *
     * @param  string  $code  The unique code of the category field.
     * @return array An associative array containing the category field's code, status, and label.
     *
     * @throws ModelNotFoundException If a category field with the given code is not found.
     */
    public function getByCode(string $code)
    {
        $this->templateRenderScope();

        $this->remainingRenderedBytes = ProductValuesRenderer::MAX_READ_RENDERED_BYTES;

        $this->prepareForSingleData();

        $requestedFilters = [
            'sku' => [
                [
                    'operator' => '=',
                    'value'    => $code,
                ],
            ],
        ];

        $this->queryBuilder = $this->processRequestedFilters($requestedFilters);
        $product = $this->queryBuilder->first()?->toArray();

        if (! $product) {
            throw new ModelNotFoundException(
                sprintf('Product with sku %s could not be found.', (string) $code)
            );
        }

        $withCompleteness = filter_var(request()->input('with_completeness', false), FILTER_VALIDATE_BOOLEAN);

        $mergedValues = $this->variantValueResolver()->resolveBatch([$product])[$product['id']] ?? null;

        return $this->normalizeProduct(
            $product,
            $withCompleteness,
            withAssociations: true,
            mergedValues: $mergedValues,
            withCalculated: $this->wantsCalculatedValues(),
        );
    }

    /**
     * Determine if this request asked for calculated attribute values.
     *
     * Opt-in, mirroring `with_completeness`: a calculated value is produced for
     * every channel/locale the response carries, so computing them for a paged
     * listing that nobody asked for them in would be work thrown away.
     */
    protected function wantsCalculatedValues(): bool
    {
        return filter_var(request()->input('with_calculated', false), FILTER_VALIDATE_BOOLEAN);
    }

    public function getSuperAttributes($data)
    {
        if (! isset($data['super_attributes'])) {
            return [];
        }

        return array_map(function ($data) {
            return $data['code'];
        }, $data['super_attributes']);
    }

    /**
     * Retrieves variant data for a product.
     *
     * @param  array  $data  The product data containing variant information.
     * @param  array  $superAttributes  The super attributes of the product.
     * @return array
     */
    public function getVariants(array $data, array $superAttributes)
    {
        if (! isset($data['variants'])) {
            return [];
        }

        return array_map(function ($data) use ($superAttributes) {
            $variantAttributes = $this->getVariantAttributeAndOption(array_intersect($superAttributes, array_keys($data['values']['common'])), $data['values']['common']);

            return [
                'sku'        => $data['sku'],
                'attributes' => $variantAttributes,
            ];
        }, $data['variants'] ?? []);
    }

    /**
     * Retrieves variant attribute and option data for a product.the product data. The retrieved attribute and option values are then stored in a new array.
     *
     * @param  array  $superAttributes  An array of super attribute codes.
     * @param  array  $data  An array of product data containing variant information.
     * @return array An array of variant attribute and option data.
     */
    public function getVariantAttributeAndOption(array $superAttributes, array $data)
    {
        $variantAttributues = [];
        foreach ($superAttributes as $key => $value) {
            $variantAttributues[$value] = $data[$value];
        }

        return $variantAttributues;
    }

    /**
     * Applies the specified operator to the query builder based on the given column and value.
     *
     * @param  Builder  $scopeQueryBuilder  The query builder instance to apply the operator to.
     * @param  string  $requestedColumn  The column to apply the operator to.
     * @param  array  $value  The value and operator to apply.
     * @return Builder The updated query builder instance.
     */
    public function operatorByFilter($scopeQueryBuilder, $requestedColumn, $value)
    {
        $filterTable = isset($this->fieldFiltersAndOperators[$requestedColumn]['filterTable']) ? $this->fieldFiltersAndOperators[$requestedColumn]['filterTable'].'.' : 'products.';

        switch ($requestedColumn) {
            case 'sku':
                $column = $filterTable.'sku';

                return match ($value['operator']) {
                    $this->operators['IN_LIST']     => $scopeQueryBuilder->whereIn($column, $value['value']),
                    $this->operators['NOT_IN_LIST'] => $scopeQueryBuilder->whereNotIn($column, $value['value']),
                    $this->operators['EQUALS']      => $scopeQueryBuilder->where($column, $value['value']),
                };
            case 'parent':
                $scopeQueryBuilder->where($filterTable.'parent_id', $this->getParentIdByCode($scopeQueryBuilder, $value['value']));
                break;
            case 'family':
                $scopeQueryBuilder = $this->filterByFamily($scopeQueryBuilder, $value['operator'], $value['value']);
                break;
            case 'categories':
                $scopeQueryBuilder = $this->filterByCategories($scopeQueryBuilder, $value['operator'], $filterTable, $value['value']);
                break;
            case 'updated_at':
            case 'created_at':
                $scopeQueryBuilder = $this->applyComparisonFilter($scopeQueryBuilder, $filterTable.$requestedColumn, $value);
                break;
            default:
                $scopeQueryBuilder->where($filterTable.$requestedColumn, $value['value']);
                break;
        }

        return $scopeQueryBuilder;
    }

    /**
     * Retrieves the ID of a product based on its code.
     *
     * The lookup must match a configurable product AND the given SKU: matching on type
     * alone returns any configurable product and masks an invalid SKU.
     *
     * @return int|null
     *
     * @throws ModelNotFoundException If a product with the given code is not found.
     */
    protected function getParentIdByCode(Builder $queryBuilder, string $sku)
    {
        $parentQuery = clone $queryBuilder;
        $parentQuery->where('products.sku', $sku)
            ->where('products.type', ProductType::Configurable->value);
        $parentId = $parentQuery->first()?->id;

        if (! $parentId) {
            throw new UnprocessableEntityHttpException(
                sprintf('Parent filter value "%s" is not a valid configurable product SKU.', (string) $sku)
            );
        }

        return $parentId;
    }

    /**
     * Filters the product query builder by the attribute family code.
     *
     *
     * @return Builder
     */
    protected function filterByFamily(Builder $scopeQueryBuilder, string $operator, array $code)
    {
        $scopeQueryBuilder->whereHas('attribute_family', function ($query) use ($operator, $code) {
            if ($this->operators['IN_LIST'] == $operator) {
                $query->whereIn('attribute_families.code', $code);
            } else {
                $query->whereNotIn('attribute_families.code', $code);
            }

            return $query;
        });

        return $scopeQueryBuilder;
    }

    /**
     * Filters the product query builder by the category code.
     *
     * @return Builder
     */
    protected function filterByCategories(Builder $scopeQueryBuilder, string $operator, string $filterTable, array $value)
    {
        if ($this->operators['IN_LIST'] == $operator) {
            $scopeQueryBuilder->whereJsonContains($filterTable.'values->categories', $value);
        } else {
            $scopeQueryBuilder->whereJsonDoesntContain($filterTable.'values->categories', $value);
        }

        return $scopeQueryBuilder;
    }

    /**
     * Normalize product data for API response
     */
    /**
     * Shape one product row for the API response.
     *
     * @param  array<string, list<array<string, mixed>>>|null  $completenessByProduct
     * @param  array|null  $mergedValues  This row's `values`, already merged with its
     *                                    ancestor chain by `VariantValueResolver::resolveBatch()`.
     *                                    Falls back to the row's own `values` when absent
     *                                    (e.g. a row with no parent).
     */
    protected function normalizeProduct(array $product, bool $withCompleteness = false, ?array $completenessByProduct = null, bool $withAssociations = false, ?array $mergedValues = null, bool $withCalculated = false): array
    {
        $values = $mergedValues ?? $product['values'];

        if ($withCalculated) {
            $values = $this->withDerivedValues($product, $values);
        }

        $responseData = [
            'sku'        => $product['sku'],
            'status'     => (bool) $product['status'],
            'parent'     => $product['parent']['sku'] ?? null,
            'family'     => $product['attribute_family']['code'],
            'type'       => $product['type'],
            'additional' => $product['additional'],
            'created_at' => $product['created_at'],
            'updated_at' => $product['updated_at'],
            'values'     => $this->responseValues($values),
        ];

        if (in_array($product['type'], ProductType::VARIANT_PARENT_VALUES, true)) {
            $superAttributes = $this->getSuperAttributes($product);

            $responseData['super_attributes'] = $superAttributes;
            $responseData['variants'] = $this->getVariants($product, $superAttributes);
        }

        if ($withCompleteness) {
            $responseData['completeness'] = $completenessByProduct !== null
                ? ($completenessByProduct[$product['id']] ?? [])
                : $this->getCompletenessScores($product['id']);
        }

        if ($withAssociations) {
            $responseData['associations'] = $this->getAssociationsForProduct($product['id']);
        }

        return $responseData;
    }

    /**
     * Builds the `associations` response block: every link across ALL association
     * types (legacy sections and custom types alike), grouped by type `code`, each
     * carrying the related product's `sku` and the link's `additional_data` — the
     * per-link data the legacy flat SKU lists cannot carry. Purely additive.
     *
     * @return array<string, array<int, array{related_sku: ?string, additional_data: ?array}>>
     */
    protected function getAssociationsForProduct(int $productId): array
    {
        $links = $this->productAssociationRepository->getLinksForProduct($productId);

        $grouped = [];

        foreach ($links as $link) {
            $typeCode = $link->associationType?->code;

            if (! $typeCode) {
                continue;
            }

            $grouped[$typeCode][] = [
                'related_sku'     => $link->relatedProduct?->sku,
                'additional_data' => $link->additional_data,
            ];
        }

        return $grouped;
    }

    /**
     * Add derived attribute values to a product's `values` block.
     *
     * The response carries every scope at once rather than one channel/locale,
     * so the values are computed for each combination. Resolved lazily and
     * skipped outright when nothing is derived, and the channel/locale map is
     * read once per request rather than once per row. A null `values` block is
     * returned untouched when there is nothing to add, so the payload shape of
     * a catalogue that does not use the feature does not change.
     *
     * @param  array<string, mixed>  $product
     */
    protected function withDerivedValues(array $product, ?array $values): ?array
    {
        $resolver = $this->derivedValueResolver ??= app(DerivedValueResolver::class);

        if (! $resolver->hasDerivedValues()) {
            return $values;
        }

        $resolved = $values ?? [];

        return $resolver->mergeAllScopes(
            $resolved,
            ProductContext::fromApiRow($product, $resolved),
            $this->channelsAndLocales(),
        );
    }

    /**
     * Get the channel code => locale codes map, memoised per request.
     *
     * @return array<string, array<int, string>>
     */
    protected function channelsAndLocales(): array
    {
        if ($this->channelsAndLocales !== null) {
            return $this->channelsAndLocales;
        }

        $map = [];

        foreach (app(ChannelRepository::class)->with('locales')->all() as $channel) {
            $map[$channel->code] = $channel->locales->pluck('code')->all();
        }

        return $this->channelsAndLocales = $map;
    }

    protected function getCompletenessScores(string $id): array
    {
        return $this->completenessScoresByProduct([$id])[$id] ?? [];
    }

    /**
     * Batch-load completeness scores for a set of products, grouped by product id,
     * so a paginated list does not run one query per row.
     *
     * @param  array<int, int|string>  $ids
     * @return array<string, list<array<string, mixed>>>
     */
    protected function completenessScoresByProduct(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return $this->productCompletenessScoreRepository
            ->findWhereIn('product_id', $ids)
            ->load(['channel:id,code', 'locale:id,code'])
            ->groupBy('product_id')
            ->map(fn ($scores): array => $scores->map(fn ($completeness): array => [
                'channel' => $completeness->channel->code,
                'locale'  => $completeness->locale->code,
                'score'   => $completeness->score,
            ])->values()->all())
            ->all();
    }
}
