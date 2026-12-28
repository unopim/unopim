<?php

declare(strict_types=1);

namespace Webkul\Product\Templates;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Webkul\Attribute\Contracts\Attribute;
use Webkul\Attribute\Models\Attribute as AttributeModel;
use Webkul\Attribute\Services\AttributeService;
use Webkul\Core\Models\Channel;
use Webkul\Product\Contracts\ProductValuesRenderer as ProductValuesRendererContract;
use Webkul\Product\Contracts\TemplateRenderer;
use Webkul\Product\Contracts\VariantValueResolver;
use Webkul\Product\Type\AbstractType;

class ProductValuesRenderer implements ProductValuesRendererContract
{
    public const int MAX_BATCH_RENDERED_BYTES = 50_000_000;

    private const array OPTION_TYPES = [
        AttributeModel::SELECT_FIELD_TYPE,
        AttributeModel::MULTISELECT_FIELD_TYPE,
        AttributeModel::CHECKBOX_FIELD_TYPE,
    ];

    /**
     * Default locale code of each channel, keyed by channel code, loaded on first use.
     *
     * @var array<string, string|null>|null
     */
    private ?array $channelLocales = null;

    /**
     * Create a new product values renderer instance.
     */
    public function __construct(
        protected TemplateRenderer $renderer,
        protected TemplateParser $parser,
        protected AttributeService $attributeService,
        protected VariantValueResolver $variantValueResolver,
        protected int $maxBatchRenderedBytes = self::MAX_BATCH_RENDERED_BYTES,
    ) {}

    /**
     * Render the template sources visible in the channel and locale, defaulting to the default channel and its default locale.
     */
    public function renderScope(array $values, ?string $channel = null, ?string $locale = null, int &$remainingBytes = PHP_INT_MAX): array
    {
        if (! $this->holdsTemplate($values)) {
            return $values;
        }

        $channel ??= $this->defaultChannel();

        $locale ??= $this->channelLocale($channel);

        return $this->renderReadSlices($values, [
            [[AbstractType::COMMON_VALUES_KEY], $channel, $locale],
            [[AbstractType::LOCALE_VALUES_KEY, $locale], $channel, $locale],
            [[AbstractType::CHANNEL_VALUES_KEY, $channel], $channel, $locale],
            [[AbstractType::CHANNEL_LOCALE_VALUES_KEY, $channel, $locale], $channel, $locale],
        ], $remainingBytes);
    }

    /**
     * Render the template sources of every scope, filling the channel or locale a scope does not carry from the given ones.
     */
    public function renderAllScopes(array $values, ?string $channel = null, ?string $locale = null, int &$remainingBytes = PHP_INT_MAX): array
    {
        if (! $this->holdsTemplate($values)) {
            return $values;
        }

        return $this->renderReadSlices($values, $this->allScopeSlices($values, $channel, $locale), $remainingBytes);
    }

    /**
     * Render the own template sources visible in the channel and locale against the resolved values, keeping only the own keys.
     */
    public function renderOwnScope(array $ownValues, array $resolvedValues, ?string $channel = null, ?string $locale = null, ?int &$remainingBytes = null): array
    {
        if (! $this->holdsTemplate($ownValues)) {
            return $ownValues;
        }

        $remainingBytes ??= $this->maxBatchRenderedBytes;

        return $this->replaceTemplateSources($ownValues, $this->renderScope($resolvedValues, $channel, $locale, $remainingBytes));
    }

    /**
     * Render every scope of each row (id, parent_id, values) with its inherited values, filling the channel or locale a scope does not carry from the given ones, keyed by row id.
     */
    public function renderRows(iterable $rows, ?string $channel = null, ?string $locale = null, ?int &$remainingBytes = null): array
    {
        $decodedRows = [];

        foreach ($rows as $row) {
            $decodedRows[(int) data_get($row, 'id')] = [
                'id'        => (int) data_get($row, 'id'),
                'parent_id' => data_get($row, 'parent_id'),
                'values'    => $this->decodeValues(data_get($row, 'values')),
            ];
        }

        $resolvedValues = $this->variantValueResolver->resolveBatch(
            array_filter($decodedRows, fn (array $row): bool => ! empty($row['parent_id'])),
        );

        $remainingBytes ??= $this->maxBatchRenderedBytes;

        $renderedRows = [];

        foreach ($decodedRows as $id => $row) {
            $values = $resolvedValues[$id] ?? $row['values'];

            if ($remainingBytes <= 0 || ! $this->holdsTemplate($values)) {
                $renderedRows[$id] = $values;

                continue;
            }

            $renderedRows[$id] = $this->renderSlices($values, $this->allScopeSlices($values, $channel, $locale), $remainingBytes);

            if ($remainingBytes <= 0) {
                Log::warning('Product template rendering reached its batch byte budget; the templates left in this batch keep their stored source.', [
                    'product_id' => $id,
                    'max_bytes'  => $this->maxBatchRenderedBytes,
                ]);
            }
        }

        return $renderedRows;
    }

