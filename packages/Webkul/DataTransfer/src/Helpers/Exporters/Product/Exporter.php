<?php

namespace Webkul\DataTransfer\Helpers\Exporters\Product;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use Webkul\Attribute\Contracts\Attribute as AttributeContract;
use Webkul\Attribute\Contracts\DerivedValueResolver;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Attribute\Rules\AttributeTypes;
use Webkul\Attribute\Support\ProductContext;
use Webkul\Core\Repositories\ChannelRepository;
use Webkul\DataTransfer\Contracts\JobTrackBatch as JobTrackBatchContract;
use Webkul\DataTransfer\Enums\ProductExportScope;
use Webkul\DataTransfer\Enums\ProductFilter;
use Webkul\DataTransfer\Enums\TimeCondition;
use Webkul\DataTransfer\Helpers\Export;
use Webkul\DataTransfer\Helpers\Exporters\AbstractExporter;
use Webkul\DataTransfer\Helpers\Formatters\EscapeFormulaOperators;
use Webkul\DataTransfer\Helpers\Formatters\ScopeFilterValue;
use Webkul\DataTransfer\Helpers\Sources\Export\ProductCursor;
use Webkul\DataTransfer\Helpers\Sources\Export\ProductSource;
use Webkul\DataTransfer\Jobs\Export\File\FlatItemBuffer as FileExportFileBuffer;
use Webkul\DataTransfer\Models\JobTrack;
use Webkul\DataTransfer\Repositories\JobTrackBatchRepository;
use Webkul\Measurement\Helpers\MeasurementHelper;
use Webkul\Product\Contracts\TemplateRenderer;
use Webkul\Product\Contracts\VariantValueResolver;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Repositories\ProductRepository;
use Webkul\Product\Templates\Results\RenderResult;

class Exporter extends AbstractExporter
{
    private const int ATTRIBUTE_LOOKUP_CHUNK_SIZE = 1000;

    /**
     * Static cache for channels/locales/currencies/attributes.
     * Shared across the ExportBatch jobs of one export within the same worker process,
     * avoiding redundant DB queries on every batch.
     */
    protected static ?array $staticInitCache = null;

    protected static ?string $staticInitCacheJobId = null;

    /**
     * @var array
     */
    protected $channelsAndLocales = [];

    /**
     * @var array
     */
    protected $currencies = [];

    /**
     * Currency codes keyed by channel code.
     *
     * @var array
     */
    protected $channelCurrencies = [];

    /**
     * @var array
     */
    protected $attributes = [];

    /**
     * Lightweight per-attribute metadata (code + type, with a model reference kept for the rare
     * label/date formatting paths). Precomputed once per worker so the innermost export loop in
     * setAttributesValues() reads plain array keys instead of triggering Astrotomic Translatable's
     * getAttribute(), which calls config() on every property read (~110µs each, tens of millions of
     * times on a large catalog — the original cause of multi-minute, effectively hung exports).
     *
     * @var array<int, array{code: string, type: string, attribute: mixed}>
     */
    protected array $attributeMeta = [];

    /**
     * Resolved once per exporter instance rather than per exported row.
     */
    protected ?MeasurementHelper $measurementHelper = null;

    /**
     * Whether unit columns hold symbols instead of names, read once per exporter instance.
     */
    protected ?bool $displayUnitSymbol = null;

    /**
     * Attribute codes selected in the export profile. When empty every
     * attribute value is exported.
     *
     * @var array
     */
    protected $selectedAttributeCodes = [];

    /**
     * Memoized `optionCode => [locale => label]` maps keyed by attribute code, used when the
     * "use labels" output option is enabled.
     *
     * @var array
     */
    protected $optionLabelMaps = [];

    protected ?VariantValueResolver $variantValueResolver = null;

    protected array $templateAttributes = [];

    protected ?TemplateRenderer $templateRenderer = null;

    protected array $templateProblems = [];

    protected ?DerivedValueResolver $derivedValueResolver = null;

    /**
     * Create a new instance.
     */
    public function __construct(
        protected JobTrackBatchRepository $exportBatchRepository,
        protected FileExportFileBuffer $exportFileBuffer,
        protected ChannelRepository $channelRepository,
        protected AttributeRepository $attributeRepository,
        protected ProductSource $productSource,
    ) {
        parent::__construct($exportBatchRepository, $exportFileBuffer);
    }

