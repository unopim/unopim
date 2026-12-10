<?php

namespace Webkul\SmartImport\Checks;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Webkul\Core\Rules\Sku;
use Webkul\SmartImport\Contracts\RowCheck;
use Webkul\SmartImport\Models\SmartImportRow;

class SkuCheck implements RowCheck
{
    public function check(CheckContext $context, Collection $rows): void
    {
        $repeated = SmartImportRow::query()
            ->where('run_id', $context->run->id)
            ->whereIn(DB::raw('lower(sku)'), $rows->pluck('sku')->filter()->map(fn (string $sku): string => mb_strtolower($sku))->unique()->values())
            ->groupBy(DB::raw('lower(sku)'), 'scope')
            ->havingRaw('count(*) > 1')
            ->selectRaw('min(sku) as sku')
            ->pluck('sku')
            ->mapWithKeys(fn (string $sku): array => [mb_strtolower($sku) => true]);

        foreach ($rows as $row) {
            if ((string) $row->sku === '') {
                $context->hold($row, 'sku_missing', 'sku');

                continue;
            }

            if (! $this->isValid($row->sku)) {
                $context->hold($row, 'sku_invalid', 'sku', $row->sku);
            }

            if (isset($repeated[mb_strtolower($row->sku)])) {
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