    /**
     * Render the template sources of each row (id, parent_id, values) with its inherited values in the given channel and locale, keeping only the row's own keys, keyed by row id.
     */
    public function renderOwnRows(iterable $rows, ?string $channel = null, ?string $locale = null, ?int &$remainingBytes = null): array
    {
        $ownValues = [];

        $templateRows = [];

        foreach ($rows as $row) {
            $id = (int) data_get($row, 'id');

            $ownValues[$id] = $this->decodeValues(data_get($row, 'values'));

            if ($this->holdsTemplate($ownValues[$id])) {
                $templateRows[$id] = ['id' => $id, 'parent_id' => data_get($row, 'parent_id'), 'values' => $ownValues[$id]];
            }
        }

        if ($templateRows === []) {
            return $ownValues;
        }

        foreach ($this->renderRows($templateRows, $channel, $locale, $remainingBytes) as $id => $renderedValues) {
            $ownValues[$id] = $this->replaceTemplateSources($ownValues[$id], $renderedValues);
        }

        return $ownValues;
    }

    /**
     * Load the option labels the templates in each values array print, one query per attribute, so rendering them one by one runs no query per row.
     */
    public function preloadOptionLabels(array $valuesList): void
    {
        $valuesList = array_filter($valuesList, fn (mixed $values): bool => is_array($values) && $this->holdsTemplate($values));

        $codes = collect($valuesList)
            ->flatMap(fn (array $values): array => array_values(array_filter(Arr::dot($values), $this->parser->containsTemplate(...))))
            ->unique()
            ->flatMap(fn (string $source): array => $this->parser->parse($source)->attributeCodes())
            ->unique()
            ->values()
            ->all();

        if ($codes === []) {
            return;
        }

        collect($this->attributeService->findByCodes($codes) ?? [])
            ->filter(fn (Attribute $attribute): bool => in_array($attribute->type, self::OPTION_TYPES, true))
            ->each(fn (Attribute $attribute) => $this->renderer->preloadOptionLabels(
                $attribute,
                collect($valuesList)->flatMap(fn (array $values): array => $this->attributeValues($values, $attribute->code))->all(),
            ));
    }

    /**
     * Get the attribute's value in every scope the values carry.
     */
    private function attributeValues(array $values, string $code): array
    {
        return [
            $this->slice($values, [AbstractType::COMMON_VALUES_KEY])[$code] ?? null,
            ...array_column($this->slice($values, [AbstractType::LOCALE_VALUES_KEY]), $code),
            ...array_column($this->slice($values, [AbstractType::CHANNEL_VALUES_KEY]), $code),
            ...array_merge([], ...array_values(array_map(
                fn (mixed $locales): array => is_array($locales) ? array_column($locales, $code) : [],
                $this->slice($values, [AbstractType::CHANNEL_LOCALE_VALUES_KEY]),
            ))),
        ];
    }

    /**
     * Replace the template sources in the own values with their rendered output.
     */
    private function replaceTemplateSources(array $ownValues, array $renderedValues): array
    {
        foreach ($ownValues as $key => $value) {
            $renderedValue = $renderedValues[$key] ?? null;

            if (is_array($value) && is_array($renderedValue)) {
                $ownValues[$key] = $this->replaceTemplateSources($value, $renderedValue);
            } elseif ($this->parser->containsTemplate($value) && is_string($renderedValue)) {
                $ownValues[$key] = $renderedValue;
            }
        }

        return $ownValues;
    }