    protected function variantValueResolver(): VariantValueResolver
    {
        return $this->variantValueResolver ??= app(VariantValueResolver::class);
    }

    /**
     * Get the template renderer instance.
     */
    protected function templateRenderer(): TemplateRenderer
    {
        return $this->templateRenderer ??= app(TemplateRenderer::class);
    }

    /**
     * Initializes the channels and locales for the export process.
     * Uses a static in-process cache so that the DB queries run only once
     * per export, while the next export reloads them and sees attribute changes.
     */
    public function initilize(): void
    {
        if (self::$staticInitCacheJobId !== (string) $this->export?->id) {
            self::$staticInitCache = null;
            self::$staticInitCacheJobId = (string) $this->export?->id;
        }

        if (self::$staticInitCache === null) {
            $channels = $this->channelRepository->with(['locales', 'currencies'])->all();
            $channelsAndLocales = [];
            $channelCurrencies = [];
            $currencies = [];

            foreach ($channels as $channel) {
                $channelCurrencyCodes = $channel->currencies->pluck('code')->toArray();

                $currencies = array_unique(array_merge($currencies, $channelCurrencyCodes));
                $channelsAndLocales[$channel->code] = $channel->locales->pluck('code')->toArray();
                $channelCurrencies[$channel->code] = $channelCurrencyCodes;
            }

            $attributes = $this->attributeRepository->all();

            self::$staticInitCache = [
                'channelsAndLocales' => $channelsAndLocales,
                'channelCurrencies'  => $channelCurrencies,
                'currencies'         => array_values($currencies),
                'attributes'         => $attributes,
                'attributeMeta'      => $this->buildAttributeMeta($attributes),
                'templateAttributes' => $this->buildTemplateAttributes($attributes),
            ];
        }

        $this->channelsAndLocales = self::$staticInitCache['channelsAndLocales'];
        $this->channelCurrencies = self::$staticInitCache['channelCurrencies'];
        $this->currencies = self::$staticInitCache['currencies'];
        $this->attributes = self::$staticInitCache['attributes'];
        $this->attributeMeta = self::$staticInitCache['attributeMeta'];
        $this->templateAttributes = self::$staticInitCache['templateAttributes'];

        $this->applyScopeFilters();
    }

    /**
     * Key the attributes that can hold a template by their code.
     */
    protected function buildTemplateAttributes(iterable $attributes): array
    {
        return collect($attributes)
            ->filter(fn (AttributeContract $attribute): bool => $attribute->canHoldTemplate())
            ->keyBy('code')
            ->all();
    }

    /**
     * Determine if the export job renders templates instead of exporting their source.
     */
    protected function shouldRenderTemplates(): bool
    {
        return (string) ($this->getFilters()['render_templates'] ?? '0') === '1';
    }

    /**
     * Replace the exported template sources with their rendered output and collect their render problems for the batch log.
     */
    protected function renderTemplateValues(array $fields, array $values, string $sku, string $channel, string $locale): array
    {
        foreach ($this->templateAttributes as $code => $attribute) {
            $source = $fields[$code] ?? null;

            if (! is_string($source) || ! str_contains($source, '{{') || ! $this->isAttributeValueExported($code)) {
                continue;
            }

            $result = $this->templateRenderer()->render($source, $attribute, $values, $channel, $locale);

            $this->collectTemplateProblems($result, $code, $sku, $channel, $locale);

            $fields[$code] = $result->output;
        }

        return $fields;
    }

    private function collectTemplateProblems(RenderResult $result, string $code, string $sku, string $channel, string $locale): void
    {
        foreach (['error' => $result->errorMessages(), 'warning' => $result->warningMessages()] as $level => $messages) {
            foreach ($messages as $message) {
                $this->templateProblems[$level][$code][$message] ??= [
                    'attribute'      => $code,
                    'count'          => 0,
                    'sample_sku'     => $sku,
                    'sample_channel' => $channel,
                    'sample_locale'  => $locale,
                ];

                $this->templateProblems[$level][$code][$message]['count']++;
            }
        }
    }

    private function logTemplateProblems(): void
    {
        foreach ($this->templateProblems as $level => $attributes) {
            foreach ($attributes as $messages) {
                foreach ($messages as $message => $context) {
                    $this->jobLogger?->log($level, (string) $message, $context);
                }
            }
        }

        $this->templateProblems = [];
    }

