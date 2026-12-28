<?php

namespace Webkul\Admin\Http\Controllers\Catalog;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Webkul\Admin\DataGrids\Catalog\ProductDataGrid;
use Webkul\Admin\Filters\ProductPropertyFilters;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\Admin\Http\Requests\CheckVariantUniquenessForm;
use Webkul\Admin\Http\Requests\ConfigurableVariantsForm;
use Webkul\Admin\Http\Requests\ProductAttributeForm;
use Webkul\Admin\Http\Requests\ProductAttributeGroupsForm;
use Webkul\Admin\Http\Requests\ProductCreateForm;
use Webkul\Admin\Http\Requests\ProductForm;
use Webkul\Admin\Http\Requests\QueueQuickExportRequest;
use Webkul\Admin\Http\Requests\SelectableMassDestroyRequest;
use Webkul\Admin\Http\Requests\SelectableMassUpdateRequest;
use Webkul\Admin\Http\Requests\VariantChildrenForm;
use Webkul\Admin\Http\Requests\VariantNodeForm;
use Webkul\Admin\Http\Resources\Catalog\AssociationTypeLinkResource;
use Webkul\Admin\Http\Resources\Catalog\ConfigurableVariantResource;
use Webkul\Admin\Http\Resources\Catalog\GridScopeChannelResource;
use Webkul\Admin\Jobs\ExportDataGridSelection;
use Webkul\Admin\Jobs\ProcessMassActionSelection;
use Webkul\Admin\Traits\AttributeColumnTrait;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Attribute\Models\AttributeOptionProxy;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Completeness\Jobs\ProductCompletenessJob;
use Webkul\Core\Repositories\ChannelRepository;
use Webkul\Product\Contracts\DisplayImageResolver;
use Webkul\Product\Contracts\Product as ProductContract;
use Webkul\Product\Contracts\ProductAssociation as ProductAssociationContract;
use Webkul\Product\Contracts\VariantStructurePlanner;
use Webkul\Product\Contracts\VariantValueResolver;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Enums\VariantLevel;
use Webkul\Product\Facades\ProductValueMapper as ProductValueMapperFacade;
use Webkul\Product\Helpers\ProductType as ProductTypeHelper;
use Webkul\Product\Jobs\MassDeleteProducts;
use Webkul\Product\Jobs\MassUpdateProductsStatus;
use Webkul\Product\Models\Product;
use Webkul\Product\Models\ProductProxy;
use Webkul\Product\Models\VariantStructure;
use Webkul\Product\Repositories\AssociationTypeRepository;
use Webkul\Product\Repositories\ProductAssociationRepository;
use Webkul\Product\Repositories\ProductRepository;
use Webkul\Product\Repositories\VariantStructureRepository;
use Webkul\Product\Type\AbstractType;
use Webkul\Product\Validator\ProductValuesValidator;
use Webkul\Product\Validator\RequiredAttributesValidator;

class ProductController extends Controller
{
    use AttributeColumnTrait;

    /*
    * Using const variable for status
    */
    const ACTIVE_STATUS = 1;

    /**
     * Default page size for the paginated {@see configurableVariants()} listing.
     */
    const CONFIGURABLE_VARIANTS_PER_PAGE = 10;

    /**
     * Default page size for the paginated {@see variantChildren()} listing.
     */
    const VARIANT_CHILDREN_PER_PAGE = 50;

    /**
     * Upper bound for a client-requested {@see variantChildren()} page size.
     */
    const VARIANT_CHILDREN_MAX_PER_PAGE = 200;

