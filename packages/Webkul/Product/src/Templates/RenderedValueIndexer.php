<?php

declare(strict_types=1);

namespace Webkul\Product\Templates;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Webkul\Attribute\Services\AttributeService;
use Webkul\Core\Contracts\Channel;
use Webkul\Core\Contracts\Locale;
use Webkul\Product\Contracts\ProductValuesRenderer as ProductValuesRendererContract;
use Webkul\Product\Contracts\VariantValueResolver;
use Webkul\Product\Type\AbstractType;

class RenderedValueIndexer
{
    public const int CHUNK_SIZE = 500;

    private const string RENDERED_VALUES_TABLE = 'product_rendered_values';

    private const string DEPENDENCIES_TABLE = 'product_template_dependencies';

    private const int INSERT_ROWS = 500;

    /**
     * Create a new rendered value indexer instance.
     */
    public function __construct(
        protected ProductValuesRendererContract $productValuesRenderer,
        protected VariantValueResolver $variantValueResolver,
        protected TemplateParser $parser,
        protected AttributeService $attributeService,
        protected int $maxBatchRenderedBytes = ProductValuesRenderer::MAX_BATCH_RENDERED_BYTES,
    ) {}

    /**
     * Render and store the template values of the products in every channel and locale, removing what a product no longer holds.
     */
    public function refresh(array $productIds): void
    {
        $productIds = array_values(array_unique(array_map(intval(...), $productIds)));

        if ($productIds === []) {
            return;
        }

        $scopes = $this->channelLocales();

        foreach (array_chunk($productIds, self::CHUNK_SIZE) as $chunk) {
            $this->refreshChunk($chunk, $scopes);
        }
    }

    /**
     * Render and store the template values of every product that holds or inherits a template, returning how many products were rendered.
     */
    public function rebuild(int $chunkSize = self::CHUNK_SIZE, ?callable $afterChunk = null): int
    {
        $scopes = $this->channelLocales();

        $rendered = 0;

        $this->templatedProducts()->chunkById(max(1, $chunkSize), function ($rows) use ($scopes, $afterChunk, &$rendered): void {
            $productIds = $rows->pluck('id')->map(intval(...))->all();

            $this->refreshChunk($productIds, $scopes);

            $rendered += count($productIds);

            if ($afterChunk !== null) {
                $afterChunk(count($productIds));
            }
        }, 'products.id', 'id');

        DB::table(self::RENDERED_VALUES_TABLE)->whereNotIn('product_id', $this->templatedProducts())->delete();

        DB::table(self::DEPENDENCIES_TABLE)->whereNotIn('product_id', $this->templatedProducts())->delete();

        return $rendered;
    }

    /**
     * Count the products that hold or inherit a template.
     */
    public function countTemplatedProducts(): int
    {
        return $this->templatedProducts()->count();
    }

    /**
     * Query the ids of the products whose own, parent or grandparent values hold a template.
     */
    protected function templatedProducts(): Builder
    {
        $grammar = DB::rawQueryGrammar();

        $holdsTemplate = fn (string $table): string => $grammar->castToText(DB::getTablePrefix().$table.'.values').' LIKE ?';

        return DB::table('products')
            ->leftJoin('products as parent_products', 'products.parent_id', '=', 'parent_products.id')
            ->leftJoin('products as grandparent_products', 'parent_products.parent_id', '=', 'grandparent_products.id')
            ->where(fn (Builder $query): Builder => $query
                ->whereRaw($holdsTemplate('products'), ['%{{%'])
                ->orWhereRaw($holdsTemplate('parent_products'), ['%{{%'])
                ->orWhereRaw($holdsTemplate('grandparent_products'), ['%{{%']))
            ->select('products.id');
    }

