<?php

namespace Webkul\AiAgent\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Webkul\AiAgent\Services\ProductAutoEnricher;

/**
 * Fills a newly created product's empty family attributes with AI, once.
 *
 * Dispatched by the product create listener when auto-enrichment is enabled.
 */
class AutoEnrichProductJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(
        protected int $productId,
        protected string $locale = 'en_US',
        protected string $channel = 'default',
        protected ?int $userId = null,
    ) {
        $this->queue = 'default';
    }

    public function handle(ProductAutoEnricher $enricher): void
    {
        $lock = Cache::lock("auto-enrich:{$this->productId}", $this->timeout);

        if (! $lock->get()) {
            return;
        }

        try {
            $enricher->enrich($this->productId, $this->channel, $this->locale, $this->userId);
        } finally {
            $lock->release();
        }
    }
}
