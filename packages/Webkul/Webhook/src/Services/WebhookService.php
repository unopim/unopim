<?php

namespace Webkul\Webhook\Services;

use Closure;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Webkul\Product\Contracts\Product;
use Webkul\Product\Contracts\ProductValuesRenderer;
use Webkul\Product\Contracts\VariantStructurePlanner;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Repositories\ProductRepository;
use Webkul\Product\Type\AbstractType;
use Webkul\Webhook\Helpers\ProductComparer;
use Webkul\Webhook\Models\Webhook;
use Webkul\Webhook\Repositories\LogsRepository;
use Webkul\Webhook\Repositories\WebhookRepository;
use Webkul\Webhook\Validators\SafeWebhookUrl;

/**
 * Sends product data, or any registered entity's event through deliverEvent(), to every
 * active webhook subscribed to the fired event and records a per-webhook delivery log.
 */
class WebhookService
{
    public const EVENT_PRODUCT_CREATED = 'product.created';

    public const EVENT_PRODUCT_UPDATED = 'product.updated';

    protected ?ProductValuesRenderer $productValuesRenderer = null;

    private ?VariantStructurePlanner $variantStructurePlanner = null;

    public function __construct(
        protected WebhookRepository $webhookRepository,
        protected LogsRepository $logsRepository,
        protected ProductRepository $productRepository,
        protected RecentProductAudits $recentProductAudits
    ) {}

    /**
     * Send a product.updated event to every subscribed webhook.
     */
    public function sendDataToWebhook(Product $product, array $productChanges = []): ?Response
    {
        return $this->fanOutSingle($product, $productChanges, self::EVENT_PRODUCT_UPDATED);
    }

    /**
     * Send a product.created event to every subscribed webhook.
     */
    public function sendCreatedToWebhook(Product $product, array $productChanges = []): ?Response
    {
        return $this->fanOutSingle($product, $productChanges, self::EVENT_PRODUCT_CREATED);
    }

    /**
     * Send a batch of products to every subscribed webhook by their IDs.
     */
    public function sendBatchByIds(array $ids): ?Response
    {
        return $this->deliverChunked('id', $ids, skipIfNoChanges: false);
    }

    /**
     * Deliver imported products with the resolved values of each new variant.
     */
    public function sendBatchCreatedByIds(array $ids): ?Response
    {
        return $this->deliverChunked('id', $ids, event: self::EVENT_PRODUCT_CREATED, skipIfNoChanges: false);
    }

    public function sendBatchForBulkEdit(array $ids): ?Response
    {
        return $this->deliverChunked('id', $ids, skipIfNoChanges: false);
    }

    /**
     * Send a batch of products to every subscribed webhook by their SKUs.
     */
    public function sendBatchBySkus(array $skus): ?Response
    {
        return $this->deliverChunked('sku', $skus);
    }

    /**
     * Deliver one entity of any registered event to a single webhook, signed, SSRF-guarded and logged like products.
     *
     * @param  array<string, mixed>  $data  The entity body, sent as the only element of the envelope's `data` list.
     * @param  string|null  $code  Identifier written to the delivery log.
     * @param  string|null  $actor  Name written to the delivery log; defaults to the authenticated admin.
     */
    public function deliverEvent(Webhook $webhook, string $event, array $data, ?string $code = null, ?string $actor = null): ?Response
    {
        return $this->deliverEvents($webhook, $event, [['code' => $code, 'data' => $data, 'actor' => $actor]]);
    }

    /**
     * Deliver several entities of one registered event to a single webhook in one request, with a log row per entity.
     *
     * @param  list<array{code?: ?string, data: array<string, mixed>, actor?: ?string}>  $items  Each entity's body, its
     *                                                                                           log identifier and the name
     *                                                                                           logged as its author.
     */
    public function deliverEvents(Webhook $webhook, string $event, array $items): ?Response
    {
        if ($items === []) {
            return null;
        }

        $envelope = [
            'event'         => $event,
            'timestamp'     => now()->toDateTimeString(),
            'user_timezone' => $this->actingTimezone(),
        ];

        $payload = $envelope + ['data' => array_values(array_map(fn (array $item): array => $item['data'], $items))];

        return $this->deliver($webhook, $payload, null, $event, logWriter: function (int $status, ?int $httpCode, mixed $response) use ($webhook, $event, $items, $envelope): void {
            $fallbackActor = null;

            foreach ($items as $item) {
                $this->logsRepository->create([
                    'webhook_id' => $webhook->id,
                    'user'       => $item['actor'] ?? ($fallbackActor ??= $this->actingName()),
                    'sku'        => $item['code'] ?? null,
                    'event'      => $event,
                    'status'     => $status,
                    'http_code'  => $httpCode,
                    'extra'      => ['payload' => $envelope + ['data' => [$item['data']]], 'response' => $response],
                ]);
            }
        });
    }

