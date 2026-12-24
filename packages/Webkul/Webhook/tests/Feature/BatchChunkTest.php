<?php

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Webkul\Product\Models\Product;
use Webkul\Webhook\Jobs\SendBulkProductWebhook;
use Webkul\Webhook\Listeners\Product as ProductListener;
use Webkul\Webhook\Models\Webhook;
use Webkul\Webhook\Services\WebhookService;

// Small chunk size to prove a large selection is delivered in bounded chunks, not one oversized request.
class ChunkedWebhookService extends WebhookService
{
    protected function batchChunkSize(): int
    {
        return 2;
    }
}

it('delivers a large batch in bounded chunks', function () {
    Http::fake(['*' => Http::response(['ok' => true], 200)]);

    Webhook::create([
        'name'      => 'Hook',
        'url'       => 'https://8.8.8.8/hook',
        'is_active' => true,
        'events'    => ['product.updated'],
    ]);

    $ids = collect(range(1, 5))
        ->map(fn (int $i): int => Product::factory()->simple()->create(['sku' => "CHUNK-{$i}"])->id)
        ->all();

    app(ChunkedWebhookService::class)->sendBatchForBulkEdit($ids);

    // 5 products / chunk size 2 => 3 chunks => 3 delivery requests to the webhook.
    Http::assertSentCount(3);
});

it('queues one creation snapshot per bounded batch and delivers each product once', function (): void {
    Http::fake(['*' => Http::response(['ok' => true], 200)]);
    Queue::fake([SendBulkProductWebhook::class])->serializeAndRestore();
    app()->bind(WebhookService::class, ChunkedWebhookService::class);

    Webhook::query()->update(['is_active' => false]);
    Webhook::create([
        'name'      => 'Import hook',
        'url'       => 'https://8.8.8.8/hook',
        'is_active' => true,
        'events'    => [WebhookService::EVENT_PRODUCT_CREATED],
    ]);

    $ids = Product::factory()->simple()->count(5)->create()->modelKeys();

    app(ProductListener::class)->afterBulkCreate($ids);

    Queue::assertPushed(SendBulkProductWebhook::class, 3);

    foreach (Queue::pushed(SendBulkProductWebhook::class) as $job) {
        $job->handle(app(WebhookService::class));
    }

    $batches = Http::recorded()->map(fn (array $pair): array => $pair[0]->data()['data']);

    expect($batches->map(fn (array $batch): int => count($batch))->all())->toBe([2, 2, 1])
        ->and($batches->collapse()->pluck('id')->all())->toEqualCanonicalizing($ids);
});