    protected function buildAttributeMeta($attributes): array
    {
        $meta = [];

        foreach ($attributes as $attribute) {
            $meta[] = [
                'code'      => $attribute->code,
                'type'      => $attribute->type,
                'attribute' => $attribute,
            ];
        }

        return $meta;
    }

    protected function applyScopeFilters(): void
    {
        $filters = $this->getFilters();

        $this->applyChannelScope(ScopeFilterValue::toCodes($filters[ProductExportScope::CHANNELS->value] ?? null));
        $this->applyLocaleScope(ScopeFilterValue::toCodes($filters[ProductExportScope::LOCALES->value] ?? null));
        $this->applyCurrencyScope(ScopeFilterValue::toCodes($filters[ProductExportScope::CURRENCIES->value] ?? null));
        $this->applyAttributeScope(ScopeFilterValue::toCodes($filters[ProductExportScope::ATTRIBUTES->value] ?? null));
    }

    protected function applyChannelScope(array $selectedChannels): void
    {
        if ($selectedChannels === []) {
            return;
        }

        $this->channelsAndLocales = array_intersect_key(
            $this->channelsAndLocales,
            array_flip($selectedChannels)
        );

        $this->currencies = $this->currenciesForChannels($selectedChannels);
    }

    protected function applyLocaleScope(array $selectedLocales): void
    {
        if ($selectedLocales === []) {
            return;
        }

        foreach ($this->channelsAndLocales as $channel => $locales) {
            $this->channelsAndLocales[$channel] = array_values(array_intersect($locales, $selectedLocales));
        }
    }

    protected function applyCurrencyScope(array $selectedCurrencies): void
    {
        if ($selectedCurrencies === []) {
            return;
        }

        $this->currencies = array_values(array_intersect($this->currencies, $selectedCurrencies));
    }

    protected function applyAttributeScope(array $selectedAttributes): void
    {
        $this->selectedAttributeCodes = $selectedAttributes;
    }

    protected function isAttributeValueExported(string $code): bool
    {
        return $this->selectedAttributeCodes === []
            || in_array($code, $this->selectedAttributeCodes, true);
    }

    protected function currenciesForChannels(array $channelCodes): array
    {
        $currencies = [];

        foreach ($channelCodes as $channelCode) {
            $currencies = array_merge($currencies, $this->channelCurrencies[$channelCode] ?? []);
        }

        return array_values(array_unique($currencies));
    }

    protected function assertExportIsFeasible($results): void
    {
        $productCount = method_exists($results, 'count') ? (int) $results->count() : 0;

        if ($productCount <= 0) {
            return;
        }

        $rows = $productCount * max(1, $this->countChannelLocalePairs());

        $this->guardAgainstOversizedExport($rows, $this->countExportedColumns());
    }

    /**
     * Count fixed, association, and expanded attribute columns for the disk-budget estimate.
     *
     * A profile that selects attributes writes only those columns, so charging it for every
     * attribute in the catalogue would reject exports that comfortably fit. The codes are read
     * from the filters rather than from $selectedAttributeCodes because the guard runs during
     * initializeBatches(), before initilize() has applied the scope filters.
     */
    protected function countExportedColumns(): int
    {
        $filters = $this->getFilters();
        $selected = ScopeFilterValue::toCodes(
            $filters[ProductExportScope::ATTRIBUTES->value] ?? null
        );
        $columns = count($this->getBaseFields());

        if ((bool) ($filters['with_associations'] ?? false)) {
            $columns += count($this->getAssociationColumns());
        }

        $currencyCount = null;

        $query = $this->attributeRepository->getModel()->newQuery()
            ->select('type')
            ->selectRaw('COUNT(*) as aggregate')
            ->whereNotIn('code', ['sku', 'status'])
            ->groupBy('type');

        foreach (array_chunk($selected, self::ATTRIBUTE_LOOKUP_CHUNK_SIZE) ?: [[]] as $codes) {
            $attributeQuery = clone $query;

            if ($codes !== []) {
                $attributeQuery->whereIn('code', $codes);
            }

            foreach ($attributeQuery->toBase()->pluck('aggregate', 'type') as $type => $count) {
                $columns += (int) $count * match ($type) {
                    Attribute::MEASUREMENT_FIELD_TYPE          => 2,
                    AttributeTypes::PRICE_ATTRIBUTE_TYPE       => $currencyCount ??= $this->countExportedCurrencies(),
                    default                                    => 1,
                };
            }
        }

        return $columns;
    }