    /**
     * Load and deliver products in bounded chunks so a large selection never
     * loads the whole set into memory or emits one oversized request body.
     *
     * @param  array<int, int|string>  $values
     */
    protected function deliverChunked(string $field, array $values, bool $computeChanges = true, string $event = self::EVENT_PRODUCT_UPDATED, bool $skipIfNoChanges = true): ?Response
    {
        $lastResponse = null;

        foreach (array_chunk($values, $this->batchChunkSize()) as $chunk) {
            $lastResponse = $this->sendBatch(
                $this->productRepository->findWhereIn($field, $chunk),
                $computeChanges,
                $event,
                $skipIfNoChanges,
            );
        }

        return $lastResponse;
    }

    /**
     * Max products loaded and delivered per webhook request.
     */
    protected function batchChunkSize(): int
    {
        return 100;
    }

    /**
     * Build a single-product payload and deliver it to each subscribed webhook.
     */
    protected function fanOutSingle(Product $product, array $productChanges, string $event): ?Response
    {
        $webhooks = $this->webhookRepository->getActiveForEvent($event);

        if ($webhooks->isEmpty()) {
            return null;
        }

        $product = $product->withoutRelations();
        $this->loadVariantRelations(new EloquentCollection([$product]));

        $payload = [
            'event'         => $event,
            'timestamp'     => now()->toDateTimeString(),
            'user_timezone' => $this->actingTimezone(),
            'data'          => [
                $this->normalizeWebhookData($product, $productChanges),
            ],
        ];

        $lastResponse = null;

        foreach ($webhooks as $webhook) {
            $lastResponse = $this->deliver($webhook, $payload, $product->sku, $event);
        }

        return $lastResponse;
    }

    /**
     * Internal helper to send a collection of products as a single batch
     * payload to each subscribed webhook.
     */
    protected function sendBatch($products, bool $computeChanges = true, string $event = self::EVENT_PRODUCT_UPDATED, bool $skipIfNoChanges = true): ?Response
    {
        $webhooks = $this->webhookRepository->getActiveForEvent($event);

        if ($webhooks->isEmpty()) {
            return null;
        }

        $selected = new EloquentCollection;
        $changesById = [];
        $remainingBytes = null;
        $createdChanges = $computeChanges && $event === self::EVENT_PRODUCT_CREATED
            ? $this->importedVariantChanges($products)
            : [];

        foreach ($products as $product) {
            $productChanges = match (true) {
                ! $computeChanges                      => [],
                $event === self::EVENT_PRODUCT_CREATED => $createdChanges[$product->id] ?? [],
                default                                => $this->getProductChangesForWebhook($product, $remainingBytes),
            };

            if ($skipIfNoChanges && $productChanges === []) {
                continue;
            }

            $selected->push($product);
            $changesById[$product->id] = $productChanges;
        }

        if ($changesById === []) {
            return null;
        }

        $this->loadVariantRelations($selected);

        $normalized = [];

        foreach ($selected as $product) {
            $normalized[] = $this->normalizeWebhookData($product, $changesById[$product->id]);
        }

        $payload = [
            'event'     => $event,
            'timestamp' => now()->toDateTimeString(),
            'data'      => $normalized,
        ];

        $lastResponse = null;

        foreach ($webhooks as $webhook) {
            $lastResponse = $this->deliver($webhook, $payload, null, $event, $products);
        }

        return $lastResponse;
    }

