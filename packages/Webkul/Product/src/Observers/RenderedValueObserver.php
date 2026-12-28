<?php

namespace Webkul\Product\Observers;

use Illuminate\Support\Facades\DB;
use Webkul\Product\Models\Product;
use Webkul\Product\Templates\RenderedValueIndexer;

class RenderedValueObserver
{
    /**
     * Render the template values of a created product once its transaction commits.
     */
    public function created(Product $product): void
    {
        $this->syncAfterCommit((int) $product->id);
    }

    /**
     * Render the template values of a product and its variants once its transaction commits, when its values or parent changed.
     */
    public function updated(Product $product): void
    {
        if ($product->wasChanged('parent_id') || $this->valuesChanged($product)) {
            $this->syncAfterCommit((int) $product->id);
        }
    }

    /**
     * Determine if the save changed a value of the product, ignoring a mere reorder of the keys.
     */
    protected function valuesChanged(Product $product): bool
    {
        return $product->wasChanged('values')
            && $this->sortedByKey((array) $product->getOriginal('values')) !== $this->sortedByKey((array) $product->values);
    }

    /**
     * Sort the array and each array inside it by key.
     */
    protected function sortedByKey(array $values): array
    {
        ksort($values);

        return array_map(fn (mixed $value): mixed => is_array($value) ? $this->sortedByKey($value) : $value, $values);
    }

    /**
     * Sync the stored template values of the product after the current transaction commits, right away outside one.
     */
    protected function syncAfterCommit(int $productId): void
    {
        DB::afterCommit(fn () => app(RenderedValueIndexer::class)->sync([$productId]));
    }
}
