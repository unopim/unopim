<?php

namespace Webkul\SmartImport\Checks;

use Webkul\Product\Models\Product;
use Webkul\SmartImport\Models\SmartImportRow;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Recipe\Recipe;

/**
 * One chunk of rows being checked.
 */
class CheckContext
{
    public const string HOLD = 'hold';

    public const string WARN = 'warn';

    /**
     * Worth telling, but no reason to leave the row out.
     */
    public const string NOTE = 'note';

    /**
     * @var array<int, list<array<string, mixed>>>
     */
    protected array $problems = [];

    /**
     * @param  array<string, Product>  $products  Existing products and parents by lower-case SKU
     * @param  array<string, SmartImportRow>  $parents  Parent rows in the file by SKU
     */
    public function __construct(
        public readonly SmartImportRun $run,
        public readonly Recipe $recipe,
        public readonly array $products,
        public readonly array $parents,
    ) {}

    public function product(?string $sku): ?Product
    {
        return $this->products[mb_strtolower((string) $sku)] ?? null;
    }

    public function hold(SmartImportRow $row, string $code, ?string $column = null, ?string $value = null): void
    {
        $this->report($row, self::HOLD, $code, $column, $value);
    }

    public function warn(SmartImportRow $row, string $code, ?string $column = null, ?string $value = null): void
    {
        $this->report($row, self::WARN, $code, $column, $value);
    }

    /**
     * A note may carry details of its own, such as the value the row brings and the scope it lands in.
     *
     * @param  array<string, string|null>  $details
     */
    public function note(SmartImportRow $row, string $code, ?string $column = null, ?string $value = null, array $details = []): void
    {
        $this->report($row, self::NOTE, $code, $column, $value, $details);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function problemsOf(SmartImportRow $row): array
    {
        return $this->problems[$row->id] ?? [];
    }

    public function family(SmartImportRow $row): string
    {
        return $row->value('attribute_family')
            ?? $this->product($row->sku)?->attribute_family?->code
            ?? $this->product($row->parent_sku)?->attribute_family?->code
            ?? (isset($this->parents[$row->parent_sku]) ? $this->parents[$row->parent_sku]->value('attribute_family') : null)
            ?? $this->recipe->defaults['family']
            ?? '';
    }

    /**
     * @param  array<string, string|null>  $details
     */
    protected function report(SmartImportRow $row, string $level, string $code, ?string $column, ?string $value, array $details = []): void
    {
        $this->problems[$row->id][] = array_filter(
            ['code' => $code, 'column' => $column, 'level' => $level, 'value' => $value, ...$details],
            fn (mixed $entry): bool => $entry !== null,
        );
    }
}
