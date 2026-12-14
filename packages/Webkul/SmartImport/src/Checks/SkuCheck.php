<?php

namespace Webkul\SmartImport\Checks;

use Illuminate\Support\Collection;
use Webkul\Core\Rules\Sku;
use Webkul\SmartImport\Contracts\RowCheck;
use Webkul\SmartImport\Models\SmartImportRow;
use Webkul\SmartImport\Models\SmartImportRowProxy;

class SkuCheck implements RowCheck
{
    /**
     * Report problems of a chunk of rows on the context.
     */
    public function check(CheckContext $context, Collection $rows): void
    {
        $repeated = SmartImportRowProxy::query()
            ->where('run_id', $context->run->id)
            ->whereIn('sku_key', $rows->pluck('sku')->filter()->map(fn (string $sku): ?string => SmartImportRow::skuKey($sku))->unique()->values())
            ->groupBy('sku_key', 'scope')
            ->havingRaw('count(*) > 1')
            ->pluck('sku_key')
            ->flip();

        foreach ($rows as $row) {
            if ((string) $row->sku === '') {
                $context->hold($row, 'sku_missing', 'sku');

                continue;
            }

            if (! $this->isValid($row->sku)) {
                $context->hold($row, 'sku_invalid', 'sku', $row->sku);
            }

            if (isset($repeated[SmartImportRow::skuKey($row->sku)])) {
                $context->hold($row, 'sku_repeated', 'sku', $row->sku);
            }

            $product = $context->product($row->sku);

            if ($product && $product->sku !== $row->sku) {
                $context->hold($row, 'sku_letter_case', 'sku', $product->sku);
            }
        }
    }

    protected function isValid(string $sku): bool
    {
        return validator(['sku' => $sku], ['sku' => [new Sku]])->passes();
    }
}
