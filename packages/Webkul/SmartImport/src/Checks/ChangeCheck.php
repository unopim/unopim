<?php

namespace Webkul\SmartImport\Checks;

use Illuminate\Support\Collection;
use Webkul\Attribute\Contracts\Attribute;
use Webkul\Product\Models\Product;
use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Catalog\Targets;
use Webkul\SmartImport\Contracts\RowCheck;
use Webkul\SmartImport\Models\SmartImportRow;
use Webkul\SmartImport\Publishing\LineBuilder;

/**
 * Notes each value of an existing product the import will write over with another one.
 */
class ChangeCheck implements RowCheck
{
    public const string CODE = 'value_changes';

    /**
     * One note for the changes of a row past the configured number.
     */
    public const string MORE = 'value_changes_more';

    /**
     * Notes of values an import writes over, kept apart from the problems.
     */
    public const array CODES = [self::CODE, self::MORE];

    protected const array OPTION_TYPES = ['select', 'multiselect', 'checkbox'];

    /**
     * Fields that are no attribute but live on the product, compared like attributes of this type.
     */
    protected const array PRODUCT_FIELDS = ['status' => 'boolean', 'categories' => 'multiselect'];

    /**
     * Characters of a value kept on the row, so a long text does not swell every row it changes.
     */
    protected const int VALUE_LENGTH = 200;

    /**
     * Use the publication line builder so the preview compares the values that will be written.
     */
    public function __construct(
        protected Catalog $catalog,
        protected LineBuilder $lines,
    ) {}

    /**
     * Record the existing values each accepted row would replace.
     */
    public function check(CheckContext $context, Collection $rows): void
    {
        $mediaTypes = $this->catalog->mediaTypes();
        $limit = max(0, (int) config('smart_import.changes.per_row', 20));

        foreach ($rows as $row) {
            $product = $context->product($row->sku);

            if (! $product instanceof Product || $this->isHeld($context, $row)) {
                continue;
            }

            $traits = array_filter($this->catalog->traits($context->family($row)), fn (array $trait): bool => ! in_array($trait['type'], $mediaTypes, true));
            $traits += array_map(fn (string $type): array => ['type' => $type, 'per_locale' => false, 'per_channel' => false], self::PRODUCT_FIELDS);
            $stored = $this->productFields($product);
            $noted = [];

            foreach ($this->lines->build($context, $row) as $line) {
                $current = [...$this->lines->currentLine($context, $row, $line['channel'], $line['locale']), ...$stored];

                foreach ($line as $column => $value) {
                    $code = $this->lines->attributeOf((string) $column);
                    $trait = $traits[$code] ?? null;

                    if ($trait === null || (in_array($code, Targets::STRUCTURAL, true) && ! isset(self::PRODUCT_FIELDS[$code]))) {
                        continue;
                    }

                    $scope = $this->scope($trait, $line['channel'], $line['locale']);
                    $key = $column."\n".$scope;

                    [$old, $new] = $trait['type'] === 'measurement'
                        ? [$this->measurement($current, $code), $this->measurement($line, $code)]
                        : [$current[$column] ?? '', $value];

                    if (isset($noted[$key]) || $old === '' || $new === '' || $this->comparable($trait, $old) === $this->comparable($trait, $new)) {
                        continue;
                    }

                    $noted[$key] = true;

                    if (count($noted) > $limit) {
                        continue;
                    }

                    $context->note($row, self::CODE, (string) $column, $this->shortened($old), [
                        'new'   => $this->shortened($new),
                        'scope' => $scope === '' ? null : $scope,
                    ]);
                }
            }

            if (count($noted) > $limit) {
                $context->note($row, self::MORE, details: ['count' => (string) (count($noted) - $limit)]);
            }
        }
    }

    /**
     * A row held back imports nothing, so it changes nothing.
     */
    protected function isHeld(CheckContext $context, SmartImportRow $row): bool
    {
        return array_any(
            [...$row->problems, ...$context->problemsOf($row)],
            fn (array $problem): bool => ($problem['level'] ?? CheckContext::HOLD) === CheckContext::HOLD,
        );
    }

    /**
     * Status and categories of a product in the columns of an import line, from the product already loaded.
     *
     * @return array<string, string>
     */
    protected function productFields(Product $product): array
    {
        $categories = $product->values['categories'] ?? [];

        return [
            'status'     => $product->status ? 'true' : 'false',
            'categories' => is_array($categories) ? implode(',', $categories) : '',
        ];
    }

    /**
     * Where a scoped value lives: its locale, and its channel when the catalog has more than one.
     *
     * @param  array{per_locale: bool, per_channel: bool}  $trait
     */
    protected function scope(array $trait, string $channel, string $locale): string
    {
        return implode(', ', array_filter([
            $trait['per_channel'] && count($this->catalog->channels()) > 1 ? $channel : null,
            $trait['per_locale'] ? $locale : null,
        ]));
    }

    /**
     * Amount and unit of a measurement together, as one value.
     *
     * @param  array<string, string>  $line
     */
    protected function measurement(array $line, string $code): string
    {
        return trim(($line[$code] ?? '').' '.($line["{$code}(unit)"] ?? ''));
    }

    /**
     * A value as the catalog tells it apart: amounts by number, booleans by truth, options by code in any case and order.
     *
     * @param  array{type: string, attribute?: Attribute}  $trait
     */
    protected function comparable(array $trait, string $value): string
    {
        $value = trim(str_replace("\r\n", "\n", $value));

        if ($trait['type'] === 'boolean') {
            $truth = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

            return $truth === null ? $value : ($truth ? 'true' : 'false');
        }

        if (in_array($trait['type'], self::OPTION_TYPES, true)) {
            $codes = array_unique(array_filter(array_map(fn (string $code): string => mb_strtolower(trim($code)), explode(',', $value))));

            sort($codes);

            return implode(',', $codes);
        }

        if ($this->isNumeric($trait)) {
            return implode(' ', array_map(fn (string $part): string => is_numeric($part) ? (string) (float) $part : $part, explode(' ', $value)));
        }

        return $value;
    }

    /**
     * @param  array{type: string, attribute?: Attribute}  $trait
     */
    protected function isNumeric(array $trait): bool
    {
        return in_array($trait['type'], ['price', 'measurement'], true)
            || in_array(($trait['attribute'] ?? null)?->validation, ['number', 'decimal'], true);
    }

    protected function shortened(string $value): string
    {
        return mb_strimwidth($value, 0, self::VALUE_LENGTH, '…');
    }
}