    /**
     * Render the products of one chunk with the values they inherit and store their rows, writing early whenever the rendered byte budget is spent.
     */
    protected function refreshChunk(array $productIds, array $scopes): void
    {
        $valuesById = $this->resolvedValues($productIds);

        $this->productValuesRenderer->preloadOptionLabels($valuesById);

        $pendingIds = [];
        $renderedRows = [];
        $dependencyRows = [];
        $remainingBytes = $this->maxBatchRenderedBytes;

        foreach ($productIds as $productId) {
            $sources = $this->templateSources($valuesById[$productId] ?? []);

            $rows = $this->renderedRows($productId, $valuesById[$productId] ?? [], $sources, $scopes, $remainingBytes);

            if ($remainingBytes <= 0) {
                $this->write($pendingIds, $renderedRows, $dependencyRows);

                [$pendingIds, $renderedRows, $dependencyRows, $remainingBytes] = [[], [], [], $this->maxBatchRenderedBytes];

                $rows = $this->renderedRows($productId, $valuesById[$productId] ?? [], $sources, $scopes, $remainingBytes);

                if ($remainingBytes <= 0) {
                    Log::warning('Product template values exceed the rendered byte budget of one batch; the product is left out of the rendered search values.', [
                        'product_id' => $productId,
                        'max_bytes'  => $this->maxBatchRenderedBytes,
                    ]);

                    [$rows, $remainingBytes] = [[], $this->maxBatchRenderedBytes];
                }
            }

            $pendingIds[] = $productId;

            array_push($renderedRows, ...$rows);

            array_push($dependencyRows, ...$this->dependencyRows($productId, $sources));
        }

        $this->write($pendingIds, $renderedRows, $dependencyRows);
    }

    /**
     * Load the values of the products with what each variant inherits, keyed by product id.
     */
    protected function resolvedValues(array $productIds): array
    {
        $rows = [];

        foreach (DB::table('products')->whereIn('id', $productIds)->get(['id', 'parent_id', 'values']) as $row) {
            $decoded = is_string($row->values) ? json_decode($row->values, true) : $row->values;

            $rows[(int) $row->id] = [
                'id'        => (int) $row->id,
                'parent_id' => $row->parent_id,
                'values'    => is_array($decoded) ? $decoded : [],
            ];
        }

        $resolved = $this->variantValueResolver->resolveBatch(
            array_filter($rows, fn (array $row): bool => ! empty($row['parent_id'])),
        );

        return array_map(fn (array $row): array => $resolved[$row['id']] ?? $row['values'], $rows);
    }

    /**
     * Get the path, attribute code and source of every value that holds a template, in every scope.
     */
    protected function templateSources(array $values): array
    {
        $scopedValues = [[[AbstractType::COMMON_VALUES_KEY], $values[AbstractType::COMMON_VALUES_KEY] ?? []]];

        foreach ($this->arrayAt($values, [AbstractType::LOCALE_VALUES_KEY]) as $locale => $localeValues) {
            $scopedValues[] = [[AbstractType::LOCALE_VALUES_KEY, (string) $locale], $localeValues];
        }

        foreach ($this->arrayAt($values, [AbstractType::CHANNEL_VALUES_KEY]) as $channel => $channelValues) {
            $scopedValues[] = [[AbstractType::CHANNEL_VALUES_KEY, (string) $channel], $channelValues];
        }

        foreach ($this->arrayAt($values, [AbstractType::CHANNEL_LOCALE_VALUES_KEY]) as $channel => $channelValues) {
            foreach (is_array($channelValues) ? $channelValues : [] as $locale => $localeValues) {
                $scopedValues[] = [[AbstractType::CHANNEL_LOCALE_VALUES_KEY, (string) $channel, (string) $locale], $localeValues];
            }
        }

        $sources = [];

        foreach ($scopedValues as [$path, $scopeValues]) {
            foreach (is_array($scopeValues) ? $scopeValues : [] as $code => $source) {
                if ($this->parser->containsTemplate($source)) {
                    $sources[] = ['path' => [...$path, (string) $code], 'code' => (string) $code, 'source' => $source];
                }
            }
        }

        return $sources;
    }