    /**
     * Deliver a payload to a single webhook: SSRF-guard, sign, send, log.
     *
     * @param  Collection|null  $batchProducts  When set, a
     *                                          log row is written per product.
     * @param  Closure(int, ?int, mixed): void|null  $logWriter  When set, writes the delivery logs instead.
     */
    protected function deliver(Webhook $webhook, array $payload, ?string $sku, string $event, $batchProducts = null, ?Closure $logWriter = null): ?Response
    {
        $pinned = SafeWebhookUrl::pinnedHttpOptions((string) $webhook->url);

        if ($pinned === null) {
            $safety = SafeWebhookUrl::validate($webhook->url);

            Log::warning('Webhook dispatch blocked — unsafe URL', [
                'webhook_id' => $webhook->id,
                'reason'     => $safety['reason'],
                'ip'         => $safety['ip'] ?? null,
            ]);

            return null;
        }

        $body = json_encode($payload);
        $exception = null;

        try {
            $response = Http::withOptions($pinned)
                ->withHeaders($this->buildHeaders($webhook, $event, $body))
                ->withBody($body, 'application/json')
                ->post($webhook->url);
        } catch (\Exception $e) {
            $response = null;
            $exception = $e;

            report($e);
        }

        $status = $response?->successful() ? 1 : 0;
        $httpCode = $response?->status() ?? ($exception?->getCode() ?: null);
        $logResponse = $this->normalizeResponseForLog($response ?? $exception);

        if ($logWriter instanceof Closure) {
            $logWriter($status, $httpCode, $logResponse);
        } elseif ($batchProducts !== null) {
            $this->storeBatchLogs($webhook, $batchProducts, $status, $httpCode, $event, $logResponse, $payload);
        } else {
            $this->storeLogs($webhook, $sku, $status, $httpCode, $event, $logResponse, $payload);
        }

        return $response;
    }

    /**
     * Outgoing headers for a delivery: custom headers plus, when a secret is
     * set, an HMAC-SHA256 signature so the receiver can verify authenticity.
     *
     * @return array<string, string>
     */
    protected function buildHeaders(Webhook $webhook, string $event, string $body): array
    {
        $headers = [
            'X-Unopim-Event'      => $event,
            'X-Unopim-Webhook-Id' => (string) $webhook->id,
        ];

        foreach ((array) $webhook->headers as $key => $value) {
            if (is_string($key) && $key !== '') {
                $headers[$key] = (string) $value;
            }
        }

        if (! empty($webhook->secret)) {
            $headers['X-Unopim-Signature'] = 'sha256='.hash_hmac('sha256', $body, (string) $webhook->secret);
        }

        return $headers;
    }

    protected function actingTimezone(): string
    {
        $admin = auth('admin')->user()
            ?? auth('api')->user()
            ?? request()->user('admin')
            ?? request()->user('api');

        return is_array($admin)
            ? ($admin['timezone'] ?? config('app.timezone'))
            : ($admin?->timezone ?? config('app.timezone'));
    }

    protected function actingName(): ?string
    {
        $admin = auth('admin')->user()
            ?? auth('api')->user()
            ?? request()->user('admin')
            ?? request()->user('api');

        return is_array($admin) ? ($admin['name'] ?? null) : ($admin?->name ?? null);
    }

    protected function storeLogs(Webhook $webhook, ?string $code, int $status, ?int $httpCode, string $event, $response = null, array $payload = []): void
    {
        $this->logsRepository->create([
            'webhook_id' => $webhook->id,
            'user'       => $this->actingName(),
            'sku'        => $code,
            'event'      => $event,
            'status'     => $status,
            'http_code'  => $httpCode,
            'extra'      => ['payload' => $payload, 'response' => $response],
        ]);
    }

    protected function storeBatchLogs(Webhook $webhook, $products, int $status, ?int $httpCode, string $event, $response = null, array $payload = []): void
    {
        $adminName = $this->actingName();

        $dataBySku = collect($payload['data'] ?? [])->keyBy(fn ($entry): ?string => $entry['sku'] ?? null);

        $envelope = array_diff_key($payload, ['data' => true]);

        foreach ($products as $product) {
            $sku = $product->sku ?? ($product['sku'] ?? null);

            $rowPayload = $payload === []
                ? []
                : $envelope + ['data' => array_values(array_filter([$dataBySku->get($sku)]))];

            $this->logsRepository->create([
                'webhook_id' => $webhook->id,
                'user'       => $adminName,
                'sku'        => $sku,
                'event'      => $event,
                'status'     => $status,
                'http_code'  => $httpCode,
                'extra'      => ['payload' => $rowPayload, 'response' => $response],
            ]);
        }
    }

    /**
     * Load variant metadata together after audit processing has refreshed the products.
     */
    private function loadVariantRelations(EloquentCollection $products): void
    {
        $products->loadMissing('parent.parent');
        $products->where('type', ProductType::Configurable->value)->loadMissing('variants:id,parent_id,sku,status');

        $roots = $products->map(fn (Product $product): Product => $this->rootProduct($product))
            ->where('type', ProductType::Configurable->value);

        $roots->loadMissing('variantStructure.axes.attribute:id,code');
        $roots->whereNull('variantStructure')->loadMissing('super_attributes');
    }