    /**
     * Upper bound for the axis options a {@see variantChildren()} search term
     * may resolve to before it is used to filter children.
     */
    const VARIANT_CHILDREN_MAX_MATCHED_OPTIONS = 500;

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(
        protected ProductRepository $productRepository,
        protected ProductValuesValidator $valuesValidator,
        protected ChannelRepository $channelRepository,
        protected AttributeRepository $attributeRepository,
        protected AssociationTypeRepository $associationTypeRepository,
        protected ProductAssociationRepository $productAssociationRepository,
        protected VariantStructureRepository $variantStructureRepository,
        protected VariantStructurePlanner $variantStructurePlanner,
        protected RequiredAttributesValidator $requiredAttributesValidator,
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(): View|JsonResponse|RedirectResponse
    {
        if (! request()->ajax()) {
            return view('admin::catalog.products.index', [
                'scopeChannels' => GridScopeChannelResource::collection(
                    $this->channelRepository->with(['translations', 'locales'])->all()
                )->resolve(),
            ]);
        }

        if (request()->boolean('export')) {
            return redirect()->route('admin.catalog.products.quick-export', request()->query());
        }

        return app(ProductDataGrid::class)->toJson();
    }

    /**
     * Quick export of the product grid.
     */
    public function quickExport(): BinaryFileResponse
    {
        abort_unless(request()->boolean('export'), 404);

        return app(ProductDataGrid::class)->toJson();
    }

    /**
     * Queue the quick export of every product matching the grid's filters.
     */
    public function queueQuickExport(QueueQuickExportRequest $queueQuickExportRequest): JsonResponse
    {
        ExportDataGridSelection::dispatch(
            ProductDataGrid::class,
            $queueQuickExportRequest->selectionParams(),
            $queueQuickExportRequest->input('format'),
            auth()->guard('admin')->id(),
            'admin::app.catalog.products.index.datagrid.select-all.export',
            'admin.catalog.products.quick-export.download',
        );

        return new JsonResponse([
            'message' => trans('admin::app.catalog.products.index.datagrid.select-all.export.queued'),
        ]);
    }

    /**
     * Download a finished quick export, only ever from the signed-in admin's own exports.
     */
    public function downloadQuickExport(string $file): StreamedResponse
    {
        $path = sprintf('%s/%d/%s', ExportDataGridSelection::DIRECTORY, auth()->guard('admin')->id(), $file);

        $disk = Storage::disk(ExportDataGridSelection::DISK);

        abort_unless($disk->exists($path), 404);

        return $disk->download($path, 'products.'.pathinfo($file, PATHINFO_EXTENSION));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(ProductCreateForm $request): JsonResponse
    {
        $data = $request->only([
            'type',
            'attribute_family_id',
            'sku',
            'family',
            'variant_structure_id',
        ]);

        $data['variant_structure_id'] = $request->input('variant_structure_id');

        if (ProductTypeHelper::hasVariants($data['type'])) {
            $structures = $this->variantStructureRepository->findWhere([
                'attribute_family_id' => $data['attribute_family_id'],
            ])->filter(fn (VariantStructure $structure): bool => $structure->hasAllAxisAttributesInFamily())->values();

            if (! empty($data['variant_structure_id'])) {
                $structure = $structures->firstWhere('id', (int) $data['variant_structure_id']);

                if (! $structure) {
                    return new JsonResponse([
                        'errors' => [
                            'variant_structure_id' => [trans('admin::app.catalog.products.index.create.invalid-variant-structure')],
                        ],
                    ], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
                }

                $data['variant_structure_id'] = $structure->id;
                $data['super_attributes'] = $this->variantStructurePlanner->allAxisCodes($structure);
            } else {
                if ($structures->isEmpty()) {
                    return new JsonResponse([
                        'errors' => [
                            'attribute_family_id' => [trans('admin::app.catalog.products.index.create.no-variant-structure')],
                        ],
                    ], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
                }

                return new JsonResponse([
                    'data' => [
                        'variant_structures' => $structures->map(fn (VariantStructure $structure): array => [
                            'id'     => $structure->id,
                            'name'   => $structure->name ?: $structure->code,
                            'code'   => $structure->code,
                            'levels' => $structure->levels,
                        ])->values(),
                    ],
                ]);
            }
        }

        Event::dispatch('catalog.product.create.before');

        $product = $this->productRepository->create($data);

        Event::dispatch('catalog.product.create.after', $product);

        session()->flash('success', trans('admin::app.catalog.products.create-success'));

        return new JsonResponse([
            'data' => [
                'redirect_url' => route('admin.catalog.products.edit', $product->id),
            ],
        ]);
    }

    /**
     * Create a new `variant_group` or `simple` node under a configurable or one of
     * its `variant_group` children. The node owns only its fixed axis value; the
     * rest resolves from the ancestor chain at read time. Duplicate check and sku
     * generation read the parent's children, so both run under its row lock.
     */
    public function createVariantNode(VariantNodeForm $request, int $configurableId): JsonResponse
    {
        $configurable = $this->productRepository->findOrFail($configurableId);

        if ($configurable->type !== ProductType::Configurable->value || ! $configurable->variantStructure) {
            abort(404);
        }

        $role = $request->input('role');

        $parent = $this->resolveVariantNodeParent($configurable, $request->input('parent_id'), $role);

        if (! $parent) {
            abort(404);
        }

        $axisValues = $request->input('values');

        $node = DB::transaction(function () use ($configurable, $parent, $role, $axisValues, $request) {
            ProductProxy::modelClass()::whereKey($parent->id)->lockForUpdate()->first();

            if ($this->variantNodeExists($parent, $role, $axisValues)) {
                return null;
            }

            $typeInstance = $configurable->getTypeInstance();

            if ($role === ProductType::VariantGroup->value) {
                return $typeInstance->createVariantGroup($configurable, [
                    'group_values' => $axisValues,
                    'sku'          => $request->input('sku') ?: $this->uniqueVariantNodeSku($configurable, $configurable, $axisValues),
                ]);
            }

            return $typeInstance->createVariant($configurable, $configurable->super_attributes, [
                'parent_id'                      => $parent->id,
                'sku'                            => $request->input('sku') ?: $this->uniqueVariantNodeSku($configurable, $parent, $axisValues),
                AbstractType::PRODUCT_VALUES_KEY => [
                    AbstractType::COMMON_VALUES_KEY => $axisValues,
                ],
            ]);
        });

        if (! $node) {
            return new JsonResponse([
                'message' => trans('admin::app.catalog.products.edit.types.configurable.create.variant-already-exists'),
            ], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        Event::dispatch('catalog.product.create.after', $node);

        return new JsonResponse([
            'data' => [
                'id'           => $node->id,
                'redirect_url' => route('admin.catalog.products.edit', $node->id),
            ],
        ]);
    }

    /**
     * Resolve the parent a new variant node belongs under, from the requested
     * `parent_id` (null means the configurable itself) and the node's `role`.
     * Returns null for any combination outside the configurable's own subtree or
     * its structure's shape.
     */
    protected function resolveVariantNodeParent(Product $configurable, mixed $parentId, string $role): ?Product
    {
        $levels = (int) $configurable->variantStructure->levels;

        if (empty($parentId) || (int) $parentId === $configurable->id) {
            if ($role === ProductType::VariantGroup->value) {
                return $levels === 2 ? $configurable : null;
            }

            return $levels === 1 ? $configurable : null;
        }

        if ($role !== ProductType::Simple->value) {
            return null;
        }

        $parent = $this->productRepository->find($parentId);

        if (
            ! $parent
            || $parent->type !== ProductType::VariantGroup->value
            || (int) $parent->parent_id !== $configurable->id
        ) {
            return null;
        }

        return $parent;
    }

    /**
     * A sibling already fixed on the same axis combination makes the new node
     * a duplicate: two children of one parent cannot resolve to the same
     * variant. Matched in SQL on the JSON axis values rather than in PHP so a
     * parent with thousands of children stays cheap.
     */
    protected function variantNodeExists(Product $parent, string $role, array $axisValues): bool
    {
        $query = $parent->variants()->where('type', $role);

        foreach ($axisValues as $code => $value) {
            $query->where('values->common->'.$code, $value);
        }

        return $query->exists();
    }

    /**
     * Default sku for a newly created variant node: the resolved base sku
     * (the parent's own sku, or the configurable's when creating directly
     * under it) plus a slug of every new axis value, made unique with a
     * numeric suffix on collision.
     */
    protected function uniqueVariantNodeSku(Product $configurable, Product $base, array $axisValues): string
    {
        $prefix = $base->id === $configurable->id ? $configurable->sku : $base->sku;

        $slug = Str::slug(implode('-', $axisValues));

        $candidate = $prefix.'-'.$slug;

        $suffix = 1;

        while ($this->productRepository->findOneByField('sku', $candidate)) {
            $suffix++;

            $candidate = $prefix.'-'.$slug.'-'.$suffix;
        }

        return $candidate;
    }

    /**
     * Paginated, searchable listing of a configurable's created variant children —
     * the on-demand counterpart to the ancestry-only {@see buildVariantTree()}
     * payload, so the sidebar can browse thousands of variants without inlining
     * them. `axis` labels each child; `query` filters by that label or the sku.
     */
    public function variantChildren(VariantChildrenForm $request, int $configurableId): JsonResponse
    {
        $configurable = $this->productRepository->findOrFail($configurableId);

        if ($configurable->type !== ProductType::Configurable->value || ! $configurable->variantStructure) {
            abort(404);
        }

        $parent = $this->resolveVariantChildrenParent($configurable, $request->input('parent_id'));

        if (! $parent) {
            abort(404);
        }

        $search = trim((string) $request->input('query', ''));
        $page = max(1, (int) $request->input('page', 1));
        $perPage = min(max((int) ($request->input('perPage') ?: self::VARIANT_CHILDREN_PER_PAGE), 1), self::VARIANT_CHILDREN_MAX_PER_PAGE);

        $expectedRole = $parent->id === $configurable->id && (int) $configurable->variantStructure->levels === 2
            ? ProductType::VariantGroup->value
            : ProductType::Simple->value;

        $axes = $this->variantChildrenAxisCodes($configurable, $expectedRole);

        $childrenQuery = $parent->variants()->where('type', $expectedRole);

        if ($nodeId = $request->integer('node_id')) {
            $childrenQuery->whereKey($nodeId);
        }

        if ($search !== '') {
            $matchingOptionCodes = AttributeOptionProxy::modelClass()::whereHas('attribute', fn (Builder $query): Builder => $query->whereIn('code', $axes))
                ->whereTranslationLike('label', '%'.$search.'%')
                ->limit(self::VARIANT_CHILDREN_MAX_MATCHED_OPTIONS)
                ->pluck('code');

            $childrenQuery->where(function (Builder $builder) use ($axes, $search, $matchingOptionCodes): void {
                $builder->where('sku', 'LIKE', '%'.$search.'%');

                if ($matchingOptionCodes->isNotEmpty()) {
                    foreach ($axes as $axisCode) {
                        $builder->orWhereIn('values->common->'.$axisCode, $matchingOptionCodes);
                    }
                }
            });
        }

        $paginator = $childrenQuery->orderBy('id')->paginate($perPage, ['*'], 'page', $page);

        $axisKeys = array_flip($axes);
        $labelsByAxis = $this->variantAxisLabels($paginator->getCollection()->map(
            fn (Product $child): array => array_intersect_key($child->values['common'] ?? [], $axisKeys)
        ));

        $childIds = $paginator->getCollection()->pluck('id')->all();

        $channel = core()->getRequestedChannel();
        $locale = core()->getRequestedLocale();

        $completenessByProduct = ($channel && $locale)
            ? DB::table('product_completeness')
                ->whereIn('product_id', $childIds)
                ->where('channel_id', $channel->id)
                ->where('locale_id', $locale->id)
                ->pluck('score', 'product_id')
            : collect();

        $isGroupList = $expectedRole === ProductType::VariantGroup->value;

        $leafTotals = $isGroupList
            ? ProductProxy::modelClass()::whereIn('parent_id', $childIds)
                ->selectRaw('parent_id, count(*) as aggregate')
                ->groupBy('parent_id')
                ->pluck('aggregate', 'parent_id')
            : collect();

        $leafComplete = ($isGroupList && $channel && $locale)
            ? DB::table('products as p')
                ->join('product_completeness as pc', 'pc.product_id', '=', 'p.id')
                ->whereIn('p.parent_id', $childIds)
                ->where('pc.channel_id', $channel->id)
                ->where('pc.locale_id', $locale->id)
                ->where('pc.score', 100)
                ->select('p.parent_id')
                ->selectRaw('count(*) as aggregate')
                ->groupBy('p.parent_id')
                ->pluck('aggregate', 'p.parent_id')
            : collect();

        $displayImage = app(DisplayImageResolver::class);
        $imageAttributes = $displayImage->attributes($configurable);
        $channelCode = $channel?->code ?? core()->getRequestedChannelCode();
        $localeCode = $locale?->code ?? core()->getRequestedLocaleCode();

        $options = $paginator->getCollection()->map(function (Product $child) use ($axes, $isGroupList, $labelsByAxis, $completenessByProduct, $leafTotals, $leafComplete, $displayImage, $imageAttributes, $channelCode, $localeCode): array {
            $axisValues = [];
            $axisFix = [];
            $axisLabels = [];

            foreach ($axes as $axisCode) {
                $optionCode = $child->values['common'][$axisCode] ?? null;

                if ($optionCode !== null && $optionCode !== '') {
                    $optionLabel = ($labelsByAxis[$axisCode][$optionCode] ?? null) ?: "[{$optionCode}]";
                    $axisValues[$axisCode] = $optionLabel;
                    $axisFix[$axisCode] = $optionCode;
                    $axisLabels[$axisCode][$optionCode] = $optionLabel;
                }
            }

            $label = $axisValues ? implode(', ', $axisValues) : $child->sku;

            $image = $displayImage->url($child, $channelCode, $localeCode, $imageAttributes);

            return [
                'id'              => $child->id,
                'axisValues'      => $axisValues,
                'axisFix'         => $axisFix,
                'axisLabels'      => $axisLabels,
                'label'           => $label,
                'sku'             => $child->sku,
                'image'           => $image,
                'completeness'    => $isGroupList ? null : (isset($completenessByProduct[$child->id]) ? (int) $completenessByProduct[$child->id] : null),
                'variantTotal'    => $isGroupList ? (int) ($leafTotals[$child->id] ?? 0) : null,
                'variantComplete' => $isGroupList ? (int) ($leafComplete[$child->id] ?? 0) : null,
                'redirect_url'    => route('admin.catalog.products.edit', $child->id),
            ];
        })->values();

        return new JsonResponse([
            'options'  => $options,
            'page'     => $paginator->currentPage(),
            'lastPage' => $paginator->lastPage(),
            'total'    => $paginator->total(),
        ]);
    }

    /**
     * One page of a configurable's direct variants for the edit page's variants
     * panel, filtered by super attribute option and SKU.
     */
    public function configurableVariants(ConfigurableVariantsForm $request, int $id): JsonResponse
    {
        $configurable = $request->configurable();

        $superAttributeCodes = $configurable->super_attributes->pluck('code')->all();

        $paginator = $this->productRepository->paginateVariants(
            parentId: $configurable->id,
            optionFilters: (array) $request->input('filters', []),
            search: trim((string) $request->input('query', '')),
            perPage: (int) ($request->input('perPage') ?: self::CONFIGURABLE_VARIANTS_PER_PAGE),
            page: (int) $request->input('page', 1),
            excludeIds: array_map(intval(...), (array) $request->input('exclude', [])),
        );

        $paginator->through(fn (Product $variant): ConfigurableVariantResource => new ConfigurableVariantResource($variant, $superAttributeCodes));

        return ConfigurableVariantResource::collection($paginator)->response();
    }

    /**
     * Get one page of the product family's attribute groups for the editor sidebar.
     */
    public function attributeGroups(ProductAttributeGroupsForm $request, int $id): JsonResponse
    {
        $product = $this->productRepository->findOrFail($id);

        return new JsonResponse($this->attributeGroupPage(
            $product->attribute_family,
            max(1, (int) $request->input('page', 1)),
            trim((string) $request->input('query', '')),
            $request->filled('active') ? (int) $request->input('active') : null
        ));
    }

    /**
     * The axis codes a listing's children are fixed on: level 1 for the
     * `variant_group` children of a 2-level configurable, the leaf level
     * (2 when the structure has one, 1 otherwise) for `simple` children.
     *
     * @return array<int, string>
     */
    protected function variantChildrenAxisCodes(Product $configurable, string $expectedRole): array
    {
        $structure = $configurable->variantStructure;

        $byLevel = $this->variantStructurePlanner->axisCodesByLevel($structure);

        $level = $expectedRole === ProductType::VariantGroup->value || (int) $structure->levels === 1
            ? 'level_1'
            : 'level_2';

        return $byLevel[$level] ?? [];
    }

    /**
     * Resolve the parent a variant-children listing is scoped to, from the requested
     * `parent_id` (null means the configurable itself). Returns null for any parent
     * outside the configurable's own subtree — {@see resolveVariantNodeParent()}'s
     * guard without a `role`, which the caller derives from the level count.
     */
    protected function resolveVariantChildrenParent(Product $configurable, mixed $parentId): ?Product
    {
        if (empty($parentId) || (int) $parentId === $configurable->id) {
            return $configurable;
        }

        $parent = $this->productRepository->find($parentId);

        if (
            ! $parent
            || $parent->type !== ProductType::VariantGroup->value
            || (int) $parent->parent_id !== $configurable->id
        ) {
            return null;
        }

        return $parent;
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(int $id): View|RedirectResponse
    {
        try {
            $product = $this->productRepository->findOrFail($id);
        } catch (ModelNotFoundException $e) {
            report($e);

            session()->flash('error', trans('admin::app.catalog.products.no-longer-exists'));

            return redirect()->route('admin.catalog.products.index');
        }

        $requestedChannelId = core()->getRequestedChannel()->id;

        $requiredAttributes = $product->getCompletenessAttributes($requestedChannelId, core()->getRequestedLocale()->id)
            ->keyBy('attribute_id')
            ->map(fn (object $item): int => (int) $item->attribute_id)
            ->toArray();

        $scores = $product->getCompletenessScore($requestedChannelId);

        $averageScore = count($scores) ? round(array_sum(array_column($scores, 'score')) / count($scores)) : null;

        $associationTypes = $this->getAssociationTypesForView($product);

        $variantTree = $this->buildVariantTree($product);

        $variantFieldLocks = $this->buildVariantFieldLocks($product);

        $headerImage = $this->headerImage($product);

        $headerTitle = $this->headerTitle($product);

        $headerTitleField = $this->headerTitleField($product);

        $productLevel = $this->productLevel($product);

        $family = $product->attribute_family;

        $lazyGroups = $family->attributeCount() > (int) config('product_editor.lazy_group_threshold');

        $groupAttributes = [];

        $nextGroupId = null;

        if ($lazyGroups) {
            $localeCode = core()->getRequestedLocaleCode();

            $first = $family->groupSummaryByCode($localeCode, request()->query('group'));

            $renderGroups = collect($first ? [$first] : []);

            if ($first) {
                $groupAttributes[$first->id] = $product->getEditableAttributesForGroup((int) $first->id);

                $nextGroupId = $family->groupSummaryAfter($localeCode, (int) $first->position)?->id;
            }
        } else {
            $renderGroups = $family->familyGroups()->with('translations')->orderBy('position')->get();
        }

        return view('admin::catalog.products.edit', compact(
            'product',
            'requiredAttributes',
            'scores',
            'averageScore',
            'associationTypes',
            'variantTree',
            'variantFieldLocks',
            'headerImage',
            'headerTitle',
            'headerTitleField',
            'productLevel',
            'lazyGroups',
            'renderGroups',
            'groupAttributes',
            'nextGroupId'
        ));
    }

    /** Current completeness of a product for the requested channel and locale. */
    public function completeness(int $id): JsonResponse
    {
        $product = $this->productRepository->findOrFail($id);

        $scores = $product->getCompletenessScore(core()->getRequestedChannel()->id);

        $current = $scores[core()->getRequestedLocale()->id] ?? null;

        return new JsonResponse([
            'state' => [
                'score'        => $current['score'] ?? null,
                'missingCount' => $current['missing_count'] ?? 0,
                'average'      => count($scores) ? round(array_sum(array_column($scores, 'score')) / count($scores)) : null,
                'localeScores' => collect($scores)->map(fn ($row) => $row['score'])->all(),
            ],
        ]);
    }

    /**
     * Render one attribute group's fields for the product edit page's
     * scroll loader, together with the id of the group that follows it.
     */
    public function attributeGroupFields(int $id, int $groupId): JsonResponse
    {
        $product = $this->productRepository->findOrFail($id);

        $localeCode = core()->getRequestedLocaleCode();

        $group = $product->attribute_family->groupSummaryById($localeCode, $groupId);

        if (! $group) {
            abort(404);
        }

        $variantTree = $this->buildVariantTree($product);

        $variantFieldLocks = $this->buildVariantFieldLocks($product);

        $variantAxisCodes = $variantTree
            ? collect($variantTree['attributes'])->where('isAxis', true)->pluck('code')->all()
            : [];

        $html = view('admin::catalog.products.edit.attribute-group-fragment', [
            'product'            => $product,
            'group'              => $group,
            'customAttributes'   => $product->getEditableAttributesForGroup((int) $group->id),
            'variantHiddenCodes' => array_merge($variantAxisCodes, $variantFieldLocks['hidden'] ?? []),
            'variantFieldLocks'  => $variantFieldLocks,
            'currentLocale'      => core()->getRequestedLocale(),
            'currentChannel'     => core()->getRequestedChannel(),
            'requiredAttributes' => $product->getCompletenessAttributes(core()->getRequestedChannel()->id, core()->getRequestedLocale()->id)
                ->keyBy('attribute_id')
                ->map(fn ($item) => $item->attribute_id)
                ->toArray(),
        ])->render();

        return new JsonResponse([
            'html'        => $html,
            'groupId'     => (int) $group->id,
            'nextGroupId' => $product->attribute_family->groupSummaryAfter($localeCode, (int) $group->position)?->id,
        ]);
    }

    /**
     * Build one page of a family's attribute groups for the editor sidebar.
     *
     * Mirrors {@see AttributeFamilyController::groupPage()} but flags the group
     * currently being edited, so the sidebar can highlight it without a second
     * lookup.
     *
     * @return array{groups: array, total: int, lastPage: int, perPage: int}
     */
    private function attributeGroupPage(
        AttributeFamily $family,
        int $page,
        string $search = '',
        ?int $activeGroupId = null
    ): array {
        $perPage = (int) config('product_editor.groups_per_page');

        $counts = $family->attributeCountsByGroup();

        $result = $family->paginateGroupSummaries(core()->getRequestedLocaleCode(), $page, $perPage, $search);

        return [
            'groups' => $result['groups']->map(fn ($group): array => [
                'id'              => (int) $group->id,
                'code'            => $group->code,
                'name'            => ! empty($group->name) ? $group->name : '['.$group->code.']',
                'position'        => (int) $group->position,
                'attributesCount' => $counts[$group->id] ?? 0,
                'active'          => $activeGroupId === (int) $group->id,
            ])->values()->all(),
            'total'    => $result['total'],
            'lastPage' => $result['lastPage'],
            'perPage'  => $perPage,
        ];
    }

    /**
     * Builds the payload the product edit "Links" panel needs: for every type this
     * product already links to, its locale-resolved field definitions and links,
     * each with the related product's display data and `additional_data`. Types with
     * no links are absent — attached on demand, keeping the page payload flat.
     *
     * @return array<int, array{code: string, name: string, fields: array, links: array}>
     */
    private function getAssociationTypesForView(ProductContract $product): array
    {
        $linksByAssociationTypeId = $this->productAssociationRepository
            ->getLinksForProduct($product->id)
            ->groupBy('association_type_id');

        return $this->associationTypeRepository
            ->getActiveTypesByIds($linksByAssociationTypeId->keys()->all())
            ->map(function ($associationType) use ($linksByAssociationTypeId) {
                $links = $linksByAssociationTypeId->get($associationType->id, collect());

                return array_merge(
                    (new AssociationTypeLinkResource($associationType))->resolve(),
                    [
                        'links' => $links
                            ->map(fn ($link) => $this->getAssociationLinkForView($link))
                            ->values()
                            ->all(),
                    ]
                );
            })
            ->values()
            ->all();
    }

    /**
     * Normalizes a `ProductAssociation` link into the compact shape the Links
     * panel needs: the related product's display data (resolved via the same
     * `normalizeWithImage()` the legacy Links view already uses) plus the
     * link's stored `additional_data`.
     */
    private function getAssociationLinkForView(ProductAssociationContract $link): array
    {
        $relatedProduct = $link->relatedProduct;

        $normalizedRelatedProduct = $relatedProduct
            ? $relatedProduct->normalizeWithImage()
            : ['sku' => null, 'image' => null];

        return array_merge($normalizedRelatedProduct, [
            'additional_data' => $link->additional_data,
        ]);
    }

    /**
     * Resolve which family attributes a variant node inherits (locked) rather than
     * edits, and the value each inherits. Placement decides the level an attribute
     * is edited at; anything not owned at this node's level locks and shows the
     * ancestor's value. `sku` and axis attributes never lock; non-variants get null.
     *
     * @return array{currentLevel: string, locks: array<string, array{level: string, value: mixed}>}|null
     */
    protected function buildVariantFieldLocks(Product $product): ?array
    {
        $configurable = $this->resolveConfigurableForVariantTree($product);

        if (! $configurable || ! ($structure = $configurable->variantStructure)) {
            return null;
        }

        $currentLevel = ProductType::tryFrom((string) $product->type)?->variantLevel();

        if ($currentLevel === null) {
            return null;
        }

        $structure->loadMissing(['axes.attribute.translations', 'placements.attribute.translations']);

        $allAxisCodes = $this->variantStructurePlanner->allAxisCodes($structure);

        $groupAncestor = $product->type === ProductType::Simple->value && $product->parent?->type === ProductType::VariantGroup->value
            ? $product->parent
            : null;

        $ownerByLevel = [
            VariantLevel::Common->value    => $configurable,
            VariantLevel::SubParent->value => $groupAncestor,
        ];

        $channelCode = core()->getRequestedChannelCode();
        $localeCode = core()->getRequestedLocaleCode();

        $currentOrder = $currentLevel->order();

        $locks = [];
        $hidden = [];

        $resolvedValues = $product->resolvedValues();

        $axisDepths = [];

        foreach ($structure->axes as $axis) {
            if ($axisCode = $axis->attribute?->code) {
                $axisDepths[$axisCode] = $axis->level === 'level_2' ? 2 : 1;
            }
        }

        $fixedAxisDepth = match ($currentLevel) {
            VariantLevel::SubParent => 1,
            VariantLevel::Variant   => (int) $structure->levels,
            VariantLevel::Common    => 0,
        };

        foreach ($configurable->attribute_family->customAttributes as $attribute) {
            if ($attribute->code === 'sku') {
                continue;
            }

            if (in_array($attribute->code, $allAxisCodes, true)) {
                $axisDepth = $axisDepths[$attribute->code] ?? 1;

                if ($axisDepth < $fixedAxisDepth) {
                    $axisLevel = (int) $structure->levels === 2
                        ? ($axisDepth === 1 ? VariantLevel::SubParent->value : VariantLevel::Variant->value)
                        : null;

                    $locks[$attribute->code] = [
                        'axis'    => true,
                        'level'   => $axisLevel,
                        'ownerId' => $axisLevel === VariantLevel::SubParent->value ? $groupAncestor?->id : null,
                        'value'   => $attribute->getValueFromProductValues($resolvedValues, $channelCode, $localeCode),
                    ];
                } elseif ($axisDepth > $fixedAxisDepth) {
                    $hidden[] = $attribute->code;
                }

                continue;
            }

            $placement = $this->variantStructurePlanner->placementOf($structure, $attribute->code);

            $placementOrder = VariantLevel::tryFrom($placement)?->order() ?? 0;

            if ($placementOrder === $currentOrder) {
                continue;
            }

            if ($placementOrder > $currentOrder) {
                $hidden[] = $attribute->code;

                continue;
            }

            $owner = $ownerByLevel[$placement] ?? null;

            $locks[$attribute->code] = [
                'level'   => $placement,
                'ownerId' => $owner?->id,
                'value'   => $owner ? $attribute->getValueFromProductValues($owner->values ?? [], $channelCode, $localeCode) : null,
            ];
        }

        return [
            'currentLevel' => $currentLevel->value,
            'locks'        => $locks,
            'hidden'       => $hidden,
        ];
    }

    /**
     * Build the blueprint for the Variant Inheritance Editor: axes, tagged family
     * attributes, and the edited node's ancestry chain only — siblings load on
     * demand via {@see variantChildren()}, keeping the payload constant-size. Nodes
     * carry only what they own. Legacy configurables get null and the flat UI.
     *
     * @return array{levels: int, axesByLevel: array<string, array<int, string>>, attributes: array<int, array<string, mixed>>, nodes: array<string, array<string, mixed>>, axisLabels: array<string, array<string, string>>, currentNodeId: int, configurableId: int}|null
     */
    protected function buildVariantTree(Product $product): ?array
    {
        $configurable = $this->resolveConfigurableForVariantTree($product);

        if (! $configurable || ! ($structure = $configurable->variantStructure)) {
            return null;
        }

        $structure->loadMissing(['axes.attribute.translations', 'placements.attribute.translations']);

        $allAxisCodes = $this->variantStructurePlanner->allAxisCodes($structure);

        $attributes = $configurable->attribute_family
            ->customAttributes()
            ->where('attributes.value_per_locale', 0)
            ->where('attributes.value_per_channel', 0)
            ->with(['translations'])
            ->get()
            ->unique('code')
            ->map(function ($attribute) use ($structure, $allAxisCodes) {
                $isAxis = in_array($attribute->code, $allAxisCodes, true);

                return [
                    'code'        => $attribute->code,
                    'attributeId' => $attribute->id,
                    'label'       => $attribute->name ?: $attribute->code,
                    'type'        => $attribute->type,
                    'options'     => null,
                    'isAxis'      => $isAxis,
                    'placement'   => $this->variantStructurePlanner->placementOf($structure, $attribute->code),
                ];
            })
            ->values();

        $nodes = $this->buildVariantNodeAncestry($configurable, $product, $allAxisCodes);

        return [
            'levels'         => (int) $structure->levels,
            'axesByLevel'    => $this->variantStructurePlanner->axisCodesByLevel($structure),
            'attributes'     => $attributes->all(),
            'nodes'          => $nodes,
            'axisLabels'     => $this->variantAxisLabels(array_column($nodes, 'axisFix')),
            'currentNodeId'  => $product->id,
            'configurableId' => $configurable->id,
            'totalVariants'  => $this->countVariantLeaves($configurable, (int) $structure->levels),
        ];
    }

    /**
     * Count the configurable's `simple` leaves — direct children in a 1-level
     * structure, grandchildren through its `variant_group`s in a 2-level one.
     * Inlined into the tree payload so the sidebar does not spend a request
     * fetching a single row just to read its total.
     */
    protected function countVariantLeaves(Product $configurable, int $levels): int
    {
        $leaves = ProductProxy::modelClass()::where('type', ProductType::Simple->value);

        if ($levels === 2) {
            return $leaves->whereIn(
                'parent_id',
                ProductProxy::modelClass()::where('parent_id', $configurable->id)
                    ->where('type', ProductType::VariantGroup->value)
                    ->select('id')
            )->count();
        }

        return $leaves->where('parent_id', $configurable->id)->count();
    }

    /**
     * Resolve only the options used by these nodes. Codes are unique within an axis.
     *
     * @param  iterable<array<string, mixed>>  $axisFixes
     * @return array<string, array<string, string>>
     */
    protected function variantAxisLabels(iterable $axisFixes): array
    {
        $axes = [];
        $codes = [];

        foreach ($axisFixes as $fix) {
            foreach ($fix as $axisCode => $optionCode) {
                if ($optionCode !== null && $optionCode !== '') {
                    $axes[$axisCode] = true;
                    $codes[$optionCode] = true;
                }
            }
        }

        if (empty($codes)) {
            return [];
        }

        $options = AttributeOptionProxy::modelClass()::whereIn('code', array_keys($codes))
            ->whereHas('attribute', fn (Builder $query): Builder => $query->whereIn('code', array_keys($axes)))
            ->with(['attribute:id,code', 'translations'])
            ->get();

        $labels = [];

        foreach ($options as $option) {
            $labels[$option->attribute->code][$option->code] = $option->label;
        }

        return $labels;
    }

    /**
     * Resolve the value of the family's title attribute in the edited scope, or null to show the SKU.
     */
    protected function headerTitle(Product $product): ?string
    {
        $attribute = $product->attribute_family?->titleAttribute;

        if (! $attribute || ! in_array($attribute->type, AttributeFamily::TITLE_ATTRIBUTE_TYPES, true)) {
            return null;
        }

        $values = $product->parent_id ? app(VariantValueResolver::class)->resolve($product) : ($product->values ?? []);

        $title = $attribute->getValueFromProductValues($values, core()->getRequestedChannelCode(), core()->getRequestedLocaleCode());

        return is_string($title) && trim($title) !== '' ? trim($title) : null;
    }

    /**
     * Return the input name of the family's title attribute in the edited scope, so the header can follow edits to it.
     */
    protected function headerTitleField(Product $product): ?string
    {
        $attribute = $product->attribute_family?->titleAttribute;

        if (! $attribute || ! in_array($attribute->type, AttributeFamily::TITLE_ATTRIBUTE_TYPES, true)) {
            return null;
        }

        return AbstractType::PRODUCT_VALUES_KEY.$attribute->getAttributeInputFieldName(core()->getRequestedChannelCode(), core()->getRequestedLocaleCode());
    }

    /**
     * Resolve the image candidates shown beside the product title, most preferred first.
     *
     * @return array{candidates: array<int, array{code: string, url: ?string}>, fallback: ?string}
     */
    protected function headerImage(Product $product): array
    {
        $displayImage = app(DisplayImageResolver::class);

        $channel = core()->getRequestedChannelCode();

        $locale = core()->getRequestedLocaleCode();

        $attributes = $displayImage->attributes($product);

        $candidates = $displayImage->candidates($product, $channel, $locale, $attributes);

        $hasOwnImage = collect($candidates)->contains(fn (array $candidate): bool => $candidate['url'] !== null);

        return [
            'candidates' => $candidates,
            'fallback'   => $hasOwnImage ? null : $displayImage->variantUrl($product, $channel, $locale, $attributes),
        ];
    }

    /**
     * The product's place in its variant hierarchy and how many levels sit at or
     * below it, which the edit page header draws as stacked images.
     *
     * @return array{code: string, layers: int}
     */
    protected function productLevel(Product $product): array
    {
        return match ($product->type) {
            ProductType::Configurable->value => [
                'code'   => 'model',
                'layers' => min(3, 1 + max(1, (int) ($product->variantStructure?->levels ?? 1))),
            ],
            ProductType::VariantGroup->value => ['code' => 'sub-model', 'layers' => 2],
            default                          => ['code' => $product->parent_id ? 'variant' : 'simple', 'layers' => 1],
        };
    }

    /**
     * Resolve the configurable ancestor a variant tree is built from: the product
     * itself when already configurable, otherwise its `configurable` ancestor. The
     * walk is depth-guarded, bounded by the structure's level count.
     */
    protected function resolveConfigurableForVariantTree(Product $product): ?Product
    {
        if ($product->type === ProductType::Configurable->value) {
            return $product;
        }

        if (! in_array($product->type, ProductType::VARIANT_CHILD_VALUES, true)) {
            return null;
        }

        $ancestor = $product->parent;
        $guard = 0;

        while ($ancestor && $ancestor->type !== ProductType::Configurable->value && $guard++ < 10) {
            $ancestor = $ancestor->parent;
        }

        return $ancestor?->type === ProductType::Configurable->value ? $ancestor : null;
    }

    /**
     * Build the ancestry-only `nodes` map for the variant tree: the configurable
     * plus every ancestor between it and `$current`. Siblings and other descendants
     * are never visited, so this runs in O(structure levels) however many variants
     * the configurable owns; the walk is depth-guarded by that same level count.
     *
     * @param  array<int, string>  $allAxisCodes
     * @return array<string, array<string, mixed>>
     */
    protected function buildVariantNodeAncestry(Product $configurable, Product $current, array $allAxisCodes): array
    {
        $chain = [];

        $node = $current;
        $guard = 0;

        while ($node && $guard++ < 10) {
            $chain[] = $node;

            if ($node->id === $configurable->id) {
                break;
            }

            $node = $node->parent;
        }

        $chain = array_reverse($chain);

        $channel = core()->getRequestedChannel();
        $locale = core()->getRequestedLocale();
        $chainIds = array_map(fn (Product $n): int => $n->id, $chain);

        $scoresByProduct = ($channel && $locale)
            ? DB::table('product_completeness')
                ->whereIn('product_id', $chainIds)
                ->where('channel_id', $channel->id)
                ->where('locale_id', $locale->id)
                ->pluck('score', 'product_id')
            : collect();

        $groupIds = array_values(array_filter(array_map(
            fn (Product $n): ?int => $n->type === ProductType::VariantGroup->value ? $n->id : null,
            $chain
        )));

        $leafTotals = ! empty($groupIds)
            ? ProductProxy::modelClass()::whereIn('parent_id', $groupIds)
                ->selectRaw('parent_id, count(*) as aggregate')
                ->groupBy('parent_id')
                ->pluck('aggregate', 'parent_id')
            : collect();

        $leafComplete = (! empty($groupIds) && $channel && $locale)
            ? DB::table('products as p')
                ->join('product_completeness as pc', 'pc.product_id', '=', 'p.id')
                ->whereIn('p.parent_id', $groupIds)
                ->where('pc.channel_id', $channel->id)
                ->where('pc.locale_id', $locale->id)
                ->where('pc.score', 100)
                ->select('p.parent_id')
                ->selectRaw('count(*) as aggregate')
                ->groupBy('p.parent_id')
                ->pluck('aggregate', 'p.parent_id')
            : collect();

        $displayImage = app(DisplayImageResolver::class);
        $imageAttributes = $displayImage->attributes($configurable);
        $channelCode = $channel?->code ?? core()->getRequestedChannelCode();
        $localeCode = $locale?->code ?? core()->getRequestedLocaleCode();

        $nodes = [];
        $parentId = null;

        foreach ($chain as $ancestor) {
            $owned = $ancestor->values['common'] ?? [];

            $image = $displayImage->url($ancestor, $channelCode, $localeCode, $imageAttributes);

            $isGroup = $ancestor->type === ProductType::VariantGroup->value;

            $nodes[(string) $ancestor->id] = [
                'id'              => $ancestor->id,
                'role'            => $ancestor->type,
                'parentId'        => $parentId,
                'axisFix'         => array_intersect_key($owned, array_flip($allAxisCodes)),
                'owned'           => $owned,
                'sku'             => $ancestor->sku,
                'image'           => $image,
                'completeness'    => $isGroup ? null : (isset($scoresByProduct[$ancestor->id]) ? (int) $scoresByProduct[$ancestor->id] : null),
                'variantTotal'    => $isGroup ? (int) ($leafTotals[$ancestor->id] ?? 0) : null,
                'variantComplete' => $isGroup ? (int) ($leafComplete[$ancestor->id] ?? 0) : null,
            ];

            $parentId = $ancestor->id;
        }

        return $nodes;
    }

    /**
     * Resolve linked product SKUs to normalized (image-ready) payloads for the edit view.
     */
    protected function normalizeLinkedProducts(array $skus): array
    {
        if (empty($skus)) {
            return [];
        }

        $products = $this->productRepository->with(['attribute_family'])->findWhereIn('sku', $skus);

        /**
         * Image attributes are resolved once per attribute family (not once
         * per product row) to avoid an N+1 query for every linked product.
         */
        $imageAttributesByFamily = [];

        return $products
            ->map(function ($item) use (&$imageAttributesByFamily) {
                $familyId = $item->attribute_family_id;

                $imageAttributesByFamily[$familyId] ??= $item->attribute_family
                    ? $item->attribute_family->customAttributes()->where('type', 'image')->get()
                    : collect();

                return $item->normalizeWithImage(imageAttributes: $imageAttributesByFamily[$familyId]);
            })
            ->values()
            ->all();
    }

    /**
     * Update the specified resource in storage.
     */
    /**
     * Report the required attributes a save left empty.
     *
     * The group each field belongs to travels with the error: the editor loads
     * groups on demand, so the field may not be on the page yet and the client
     * has to fetch its group before it can show it.
     *
     * @param  array<string, array{code: string, name: string, group_id: int}>  $missing
     */
    private function missingRequiredResponse(array $missing): RedirectResponse|JsonResponse
    {
        $errors = [];

        $groups = [];

        foreach ($missing as $field => $attribute) {
            $errors[$field] = trans('validation.required', ['attribute' => $attribute['name']]);

            $groups[$field] = $attribute['group_id'];
        }

        if (request()->expectsJson()) {
            return new JsonResponse([
                'message'     => reset($errors),
                'errors'      => $errors,
                'errorGroups' => $groups,
            ], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        return back()->withInput()->withErrors($errors);
    }

    /**
     * The axis values a node fixes at its own level, keyed by attribute code — the
     * tuple a sibling repeats for the combination to be a duplicate. An axis from
     * another level must never enter it: comparing on one narrows the match to rows
     * that leave it unset. Structureless products compare on every super attribute.
     *
     * @param  array<string, mixed>  $submittedCommon
     * @return array<string, mixed>
     */
    protected function ownLevelAxisValues(?Product $product, array $submittedCommon): array
    {
        if (! $product) {
            return [];
        }

        $structure = $this->variantStructurePlanner->structureFor($product);

        $codes = $structure
            ? array_filter(
                $this->variantStructurePlanner->allAxisCodes($structure),
                fn (string $code): bool => $this->variantStructurePlanner->ownsAtOwnLevel($product, $code)
            )
            : collect($product->parent?->super_attributes ?? [])->pluck('code')->all();

        $values = [];

        foreach ($codes as $code) {
            $values[$code] = $submittedCommon[$code] ?? null;
        }

        return $values;
    }

    /**
     * Render an axis tuple as readable "label: value" pairs for a flash
     * message, preferring each axis attribute's translated label over its code.
     *
     * @param  array<string, mixed>  $axisValues
     */
    protected function describeAxisValues(Product $product, array $axisValues): string
    {
        $structure = $this->variantStructurePlanner->structureFor($product);

        $attributes = $structure
            ? $structure->axes->map(fn ($axis) => $axis->attribute)->filter()
            : collect($product->parent?->super_attributes ?? []);

        $labels = $attributes
            ->mapWithKeys(fn ($attribute): array => [$attribute->code => $attribute->name ?: $attribute->code])
            ->all();

        $pairs = [];

        foreach ($axisValues as $code => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $pairs[] = ($labels[$code] ?? $code).': '.(is_array($value) ? implode(', ', $value) : (string) $value);
        }

        return implode(', ', $pairs);
    }

    public function update(ProductForm $request, int $id): RedirectResponse|JsonResponse
    {
        Event::dispatch('catalog.product.update.before', $id);

        $data = $request->all();

        $product = $this->productRepository->find($id);

        $configurableValues = $this->ownLevelAxisValues($product, $data['values']['common'] ?? []);

        if (! empty($configurableValues) && $product->parent_id) {
            $isUnique = $this->productRepository->isUniqueVariantForProduct(
                productId: $product->parent_id,
                configAttributes: $configurableValues,
                variantId: $id
            );

            if (! $isUnique) {
                $messageKey = $product->type === ProductType::VariantGroup->value
                    ? 'admin::app.catalog.products.edit.types.configurable.variant-group-combination-exists'
                    : 'admin::app.catalog.products.edit.types.configurable.variant-combination-exists';

                session()->flash('warning', trans($messageKey, [
                    'values' => $this->describeAxisValues($product, $configurableValues),
                ]));

                return back()->withInput();
            }
        }

        $missingRequired = $this->requiredAttributesValidator->missing(
            $product,
            $data[AbstractType::PRODUCT_VALUES_KEY] ?? [],
            core()->getRequestedChannelCode(),
            core()->getRequestedLocaleCode()
        );

        if ($missingRequired !== []) {
            return $this->missingRequiredResponse($missingRequired);
        }

        try {
            $this->valuesValidator->validate(data: $data[AbstractType::PRODUCT_VALUES_KEY] ?? [], productId: $id);
        } catch (ValidationException $e) {
            $messages = [];

            foreach ($e->validator->errors()->messages() as $key => $message) {
                $messageKey = str_replace('.', '][', $key);

                $messageKey = AbstractType::PRODUCT_VALUES_KEY.'['.$messageKey.']';

                $messages[$messageKey] = $message;
            }

            $e = $e::withMessages($messages);

            Log::debug($e);

            session()->flash('error', trans('admin::app.catalog.products.update-failure'));

            throw $e;
        }

        try {
            $product = $this->productRepository->update($data, $id);
        } catch (ValidationException $e) {
            $errors = $e->errors();
            $firstMessage = ! empty($errors) ? (array_values($errors)[0][0] ?? $e->getMessage()) : $e->getMessage();

            session()->flash('error', $firstMessage);

            return back()->withInput();
        }

        if ($product->wasDirtyOnUpdate) {
            Event::dispatch('catalog.product.update.after', $product);

            ProductCompletenessJob::dispatch([$id]);
        }

        session()->flash('success', trans('admin::app.catalog.products.update-success'));

        return redirect()->route('admin.catalog.products.edit', array_filter([
            'id'      => $id,
            'channel' => core()->getRequestedChannelCode(),
            'locale'  => core()->getRequestedLocaleCode(),
            'group'   => $request->input('group'),
        ]));
    }

    /**
     * Copy a given Product.
     */
    public function copy(int $id): JsonResponse
    {
        try {
            $product = $this->productRepository->copy($id);
        } catch (\Exception $e) {
            return new JsonResponse([
                'message' => $e->getMessage(),
            ], JsonResponse::HTTP_BAD_REQUEST);
        }

        session()->flash('success', trans('admin::app.catalog.products.product-copied'));

        return new JsonResponse([
            'redirect_url' => route('admin.catalog.products.edit', array_filter([
                'id'      => $product->id,
                'channel' => core()->getRequestedChannelCode(false),
                'locale'  => core()->getRequestedLocaleCode('locale', false),
            ])),
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(int $id): JsonResponse
    {
        if (! $this->productRepository->find($id)) {
            return new JsonResponse([
                'message' => trans('admin::app.catalog.products.not-found'),
            ], JsonResponse::HTTP_NOT_FOUND);
        }

        try {
            Event::dispatch('catalog.product.delete.before', $id);

            $this->productRepository->delete($id);

            Event::dispatch('catalog.product.delete.after', $id);

            return new JsonResponse([
                'message' => trans('admin::app.catalog.products.delete-success'),
            ]);
        } catch (\Exception $e) {
            report($e);
        }

        return new JsonResponse([
            'message' => trans('admin::app.catalog.products.delete-failed'),
        ], JsonResponse::HTTP_INTERNAL_SERVER_ERROR);
    }

    /**
     * Mass delete the products.
     */
    public function massDestroy(SelectableMassDestroyRequest $massDestroyRequest): JsonResponse
    {
        if ($massDestroyRequest->selectsAllMatching()) {
            ProcessMassActionSelection::queue(
                ProductDataGrid::class,
                $massDestroyRequest->selectionParams(),
                MassDeleteProducts::class,
                [],
                auth()->guard('admin')->id(),
                'admin::app.catalog.products.index.datagrid.select-all.delete',
            );

            return new JsonResponse([
                'message' => trans('admin::app.catalog.products.index.datagrid.select-all.delete.queued'),
            ]);
        }

        $productIds = $massDestroyRequest->input('indices');

        if (count($productIds) > (int) config('products.mass_action_async_threshold')) {
            MassDeleteProducts::dispatch($productIds);

            return new JsonResponse([
                'message' => trans('admin::app.catalog.products.index.datagrid.mass-delete-queued'),
            ]);
        }

        try {
            $this->productRepository->massDelete($productIds);

            return new JsonResponse([
                'message' => trans('admin::app.catalog.products.index.datagrid.mass-delete-success'),
            ]);
        } catch (\Exception $e) {
            return new JsonResponse([
                'message' => $e->getMessage(),
            ], JsonResponse::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Mass update the products.
     */
    public function massUpdate(SelectableMassUpdateRequest $massUpdateRequest): JsonResponse
    {
        $status = (bool) $massUpdateRequest->input('value');

        if ($massUpdateRequest->selectsAllMatching()) {
            ProcessMassActionSelection::queue(
                ProductDataGrid::class,
                $massUpdateRequest->selectionParams(),
                MassUpdateProductsStatus::class,
                [$status],
                auth()->guard('admin')->id(),
                'admin::app.catalog.products.index.datagrid.select-all.update-status',
            );

            return new JsonResponse([
                'message' => trans('admin::app.catalog.products.index.datagrid.select-all.update-status.queued'),
            ], JsonResponse::HTTP_OK);
        }

        $productIds = $massUpdateRequest->input('indices');

        if (count($productIds) > (int) config('products.mass_action_async_threshold')) {
            MassUpdateProductsStatus::dispatch($productIds, $status);

            return new JsonResponse([
                'message' => trans('admin::app.catalog.products.index.datagrid.mass-update-queued'),
            ], JsonResponse::HTTP_OK);
        }

        $this->productRepository->massUpdateStatus($productIds, $status);

        return new JsonResponse([
            'message' => trans('admin::app.catalog.products.index.datagrid.mass-update-success'),
        ], JsonResponse::HTTP_OK);
    }

    /**
     * To be manually invoked when data is seeded into products.
     */
    public function sync(): RedirectResponse
    {
        Event::dispatch('products.datagrid.sync', true);

        return redirect()->route('admin.catalog.products.index');
    }

    /**
     * Result of search product.
     *
     * Accepts `ids` so a caller that already made its selection elsewhere — the
     * association picker resolves rows chosen in the product grid — can hydrate
     * them all in one request instead of one lookup per product.
     */
    public function search(): JsonResponse
    {
        $results = [];

        $ids = array_filter((array) request('ids', []), 'is_numeric');

        request()->query->add([
            'status'               => null,
            'visible_individually' => null,
            'name'                 => request('query'),
            'sort'                 => 'created_at',
            'order'                => 'desc',
            'skipSku'              => request('skipSku'),
            'ids'                  => $ids,
            'limit'                => $ids === [] ? request('limit') : count($ids),
        ]);

        $products = $this->productRepository->searchFromDatabase();

        foreach ($products as $product) {
            $results[] = $product->normalizeWithImage();
        }

        $products->setCollection(collect($results));

        return response()->json($products);
    }

    public function filterableAttributes(): JsonResponse
    {
        if (! bouncer()->hasPermission('catalog.products')) {
            abort(403, trans('admin::app.common.unauthorized'));
        }

        $query = $this->attributeRepository->getModel()->newQuery()
            ->where('is_filterable', true)
            ->with('translations');

        $search = trim((string) request('query', ''));

        if ($search !== '') {
            $terms = array_unique([$search, Str::singular($search), Str::plural($search)]);

            $query->where(function ($builder) use ($terms) {
                foreach ($terms as $term) {
                    $builder->orWhereTranslationLike('name', '%'.$term.'%')
                        ->orWhere('code', 'LIKE', '%'.$term.'%');
                }
            });
        }

        $page = max(1, (int) request('page', 1));

        $paginator = $query->orderBy('id')->paginate(20, ['*'], 'page', $page);

        $options = $paginator->getCollection()->map(function ($attribute) {
            $column = $this->buildColumnDefinition($attribute);

            unset($column['closure']);

            $column['visible'] = false;

            return $column;
        })->values();

        if ($paginator->currentPage() === 1) {
            $options = collect(ProductPropertyFilters::pickerOptions($search))->concat($options)->values();
        }

        return new JsonResponse([
            'options'  => $options,
            'page'     => $paginator->currentPage(),
            'lastPage' => $paginator->lastPage(),
        ]);
    }

    /**
     * Check variant configurable attributes uniqueness
     */
    public function checkVariantUniqueness(CheckVariantUniquenessForm $request): JsonResponse
    {
        $data = $request->validated();

        $isUnique = $this->productRepository->isUniqueVariantForProduct(
            $data['parentId'],
            $data['variantAttributes'],
            $data['sku'] ?? null,
            $data['variantId'] ?? null
        );

        if (! $isUnique) {
            return new JsonResponse([
                'errors' => [
                    'message' => trans('admin::app.catalog.products.edit.types.configurable.variant-exists'),
                ],
            ]);
        }

        return new JsonResponse([]);
    }

    public function getLocale(): JsonResponse
    {
        $channel = $this->channelRepository->findOneByField('code', request()->channel);

        if (! $channel) {
            return new JsonResponse([
                'locales' => [],
            ]);
        }

        $locales = $channel->locales()->get();

        $options = [];

        foreach ($locales as $locale) {
            $options[] = [
                'id'    => $locale->code,
                'label' => $locale->name,
            ];
        }

        return new JsonResponse([
            'locales' => $options,
        ]);
    }

    public function getAttribute(ProductAttributeForm $request): JsonResponse
    {
        $product = $this->productRepository->findOrFail((int) $request->validated('productId'));

        $sourceValues = ProductValueMapperFacade::getScopedFields(
            $product->toArray(),
            core()->getRequestedChannelCode(),
            core()->getRequestedLocaleCode()
        );

        $attributeOptions = [];
        $values = [];

        foreach ($product->getEditableAttributes()->where('ai_translate', 1) as $attribute) {
            if (! $attribute->isLocaleBasedAttribute()) {
                continue;
            }

            $sourceValue = $sourceValues[$attribute->code] ?? null;

            if (! is_scalar($sourceValue) || trim((string) $sourceValue) === '') {
                continue;
            }

            $attributeOptions[] = [
                'id'    => $attribute->code,
                'label' => $attribute->name,
            ];

            $values[$attribute->code] = $sourceValue;
        }

        return new JsonResponse([
            'attributes' => $attributeOptions,
            'values'     => $values,
        ]);
    }
}