    /**
     * Count unique currencies within the export profile's channel and currency scopes.
     */
    protected function countExportedCurrencies(): int
    {
        $filters = $this->getFilters();
        $channelCodes = ScopeFilterValue::toCodes($filters[ProductExportScope::CHANNELS->value] ?? null);
        $currencyCodes = ScopeFilterValue::toCodes($filters[ProductExportScope::CURRENCIES->value] ?? null);
        $currencies = [];

        foreach ($this->channelRepository->with(['currencies'])->all() as $channel) {
            if ($channelCodes !== [] && ! in_array($channel->code, $channelCodes, true)) {
                continue;
            }

            $currencies = array_merge($currencies, $channel->currencies->pluck('code')->all());
        }

        if ($currencyCodes !== []) {
            $currencies = array_intersect($currencies, $currencyCodes);
        }

        return count(array_unique($currencies));
    }

    protected function countChannelLocalePairs(): int
    {
        $filters = $this->getFilters();
        $channelCodes = ScopeFilterValue::toCodes($filters[ProductExportScope::CHANNELS->value] ?? null);
        $localeCodes = ScopeFilterValue::toCodes($filters[ProductExportScope::LOCALES->value] ?? null);

        $pairs = 0;

        foreach ($this->channelRepository->with(['locales'])->all() as $channel) {
            if ($channelCodes !== [] && ! in_array($channel->code, $channelCodes, true)) {
                continue;
            }

            foreach ($channel->locales as $locale) {
                if ($localeCodes !== [] && ! in_array($locale->code, $localeCodes, true)) {
                    continue;
                }

                $pairs++;
            }
        }

        return $pairs;
    }

    /**
     * Start the import process
     */
    public function exportBatch(JobTrackBatchContract $batch, $filePath): bool
    {
        Event::dispatch('data_transfer.exports.batch.export.before', $batch);

        $this->initilize();

        $this->prepareProducts($batch, $filePath);

        $this->updateBatchState($batch->id, Export::STATE_PROCESSED);

        Event::dispatch('data_transfer.exports.batch.export.after', $batch);

        return true;
    }

    /**
     * {@inheritdoc}
     */
    protected function getResults(): \Webkul\DataTransfer\Helpers\Sources\Export\Elastic\ProductCursor|ProductCursor
    {
        $filters = $this->getFilters();

        $filters[ProductFilter::UPDATED_AFTER->value] = $this->resolveUpdatedAfter($filters);
        $filters[ProductFilter::UPDATED_BEFORE->value] = $this->resolveUpdatedBefore($filters);

        $requestParam['filters'] = $filters;

        return $this->productSource->getResults($requestParam, $this->source, self::BATCH_SIZE);
    }

    protected function resolveUpdatedAfter(array $filters): ?string
    {
        $condition = $filters[ProductFilter::TIME_CONDITION->value] ?? null;

        $date = match ($condition) {
            TimeCondition::LAST_N_DAYS->value       => $this->daysAgo($filters[ProductFilter::TIME_VALUE->value] ?? null),
            TimeCondition::SINCE_LAST_EXPORT->value => $this->lastExportCompletedAt(),
            TimeCondition::BETWEEN_DATES->value     => $this->parseDate($filters[ProductFilter::TIME_DATE->value] ?? null)?->startOfDay(),
            default                                 => null,
        };

        return $date?->toDateTimeString();
    }

    protected function resolveUpdatedBefore(array $filters): ?string
    {
        $condition = $filters[ProductFilter::TIME_CONDITION->value] ?? null;

        $date = match ($condition) {
            TimeCondition::BETWEEN_DATES->value => $this->parseDate($filters[ProductFilter::TIME_DATE_END->value] ?? null)?->endOfDay(),
            default                             => null,
        };

        return $date?->toDateTimeString();
    }

    protected function daysAgo(mixed $days): ?Carbon
    {
        $days = (int) $days;

        return $days > 0 ? now()->subDays($days) : null;
    }

    protected function parseDate(mixed $date): ?Carbon
    {
        if (empty($date)) {
            return null;
        }

        try {
            return Date::parse($date);
        } catch (\Throwable) {
            return null;
        }
    }