    /**
     * Group axis codes by hierarchy level, preserving configured positions within each level.
     */
    private function variantAxes(Product $root): array
    {
        if (! $root->variantStructure) {
            return ['level_1' => $root->super_attributes->pluck('code')->all()];
        }

        $planner = $this->variantStructurePlanner ??= resolve(VariantStructurePlanner::class);
        $axes = $planner->axisCodesByLevel($root->variantStructure);
        ksort($axes, SORT_NATURAL);

        return $axes;
    }

    /**
     * Build the payload entry of one product.
     *
     * `parent` is the SKU directly above the product, as in the API. A variant also carries
     * `root_parent`, the configurable at the top of its chain, which differs from `parent` under
     * a variant group, and `variant_axes`, the attribute codes grouped by level.
     */
    protected function normalizeWebhookData(Product $product, array $productChanges = []): array
    {
        $sku = $product->sku ?? ($product['sku'] ?? null);
        $type = $product->type ?? ($product['type'] ?? null);

        $normalized = [
            'id'      => $product->id,
            'status'  => (bool) ($product->status ?? ($product['status'])),
            'sku'     => $sku,
            'type'    => $type,
            'parent'  => $product->parent?->sku,
            'changes' => $productChanges,
        ];

        $root = $this->rootProduct($product);

        if ($product->parent) {
            $normalized['root_parent'] = $root->sku;
        }

        if ($root->type === ProductType::Configurable->value) {
            $normalized['variant_axes'] = $this->variantAxes($root);
        }

        if ($type === ProductType::Configurable->value) {
            $normalized['variants'] = $product->variants->map(fn ($variant): array => [
                'sku'    => $variant->sku,
                'status' => (bool) $variant->status,
            ])->toArray();
        }

        return $normalized;
    }

    /**
     * The product at the top of the given product's parent chain, or the product itself.
     */
    private function rootProduct(Product $product): Product
    {
        $depth = 0;

        while ($product->parent_id && $depth++ < 10 && $product->parent) {
            $product = $product->parent;
        }

        return $product;
    }

    private function normalizeResponseForLog($response): mixed
    {
        if ($response instanceof Response) {
            return [
                'status' => $response->status(),
                'body'   => $response->body(),
            ];
        }

        if ($response instanceof \Exception) {
            return [
                'status' => $response->getCode(),
                'error'  => $response->getMessage(),
            ];
        }

        return $response;
    }

    /**
     * Build creation diffs for imported variants without relying on audit records.
     *
     * Bulk inserts can store the SKU only in the product column. Supply it before
     * inheritance and template rendering so a child never inherits its parent's SKU.
     */
    private function importedVariantChanges(Collection $products): array
    {
        $variants = $products->whereNotNull('parent_id');

        if ($variants->isEmpty()) {
            return [];
        }

        $rows = $variants->map(function (Product $variant): array {
            $values = $variant->values ?? [];
            $values[AbstractType::COMMON_VALUES_KEY]['sku'] = $variant->sku;

            return ['id' => $variant->id, 'parent_id' => $variant->parent_id, 'values' => $values];
        });

        $rendered = $this->productValuesRenderer()->renderRows($rows);
        $changes = [];

        foreach ($variants as $variant) {
            $diff = ProductComparer::compareValues('[]', json_encode($rendered[$variant->id]));
            $changes[$variant->id] = $this->withCreationDetails($variant, $diff);
        }

        return $changes;
    }

    /**
     * Include the product identity and status in creation diffs.
     */
    private function withCreationDetails(Product $product, array $diff): array
    {
        $diff['added']['sku'] = $product->sku;
        $diff['added']['type'] = $product->type;
        $diff['added']['status'] = (bool) $product->status;

        return $diff;
    }

    /**
     * Build the product.created webhook diff with rendered variant values.
     *
     * The variant's resolved values already include inherited attributes.
     * Pass a null parent ID so the renderer skips a second ancestor lookup.
     */
    public function getCreatedProductChangesForWebhook(Product $product): array
    {
        $changes = $this->getProductChangesForWebhook($product);

        if ($changes === [] || empty($product->parent_id)) {
            return $changes;
        }

        $renderedValues = $this->productValuesRenderer()->renderRows([[
            'id'        => $product->id,
            'parent_id' => null,
            'values'    => $product->resolvedValues(),
        ]])[$product->id];

        $addedValues = ProductComparer::compareValues('[]', json_encode($renderedValues))['added'];

        $changes['added'] = array_merge($changes['added'] ?? [], $addedValues);

        return $changes;
    }

