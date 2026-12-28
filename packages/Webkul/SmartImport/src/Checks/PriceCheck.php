<?php

namespace Webkul\SmartImport\Checks;

use Illuminate\Support\Collection;
use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Contracts\RowCheck;

class PriceCheck implements RowCheck
{
    /**
     * Use family metadata to identify price attributes independently of their codes.
     */
    public function __construct(
        protected Catalog $catalog
    ) {}

    /**
     * Warn on nonpositive prices and selling prices below cost in the same currency.
     */
    public function check(CheckContext $context, Collection $rows): void
    {
        $costAttributes = config('smart_import.cost_attributes', []);

        foreach ($rows as $row) {
            $traits = $this->catalog->traits($context->family($row));
            $costs = [];

            foreach ($row->fields as $field) {
                if (in_array($field['to'], $costAttributes, true)) {
                    $costs[$field['currency'] ?? ''] = (float) $field['value'];
                }
            }

            foreach ($row->fields as $field) {
                if (($traits[$field['to']]['type'] ?? null) !== 'price' || in_array($field['to'], $costAttributes, true)) {
                    continue;
                }

                if ((float) $field['value'] <= 0) {
                    $context->warn($row, 'price_zero', $field['to']);
                } elseif ((float) $field['value'] < ($costs[$field['currency'] ?? ''] ?? 0)) {
                    $context->warn($row, 'price_below_cost', $field['to'], $field['value']);
                }
            }
        }
    }
}