    protected function lastExportCompletedAt(): ?Carbon
    {
        $jobInstanceId = $this->export->jobInstance?->id;

        if (! $jobInstanceId) {
            return null;
        }

        $completedAt = JobTrack::query()
            ->where('job_instances_id', $jobInstanceId)
            ->where('state', Export::STATE_COMPLETED)
            ->where('id', '!=', $this->export->id)
            ->whereNotNull('completed_at')
            ->latest('completed_at')
            ->value('completed_at');

        return $completedAt ? Date::parse($completedAt) : null;
    }

    protected function getItemsFromIds(array $ids)
    {
        if ($ids === []) {
            return [];
        }

        if (! $this->source) {
            $this->source = resolve(ProductRepository::class);
        }

        return $this->source
            ->with([
                'super_attributes:id,code',
                'parent:id,sku',
                'attribute_family:id,code',
                'variantStructure:id,code',
            ])
            ->whereIn('id', $ids)
            ->get();
    }

    /**
     * Build the fixed product fields in their exported order.
     */
    protected function getBaseFields(array $rowData = []): array
    {
        return [
            'channel'                 => null,
            'locale'                  => null,
            'sku'                     => $rowData['sku'] ?? null,
            'status'                  => ($rowData['status'] ?? false) ? 'true' : 'false',
            'type'                    => $rowData['type'] ?? null,
            'parent'                  => $rowData['parent'] ?? null,
            'attribute_family'        => $rowData['attribute_family']['code'] ?? null,
            'variant_structure'       => $rowData['variant_structure'] ?? null,
            'configurable_attributes' => $rowData === [] ? null : $this->getSuperAttributes($rowData),
            'categories'              => $rowData === [] ? null : $this->getCategories($rowData),
        ];
    }

    /**
     * List the optional association columns in their exported order.
     */
    protected function getAssociationColumns(): array
    {
        return ['up_sells', 'cross_sells', 'related_products'];
    }

    /**
     * Prepare products from current batch
     *
     * Legacy `up_sells`/`cross_sells`/`related_products` SKU-list columns stay opt-in (default off);
     * the dedicated association export job is the rich, row-per-link alternative. Row data is built
     * from model properties rather than `toArray()`, which triggers Astrotomic Translatable's
     * `getTranslation()` for every configured locale (~8ms/product).
     */
    public function prepareProducts(JobTrackBatchContract $batch, $filePath): void
    {
        $flatIds = array_column($batch->data, 'id');

        $productsByIds = $this->getItemsFromIds($flatIds);

        $mergedValuesById = $this->variantValueResolver()->resolveBatch(
            $productsByIds->map(fn ($product): array => [
                'id'        => $product->id,
                'parent_id' => $product->parent_id,
                'values'    => $product->values,
            ])
        );

        $withAssociations = (bool) ($this->getFilters()['with_associations'] ?? false);
        $renderTemplates = $this->shouldRenderTemplates();

        $this->prepareDerivedValues($productsByIds, $mergedValuesById);

        foreach ($productsByIds as $product) {
            $productValues = $mergedValuesById[$product->id] ?? ($product->values ?? []);

            $rowData = [
                'type'              => $product->type,
                'sku'               => $product->sku,
                'status'            => $product->status,
                'parent'            => $product->parent?->sku,
                'variant_structure' => $product->type === ProductType::Configurable->value
                    ? $product->variantStructure?->code
                    : null,
                'super_attributes' => $product->type === ProductType::Configurable->value
                    ? $product->super_attributes->toArray()
                    : [],
                'attribute_family' => ['code' => $product->attribute_family?->code],
                'values'           => $productValues,
            ];

            $baseFields = $this->getBaseFields($rowData);
            $associationFields = [];

            if ($withAssociations) {
                foreach ($this->getAssociationColumns() as $column) {
                    $associationFields[$column] = $this->getAssociations($rowData, $column);
                }
            }

            $commonFields = $this->getCommonFields($rowData);
            unset($commonFields['sku']);

            $derivedValues = $this->derivedValuesForProduct($rowData, $productValues);

            foreach ($this->channelsAndLocales as $channel => $locales) {
                foreach ($locales as $locale) {
                    $localeSpecificFields = $this->getLocaleSpecificFields($rowData, $locale);
                    $channelSpecificFields = $this->getChannelSpecificFields($rowData, $channel);
                    $channelLocaleSpecificFields = $this->getChannelLocaleSpecificFields($rowData, $channel, $locale);

                    $mergedFields = array_merge(
                        $commonFields,
                        $localeSpecificFields,
                        $channelSpecificFields,
                        $channelLocaleSpecificFields
                    );

                    if ($renderTemplates) {
                        $mergedFields = $this->renderTemplateValues($mergedFields, $productValues, $product->sku, $channel, $locale);
                    }

                    $mergedFields = array_merge($mergedFields, $derivedValues[$channel][$locale] ?? []);

                    $values = $this->setAttributesValues($mergedFields, $filePath, $locale);

                    $row = array_merge($baseFields, [
                        'channel' => $channel,
                        'locale'  => $locale,
                    ], $associationFields, $values);

                    $this->exportBuffer->write([$row]);
                }
            }

            $this->heartbeat();

            $this->createdItemsCount++;
        }

        $this->logTemplateProblems();
    }