    /**
     * Render the template values the product shows in each channel and locale into one row per channel and locale.
     */
    protected function renderedRows(int $productId, array $values, array $sources, array $scopes, int &$remainingBytes): array
    {
        $renderable = $this->renderableSources($sources);

        if ($renderable === []) {
            return [];
        }

        $now = Date::now();

        $rows = [];

        foreach ($scopes as $scope) {
            $paths = array_values(array_filter(
                array_column($renderable, 'path'),
                fn (array $path): bool => $this->isVisibleIn($path, $scope['channel'], $scope['locale']),
            ));

            if ($paths === []) {
                continue;
            }

            $rendered = $this->productValuesRenderer->renderScope($values, $scope['channel'], $scope['locale'], $remainingBytes);

            $scopeValues = [];

            foreach ($paths as $path) {
                data_set($scopeValues, $path, data_get($rendered, $path));
            }

            $rows[] = [
                'product_id'  => $productId,
                'channel_id'  => $scope['channel_id'],
                'locale_id'   => $scope['locale_id'],
                'values'      => json_encode($scopeValues, JSON_UNESCAPED_UNICODE),
                'stale_since' => null,
                'created_at'  => $now,
                'updated_at'  => $now,
            ];
        }

        return $rows;
    }

    /**
     * Keep the sources whose attribute renders templates.
     */
    protected function renderableSources(array $sources): array
    {
        if ($sources === []) {
            return [];
        }

        $attributes = $this->attributeService->findByCodes(array_values(array_unique(array_column($sources, 'code')))) ?? [];

        return array_values(array_filter(
            $sources,
            fn (array $source): bool => isset($attributes[$source['code']]) && $attributes[$source['code']]->canHoldTemplate(),
        ));
    }

    /**
     * Determine if the value at the path is the one the product shows in the channel and locale.
     */
    protected function isVisibleIn(array $path, string $channel, string $locale): bool
    {
        return match ($path[0]) {
            AbstractType::COMMON_VALUES_KEY         => true,
            AbstractType::LOCALE_VALUES_KEY         => $path[1] === $locale,
            AbstractType::CHANNEL_VALUES_KEY        => $path[1] === $channel,
            AbstractType::CHANNEL_LOCALE_VALUES_KEY => $path[1] === $channel && $path[2] === $locale,
            default                                 => false,
        };
    }

    /**
     * Get one row for each attribute the product's templates hold or read.
     */
    protected function dependencyRows(int $productId, array $sources): array
    {
        $codes = [];

        foreach ($sources as $source) {
            $codes[] = $source['code'];

            array_push($codes, ...$this->parser->parse($source['source'])->attributeCodes());
        }

        return array_map(
            fn (string $code): array => ['product_id' => $productId, 'attribute_code' => $code],
            array_values(array_unique($codes)),
        );
    }

    /**
     * Replace the stored rows of the products with the given ones in one transaction.
     */
    protected function write(array $productIds, array $renderedRows, array $dependencyRows): void
    {
        if ($productIds === []) {
            return;
        }

        DB::transaction(function () use ($productIds, $renderedRows, $dependencyRows): void {
            DB::table(self::RENDERED_VALUES_TABLE)->whereIn('product_id', $productIds)->delete();

            DB::table(self::DEPENDENCIES_TABLE)->whereIn('product_id', $productIds)->delete();

            foreach (array_chunk($renderedRows, self::INSERT_ROWS) as $rows) {
                DB::table(self::RENDERED_VALUES_TABLE)->insert($rows);
            }

            foreach (array_chunk($dependencyRows, self::INSERT_ROWS) as $rows) {
                DB::table(self::DEPENDENCIES_TABLE)->insert($rows);
            }
        });
    }

    /**
     * Get every channel with each of its locales.
     */
    protected function channelLocales(): array
    {
        return core()->getAllChannels()
            ->load('locales')
            ->flatMap(fn (Channel $channel) => $channel->locales->map(fn (Locale $locale): array => [
                'channel_id' => (int) $channel->id,
                'channel'    => (string) $channel->code,
                'locale_id'  => (int) $locale->id,
                'locale'     => (string) $locale->code,
            ]))
            ->values()
            ->all();
    }

    /**
     * Get the array at the path, or an empty array when the path holds none.
     */
    private function arrayAt(array $values, array $path): array
    {
        $slice = data_get($values, $path);

        return is_array($slice) ? $slice : [];
    }
}