    /**
     * Get the value path, channel and locale of every scope the values carry.
     */
    private function allScopeSlices(array $values, ?string $channel, ?string $locale): array
    {
        $baseChannel = $channel ?? $this->defaultChannel();

        $slices = [[[AbstractType::COMMON_VALUES_KEY], $baseChannel, $locale ?? $this->channelLocale($baseChannel)]];

        foreach (array_keys($this->slice($values, [AbstractType::LOCALE_VALUES_KEY])) as $scopeLocale) {
            $slices[] = [[AbstractType::LOCALE_VALUES_KEY, (string) $scopeLocale], $baseChannel, (string) $scopeLocale];
        }

        foreach (array_keys($this->slice($values, [AbstractType::CHANNEL_VALUES_KEY])) as $scopeChannel) {
            $slices[] = [[AbstractType::CHANNEL_VALUES_KEY, (string) $scopeChannel], (string) $scopeChannel, $locale ?? $this->channelLocale((string) $scopeChannel)];
        }

        foreach ($this->slice($values, [AbstractType::CHANNEL_LOCALE_VALUES_KEY]) as $scopeChannel => $scopeLocales) {
            foreach (array_keys(is_array($scopeLocales) ? $scopeLocales : []) as $scopeLocale) {
                $slices[] = [[AbstractType::CHANNEL_LOCALE_VALUES_KEY, (string) $scopeChannel, (string) $scopeLocale], (string) $scopeChannel, (string) $scopeLocale];
            }
        }

        return $slices;
    }

    /**
     * Render the slices on a read path, logging once when this call spends the caller's rendered byte budget.
     */
    private function renderReadSlices(array $values, array $slices, int &$remainingBytes): array
    {
        $hadBudget = $remainingBytes > 0;

        $rendered = $this->renderSlices($values, $slices, $remainingBytes);

        if ($hadBudget && $remainingBytes <= 0) {
            Log::warning('Product template rendering reached its read byte budget; the templates left on this page keep their stored source.');
        }

        return $rendered;
    }

    /**
     * Render the template sources of each slice, keeping the stored source once the rendered byte budget is spent.
     */
    private function renderSlices(array $values, array $slices, int &$remainingBytes = PHP_INT_MAX): array
    {
        $templates = [];

        foreach ($slices as [$path, $channel, $locale]) {
            foreach ($this->slice($values, $path) as $code => $source) {
                if ($this->parser->containsTemplate($source)) {
                    $templates[] = [[...$path, (string) $code], (string) $code, $source, $channel, $locale];
                }
            }
        }

        if ($templates === []) {
            return $values;
        }

        $attributes = $this->attributeService->findByCodes(array_values(array_unique(array_column($templates, 1)))) ?? [];

        $rendered = $values;

        foreach ($templates as [$path, $code, $source, $channel, $locale]) {
            if ($remainingBytes <= 0) {
                break;
            }

            if (isset($attributes[$code])) {
                $output = $this->renderer->render($source, $attributes[$code], $values, $channel, $locale)->output;

                $remainingBytes -= strlen($output);

                data_set($rendered, $path, $output);
            }
        }

        return $rendered;
    }

    /**
     * Get the values at the path, or an empty array when the path holds none.
     */
    private function slice(array $values, array $path): array
    {
        $slice = data_get($values, $path);

        return is_array($slice) ? $slice : [];
    }

    /**
     * Determine if any of the values holds a template expression.
     */
    private function holdsTemplate(array $values): bool
    {
        return str_contains((string) json_encode($values), '{{');
    }

    /**
     * Decode the stored values of a row, or an empty array when they hold no JSON object or array.
     */
    private function decodeValues(mixed $values): array
    {
        $decoded = is_string($values) ? json_decode($values, true) : $values;

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Get the code of the default channel.
     */
    private function defaultChannel(): string
    {
        return (string) core()->getDefaultChannelCode();
    }

    /**
     * Get the default locale code of the channel, falling back to the default channel locale.
     */
    private function channelLocale(string $channel): string
    {
        $this->channelLocales ??= core()->getAllChannels()
            ->load('locales')
            ->mapWithKeys(fn (Channel $model): array => [$model->code => core()->getLocaleCodeInChannel($model)])
            ->all();

        return $this->channelLocales[$channel] ?? core()->getDefaultLocaleCodeFromDefaultChannel();
    }
}
