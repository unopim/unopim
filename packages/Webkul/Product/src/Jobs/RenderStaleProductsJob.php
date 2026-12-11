<?php

namespace Webkul\Product\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Webkul\Product\Templates\RenderedValueIndexer;

class RenderStaleProductsJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    private const int MAX_CHUNKS = 5;

    public int $uniqueFor = 600;

    /**
     * Create a new job instance.
     */
    public function __construct()
    {
        $this->onQueue('system');
    }

    /**
     * Render the products whose stored template values are stale, queueing another run when more remain than one run renders.
     */
    public function handle(RenderedValueIndexer $indexer): void
    {
        if (config('elasticsearch.enabled')) {
            return;
        }

        for ($chunk = 1; $chunk <= self::MAX_CHUNKS; $chunk++) {
            $productIds = $indexer->staleProductIds(RenderedValueIndexer::CHUNK_SIZE);

            if ($productIds === []) {
                return;
            }

            $indexer->refresh($productIds);
        }

        if ($indexer->staleProductIds(1) !== []) {
            self::dispatch();
        }
    }
}