    /**
     * The product's derived attribute values for every exported scope,
     * computed once per product before its rows are written.
     *
     * Only the selected attribute codes are derived (all of them when the
     * profile selects none), and a value is computed once for every scope the
     * attribute does not vary by. The result is overlaid on each row after the
     * scopes have been flattened, so setAttributesValues() treats derived and
     * stored values alike — same escaping, same column filtering.
     *
     * Skipped outright when nothing is derived, so an installation without
     * such attributes pays one memoised check per batch.
     *
     * @param  array<string, mixed>  $rowData  the product's export row data
     * @param  array<string, mixed>  $productValues  variant-resolved product values
     * @return array<string, array<string, array<string, mixed>>> channel => locale => code => value
     */
    protected function derivedValuesForProduct(array $rowData, array $productValues): array
    {
        $resolver = $this->derivedValueResolver();

        if (! $resolver->hasDerivedValues()) {
            return [];
        }

        return $resolver->resolveScopes(
            ProductContext::fromExportRow($rowData, $productValues),
            $this->channelsAndLocales,
            $this->selectedAttributeCodes === [] ? null : $this->selectedAttributeCodes,
        );
    }

    /**
     * Let the derived value resolver load what the whole batch needs at once.
     *
     * @param  iterable<object>  $products
     * @param  array<int, array<string, mixed>>  $mergedValuesById
     */
    protected function prepareDerivedValues(iterable $products, array $mergedValuesById): void
    {
        $resolver = $this->derivedValueResolver();

        if (! $resolver->hasDerivedValues()) {
            return;
        }

        $contexts = [];

        foreach ($products as $product) {
            $contexts[] = ProductContext::fromExportRow(
                ['sku' => $product->sku],
                $mergedValuesById[$product->id] ?? ($product->values ?? [])
            );
        }

        $resolver->prepare($contexts);
    }

    /**
     * Get the derived value resolver, resolving it on first use.
     */
    protected function derivedValueResolver(): DerivedValueResolver
    {
        return $this->derivedValueResolver ??= resolve(DerivedValueResolver::class);
    }

    public function getSuperAttributes(array $data): ?string
    {
        if (! isset($data['super_attributes'])) {
            return null;
        }

        $configurable_attributes = array_map(fn (array $data) => $data['code'], $data['super_attributes'] ?? []);

        return implode(',', $configurable_attributes);
    }

    protected function applyOutputFormatting($attribute, mixed $value, ?string $locale = null): mixed
    {
        $filters = $this->getFilters();

        if (($filters['use_labels'] ?? '0') !== '0') {
            $value = $this->resolveValueLabels($attribute, $value, $locale);
        }

        $dateFormat = $filters['date_format'] ?? null;

        if (! empty($dateFormat)) {
            if ($attribute->type === 'date') {
                $value = $this->formatDateValue($value, $dateFormat);
            } elseif ($attribute->type === 'datetime') {
                $value = $this->formatDateValue($value, $dateFormat.' H:i:s');
            }
        }

        return $value;
    }

    protected function resolveValueLabels($attribute, mixed $value, ?string $locale): mixed
    {
        if (! in_array($attribute->type, ['select', 'multiselect'])) {
            return $value;
        }

        if ($value === null || $value === '') {
            return $value;
        }

        $map = $this->optionLabelMap($attribute);

        $resolve = fn ($code) => $map[(string) $code][$locale] ?? (string) $code;

        if (is_array($value)) {
            return array_map($resolve, $value);
        }

        return $resolve($value);
    }

