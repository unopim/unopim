<?php

namespace Webkul\Completeness\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Webkul\Completeness\Jobs\BulkProductCompletenessJob;
use Webkul\Completeness\Jobs\ProductCompletenessJob;
use Webkul\Product\Repositories\ProductRepository;

#[Description('Recalculate product completeness based on various criteria (product, products list, family, or all).')]
#[Signature('unopim:completeness:recalculate 
                            {--family= : Recalculate for a specific attribute family ID}
                            {--product= : Recalculate for a specific product ID}
                            {--products=* : Recalculate for a list of product IDs. Multiple --products can be provided which will work as a list of IDs like --products=1 --products=2}
                            {--all : Recalculate for all products}')]
class RecalculateCompletenessCommand extends Command
{
    protected const BATCH_SIZE = 1000;

    public function __construct(
        protected ProductRepository $productRepository
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        if ($productId = $this->option('product')) {
            return $this->handleSingleProduct($productId);
        }

        if ($familyId = $this->option('family')) {
            return $this->handleFamily($familyId);
        }

        $productIds = $this->option('products');

        if (! empty($productIds)) {
            return $this->handleMultipleProducts($productIds);
        }

        if ($this->option('all')) {
            return $this->handleAllProducts();
        }

        return $this->handleFallback();
    }

    protected function handleSingleProduct($productId): int
    {
        $this->info("Dispatching completeness job for product ID: {$productId}");

        dispatch(new ProductCompletenessJob([$productId]));

        return Command::SUCCESS;
    }

    protected function handleFamily($familyId): int
    {
        $this->info("Dispatching completeness job for family ID: {$familyId}");

        dispatch(new BulkProductCompletenessJob([], $familyId));

        return Command::SUCCESS;
    }

    protected function handleMultipleProducts(array $productIds): int
    {
        $this->info('Dispatching completeness job for product IDs: '.implode(', ', $productIds));

        dispatch(new ProductCompletenessJob($productIds));

        return Command::SUCCESS;
    }

    protected function handleAllProducts(): int
    {
        $this->info('Dispatching completeness job for all products...');

        $this->productRepository
            ->select('id')
            ->orderBy('id')
            ->chunkById(self::BATCH_SIZE, function ($products): void {
                dispatch(new BulkProductCompletenessJob($products->pluck('id')->toArray()));
            });

        return Command::SUCCESS;
    }

    protected function handleFallback(): int
    {
        $this->error('No valid options provided. Please specify one of: --all, --family, --product, or --products.');

        if ($this->confirm('Do you want to recalculate completeness for all products?', false)) {
            return $this->handleAllProducts();
        }

        return Command::FAILURE;
    }
}