    /**
     * The diff a webhook should report for a product.
     *
     * The audit is the one written for this product during this request where there is
     * one, so a slow write cannot lose its payload. Queued batches have no such record
     * and fall back to the newest audit by id, still bounded by product freshness.
     */
    public function getProductChangesForWebhook(Product $product, ?int &$remainingBytes = null): array
    {
        $latestChanges = $this->recentProductAudits->for($product->getKey())
            ?? $product->audits()->orderByDesc('id')->first();

        if (! $latestChanges) {
            return [];
        }

        if (abs($product->updated_at->diffInMinutes(now())) > 60) {
            return [];
        }

        $oldRaw = $latestChanges->old_values ?? [];
        $newRaw = $latestChanges->new_values ?? [];

        [$oldRendered, $newRendered] = $this->renderAuditValues($product, [$oldRaw, $newRaw], $remainingBytes);

        $diff = ProductComparer::compare($oldRendered, $newRendered);

        if ($oldRendered !== $oldRaw || $newRendered !== $newRaw) {
            $diff['changed'] = $this->withSourceChanges(
                $diff['changed'],
                ProductComparer::compare($oldRaw, $newRaw)['changed'],
                $oldRendered,
                $newRendered,
            );
        }

        if ($latestChanges->event === 'created') {
            $product->refresh();

            return $this->withCreationDetails($product, $diff);
        }

        if (! empty($diff['added']) || ! empty($diff['removed']) || ! empty($diff['changed'])) {
            return $diff;
        }

        return [];
    }

    /**
     * Get the product values renderer instance.
     */
    protected function productValuesRenderer(): ProductValuesRenderer
    {
        return $this->productValuesRenderer ??= resolve(ProductValuesRenderer::class);
    }

    /**
     * Render the template sources in the audited product values, keeping only the keys the product owns.
     */
    protected function renderAuditValues(Product $product, array $audits, ?int &$remainingBytes = null): array
    {
        $rows = [];

        foreach ($audits as $index => $auditValues) {
            $values = $auditValues['values'] ?? null;

            $ownValues = is_string($values) && str_contains($values, '{{') ? json_decode($values, true) : null;

            if (is_array($ownValues)) {
                $rows[] = ['id' => $index, 'parent_id' => $product->parent_id, 'values' => $ownValues];
            }
        }

        if ($rows === []) {
            return $audits;
        }

        foreach ($this->productValuesRenderer()->renderOwnRows($rows, remainingBytes: $remainingBytes) as $index => $rendered) {
            $audits[$index]['values'] = json_encode($rendered);
        }

        return $audits;
    }

    /**
     * Add the rendered old and new values of every template source edit the rendered diff does not show.
     */
    protected function withSourceChanges(array $changed, array $sourceChanged, array $oldRendered, array $newRendered): array
    {
        $oldValues = json_decode((string) ($oldRendered['values'] ?? ''), true) ?: [];
        $newValues = json_decode((string) ($newRendered['values'] ?? ''), true) ?: [];

        foreach ($this->changedValuePaths($sourceChanged) as $path) {
            if (data_get($changed, $path) === null) {
                data_set($changed, $path, [
                    'old' => data_get($oldValues, $path),
                    'new' => data_get($newValues, $path),
                ]);
            }
        }

        return $changed;
    }

    /**
     * Get the value path of every attribute in the changed values of each scope.
     */
    protected function changedValuePaths(array $changed): array
    {
        $paths = [];

        foreach (array_keys($changed[AbstractType::COMMON_VALUES_KEY] ?? []) as $code) {
            $paths[] = [AbstractType::COMMON_VALUES_KEY, (string) $code];
        }

        foreach ([AbstractType::LOCALE_VALUES_KEY, AbstractType::CHANNEL_VALUES_KEY] as $section) {
            foreach ($changed[$section] ?? [] as $scope => $codes) {
                foreach (array_keys($codes) as $code) {
                    $paths[] = [$section, (string) $scope, (string) $code];
                }
            }
        }

        foreach ($changed[AbstractType::CHANNEL_LOCALE_VALUES_KEY] ?? [] as $channel => $locales) {
            foreach ($locales as $locale => $codes) {
                foreach (array_keys($codes) as $code) {
                    $paths[] = [AbstractType::CHANNEL_LOCALE_VALUES_KEY, (string) $channel, (string) $locale, (string) $code];
                }
            }
        }

        return $paths;
    }
}