    protected function optionLabelMap($attribute): array
    {
        $code = $attribute->code;

        if (isset($this->optionLabelMaps[$code])) {
            return $this->optionLabelMaps[$code];
        }

        $map = [];

        foreach ($attribute->options as $option) {
            foreach ($option->translations as $translation) {
                $map[(string) $option->code][$translation->locale] = $translation->label;
            }
        }

        return $this->optionLabelMaps[$code] = $map;
    }

    protected function getHeaderLabels(): array
    {
        if (($this->getFilters()['use_labels'] ?? '0') === '0') {
            return [];
        }

        if (empty($this->attributes)) {
            $this->initilize();
        }

        $locale = $this->headerLocale();
        $labels = [];

        foreach ($this->attributes as $attribute) {
            if (in_array($attribute->code, ['sku', 'status'])) {
                continue;
            }

            $label = $attribute->translate($locale)?->name ?? $attribute->code;

            if ($attribute->type === AttributeTypes::PRICE_ATTRIBUTE_TYPE) {
                foreach ($this->currencies as $currency) {
                    $labels["{$attribute->code} ({$currency})"] = "{$label} ({$currency})";
                }

                continue;
            }

            $labels[$attribute->code] = $label;
        }

        return $labels;
    }

    protected function headerLocale(): ?string
    {
        $codes = collect($this->channelsAndLocales)->flatten()->unique();
        $configured = config('app.locale');

        return $codes->contains($configured) ? $configured : $codes->sort()->first();
    }

    protected function formatDateValue(mixed $value, string $format): mixed
    {
        if ($value === null || $value === '') {
            return $value;
        }

        try {
            return Date::parse($value)->format($format);
        } catch (\Exception) {
            return $value;
        }
    }

    /**
     * Sets attribute values for a product.
     *
     * Measurement attributes are withheld from the generic pass so it emits an
     * empty placeholder column in its usual position, then filled in here as the
     * amount plus a companion "<code>(unit)" column holding the unit label or symbol.
     */
    protected function setAttributesValues(array $values, mixed $filePath, ?string $locale = null): array
    {
        $measurementMeta = array_filter(
            $this->attributeMeta,
            fn (array $meta): bool => ($meta['type'] ?? null) === Attribute::MEASUREMENT_FIELD_TYPE
        );

        if ($measurementMeta === []) {
            return $this->setNonMeasurementAttributesValues($values, $filePath, $locale);
        }

        $attributeValues = $this->setNonMeasurementAttributesValues(
            array_diff_key($values, array_fill_keys(array_column($measurementMeta, 'code'), true)),
            $filePath,
            $locale
        );

        $measurementHelper = $this->measurementHelper();

        $displayUnitSymbol = $this->displayUnitSymbol ??= $measurementHelper->displaysUnitSymbol();

        foreach ($measurementMeta as $meta) {
            $code = $meta['code'];

            if (! $this->isAttributeValueExported($code)) {
                continue;
            }

            [$amount, $unit] = $this->extractMeasurement($values[$code] ?? null);

            $attributeValues[$code] = EscapeFormulaOperators::escapeValue($amount);

            $attributeValues["{$code}(unit)"] = EscapeFormulaOperators::escapeValue(
                $measurementHelper->getUnitDisplayLabel($unit, $meta['attribute'], $locale, $displayUnitSymbol)
            );
        }

        return $attributeValues;
    }

    /**
     * Resolve the measurement helper lazily, so an export with no measurement
     * attribute never builds it.
     */
    protected function measurementHelper(): MeasurementHelper
    {
        return $this->measurementHelper ??= resolve(MeasurementHelper::class);
    }

    /**
     * Resolve the amount and unit from a stored measurement value.
     */
    protected function extractMeasurement(mixed $value): array
    {
        $data = is_array($value) ? $value : [];

        if (isset($data['<all_channels>']['<all_locales>'])) {
            $data = $data['<all_channels>']['<all_locales>'];
        }

        return [
            $data['amount'] ?? null,
            $data['unit'] ?? null,
        ];
    }

    /**
     * Sets attribute values for every non-measurement attribute.
     *
     * Attributes outside the profile's selection are omitted entirely rather than written as null:
     * FlatItemBuffer derives the header from the first row's keys, so a null placeholder would keep
     * the column in the file and contradict the "only the selected attributes are exported" promise.
     * Every row runs this same loop with the same selection, so the key set stays identical across
     * rows and batches, which is what the buffer's positional writes rely on.
     */
    protected function setNonMeasurementAttributesValues(array $values, mixed $filePath, ?string $locale = null): array
    {
        $attributeValues = [];
        $filters = $this->getFilters();
        $withMedia = (bool) ($filters['with_media'] ?? false);

        $formatOutput = ($filters['use_labels'] ?? '0') !== '0'
            || ! empty($filters['date_format'] ?? null);

        foreach ($this->attributeMeta as $meta) {
            $code = $meta['code'];
            $type = $meta['type'];
            if ($code === 'sku') {
                continue;
            }
            if ($code === 'status') {
                continue;
            }

            if (! $this->isAttributeValueExported($code)) {
                continue;
            }

            $isPrice = $type === AttributeTypes::PRICE_ATTRIBUTE_TYPE;

            $rawValue = $values[$code] ?? null;

            if (
                $withMedia
                && (in_array($type, [AttributeTypes::FILE_ATTRIBUTE_TYPE, AttributeTypes::IMAGE_ATTRIBUTE_TYPE, AttributeTypes::GALLERY_ATTRIBUTE_TYPE], true))
            ) {
                $mediaPaths = (array) $rawValue;
                foreach ($mediaPaths as $path) {
                    if (! empty($path)) {
                        $this->copyMedia($path, $filePath->getTemporaryPath().'/'.$path);
                    }
                }

                $attributeValues[$code] = implode(', ', array_filter($mediaPaths));

                continue;
            }

            if ($isPrice) {
                $priceData = is_array($rawValue) ? $rawValue : [];

                foreach ($this->currencies as $currency) {
                    $attributeValues["{$code} ({$currency})"] = $priceData[$currency] ?? null;
                }

                continue;
            }

            if ($formatOutput) {
                $rawValue = $this->applyOutputFormatting($meta['attribute'], $rawValue, $locale);
            }

            if (is_array($rawValue)) {
                $rawValue = implode(', ', $rawValue);
            }

            $attributeValues[$code] = EscapeFormulaOperators::escapeValue($rawValue);
        }

        return $attributeValues;
    }

    /**
     * Retrieves and formats the common fields for a product.
     *
     * @return array
     */
    protected function getCommonFields(array $data)
    {
        if (
            ! array_key_exists('values', $data)
            || ! array_key_exists('common', $data['values'])
        ) {
            return [];
        }

        return $data['values']['common'];
    }

    /**
     * Retrieves and formats the locale-specific fields for a product.
     *
     * @return array
     */
    protected function getLocaleSpecificFields(array $data, string $locale)
    {
        if (
            ! array_key_exists('values', $data)
            || ! array_key_exists('locale_specific', $data['values'])
        ) {
            return [];
        }

        return $data['values']['locale_specific'][$locale] ?? [];
    }

    /**
     * Retrieves and formats the channel-specific fields for a product.
     *
     * @return array
     */
    protected function getChannelSpecificFields(array $data, string $channel)
    {
        if (
            ! array_key_exists('values', $data)
            || ! array_key_exists('channel_specific', $data['values'])
        ) {
            return [];
        }

        return $data['values']['channel_specific'][$channel] ?? [];
    }

    /**
     * Retrieves and formats the channel-locale-specific fields for a product.
     *
     * @return array
     */
    protected function getChannelLocaleSpecificFields(array $data, string $channel, string $locale)
    {
        if (
            ! array_key_exists('values', $data)
            || ! array_key_exists('channel_locale_specific', $data['values'])
        ) {
            return [];
        }

        return $data['values']['channel_locale_specific'][$channel][$locale] ?? [];
    }

    /**
     * Retrieves and formats the categories associated with a product.
     */
    protected function getCategories(array $data): ?string
    {
        if (
            ! array_key_exists('values', $data)
            || ! array_key_exists('categories', $data['values'])
            || ! is_array($data['values']['categories'])
        ) {
            return null;
        }

        return implode(',', $data['values']['categories']);
    }

    /**
     * Retrieves and formats the associated products for a given data row and type.
     */
    protected function getAssociations(array $data, string $type): ?string
    {
        if (
            ! array_key_exists('values', $data)
            || ! array_key_exists('associations', $data['values'])
            || ! is_array($data['values']['associations'])
            || ! array_key_exists($type, $data['values']['associations'])
        ) {
            return null;
        }

        return implode(',', $data['values']['associations'][$type]) ?? null;
    }
}
