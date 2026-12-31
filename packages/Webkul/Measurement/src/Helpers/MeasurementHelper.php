<?php

namespace Webkul\Measurement\Helpers;

use Webkul\Measurement\Repositories\AttributeMeasurementRepository;

class MeasurementHelper
{
    /**
     * Default for display_unit_symbol when the setting was never saved.
     */
    public const bool DEFAULT_DISPLAY_UNIT_SYMBOL = true;

    public function __construct(
        /**
         * Attribute measurement repository instance.
         */
        protected AttributeMeasurementRepository $attributeMeasurementRepository
    ) {}

    /**
     * Check whether the given attribute is measurement type.
     *
     * @param  mixed  $attribute
     */
    public function isMeasurementAttribute($attribute): bool
    {
        return $this->attributeMeasurementRepository
            ->getByAttributeId($attribute->id) !== null;
    }

    /**
     * Whether the attribute type carries a measurement family and default unit.
     *
     * Packages opt a type in by setting `measurement_backed` to true on its
     * `attribute_types` config entry.
     */
    public function isMeasurementBacked(?string $type): bool
    {
        if ($type === null || $type === '') {
            return false;
        }

        return (config('attribute_types')[$type]['measurement_backed'] ?? false) === true;
    }

    /**
     * Calculate base value using unit conversion rules.
     *
     * @param  mixed  $value
     * @param  string|null  $unitCode
     * @param  mixed  $family
     * @return float|int
     */
    public function calculateBaseValue($value, $unitCode, $family)
    {
        if (! $family || ! $unitCode) {
            return $value;
        }

        $units = $family->units ?? [];

        $unit = collect($units)->firstWhere('code', $unitCode);

        if (! $unit) {
            return $value;
        }

        $operations = $unit['convert_from_standard'] ?? [];

        $baseValue = (float) $value;

        foreach (array_reverse($operations) as $op) {

            $val = (float) ($op['value'] ?? 0);

            $operator = $op['operator'] ?? null;

            if (
                in_array($operator, ['mul', 'div'])
                && $val == 0
            ) {
                continue;
            }

            switch ($operator) {

                case 'mul':
                    $baseValue /= $val;
                    break;

                case 'div':
                    $baseValue *= $val;
                    break;

                case 'add':
                    $baseValue -= $val;
                    break;

                case 'sub':
                    $baseValue += $val;
                    break;
            }
        }

        return $baseValue;
    }

    /**
     * Resolve the display label for a unit code.
     */
    public function getUnitLabel($unitCode, $attribute, ?string $locale = null)
    {
        $unit = $this->findAttributeUnit($unitCode, $attribute);

        if (! $unit) {
            return $unitCode;
        }

        return $this->getLabelFromUnit($unit, $locale) ?? $unitCode;
    }

    /**
     * Resolve the text shown or exported for a unit code: its symbol when the
     * display_unit_symbol setting is on and the unit has one, its label otherwise.
     *
     * @param  mixed  $unitCode
     * @param  mixed  $attribute
     * @param  bool|null  $displaySymbol  Pre-read setting, so per-row callers read it once.
     * @return mixed
     */
    public function getUnitDisplayLabel($unitCode, $attribute, ?string $locale = null, ?bool $displaySymbol = null)
    {
        $unit = $this->findAttributeUnit($unitCode, $attribute);

        if (! $unit) {
            return $unitCode;
        }

        return $this->formatUnitLabel($unit, $this->getLabelFromUnit($unit, $locale) ?? $unitCode, $displaySymbol);
    }

    /**
     * Choose between a unit's symbol and the given label according to the
     * display_unit_symbol setting, keeping the label when the unit has no symbol.
     *
     * @param  bool|null  $displaySymbol  Pre-read setting, so per-row callers read it once.
     * @param  array<string, mixed>  $unit
     */
    public function formatUnitLabel(array $unit, string $label, ?bool $displaySymbol = null): string
    {
        $displaySymbol ??= $this->displaysUnitSymbol();

        $symbol = trim((string) ($unit['symbol'] ?? ''));

        return $displaySymbol && $symbol !== '' ? $symbol : $label;
    }

    /**
     * Whether measurement units are displayed by symbol instead of name.
     */
    public function displaysUnitSymbol(): bool
    {
        $value = core()->getConfigData('system.measurement.display_unit_symbol');

        return $value === null ? self::DEFAULT_DISPLAY_UNIT_SYMBOL : (bool) $value;
    }

    /**
     * Find a unit by code within the attribute's measurement family.
     *
     * @param  mixed  $unitCode
     * @param  mixed  $attribute
     */
    protected function findAttributeUnit($unitCode, $attribute): ?array
    {
        if (! $unitCode) {
            return null;
        }

        $attributeMeasurement = $this->attributeMeasurementRepository->getByAttributeId($attribute->id);

        if (! $attributeMeasurement || ! $attributeMeasurement->family) {
            return null;
        }

        return collect($attributeMeasurement->family->units ?? [])->firstWhere('code', $unitCode);
    }

    /**
     * Check whether the given unit value (code, symbol or label) resolves to a
     * real unit belonging to the attribute's measurement family.
     *
     * @param  mixed  $unitValue
     * @param  mixed  $attribute
     */
    public function isValidUnit($unitValue, $attribute, ?string $locale = null): bool
    {
        $attributeMeasurement = $this->attributeMeasurementRepository->getByAttributeId($attribute->id);

        if (! $attributeMeasurement || ! $attributeMeasurement->family || $unitValue === null || $unitValue === '') {
            return false;
        }

        $resolved = $this->resolveUnitCode($unitValue, $attribute, $locale);

        return collect($attributeMeasurement->family->units ?? [])
            ->contains(fn ($unit): bool => ($unit['code'] ?? null) === $resolved);
    }

    /**
     * Resolve a unit code from a code, symbol or label.
     *
     * An exact match wins over a case-insensitive one, because symbols such as
     * "MW" (megawatt) and "mW" (milliwatt) differ only in case.
     */
    public function resolveUnitCode($unitValue, $attribute, ?string $locale = null)
    {
        $attributeMeasurement = $this->attributeMeasurementRepository->getByAttributeId($attribute->id);

        if (! $attributeMeasurement || ! $attributeMeasurement->family || ! $unitValue) {
            return $unitValue;
        }

        $units = $attributeMeasurement->family->units ?? [];

        $exactValue = trim((string) $unitValue);

        return $this->findUnitCodeMatching($units, $exactValue, fn ($value): ?string => $value === null ? null : trim((string) $value), $locale)
            ?? $this->findUnitCodeMatching($units, $this->normalizeUnitValue($unitValue), $this->normalizeUnitValue(...), $locale)
            ?? $unitValue;
    }

    /**
     * Find the code of the first unit whose code, symbol or label equals the value once both are passed through $normalize.
     *
     * @param  callable(mixed): ?string  $normalize
     */
    protected function findUnitCodeMatching(iterable $units, ?string $value, callable $normalize, ?string $locale): ?string
    {
        foreach ($units as $unit) {
            $candidates = [$unit['code'] ?? null, $unit['symbol'] ?? null, ...$this->getUnitLabels($unit, $locale)];

            foreach ($candidates as $candidate) {
                if ($candidate !== null && $candidate !== '' && $normalize($candidate) === $value) {
                    return $unit['code'];
                }
            }
        }

        return null;
    }

    /**
     * Prepare standardized measurement value structure.
     *
     * @param  mixed  $value
     * @param  string|null  $unit
     * @param  mixed  $attribute
     */
    public function getMeasurementValueStructure($value, $unit, $attribute): array
    {
        $attributeMeasurement = $this->attributeMeasurementRepository->getByAttributeId($attribute->id);

        if (! $attributeMeasurement || ! $attributeMeasurement->family) {
            return [
                'value' => $value,
                'unit'  => $unit,
            ];
        }

        return $this->buildValueStructure(
            $value,
            $this->resolveUnitCode($unit, $attribute),
            $attributeMeasurement->family_code,
            $attributeMeasurement->family
        );
    }

    /**
     * Build the stored measurement structure from an already resolved family,
     * so callers holding a cached family avoid a repeat lookup.
     */
    public function buildValueStructure(mixed $value, ?string $unit, string $familyCode, $family): array
    {
        return [
            'unit'      => $unit,
            'amount'    => $this->applyPrecision($value, 'amount'),
            'family'    => $familyCode,
            'base_data' => $this->applyPrecision($this->calculateBaseValue($value, $unit, $family), 'base'),
            'base_unit' => $family->standard_unit,
            'symbol'    => $this->getUnitSymbol($unit, $family),
        ];
    }

    /**
     * Reduce a measurement value to the configured stored precision.
     */
    public function applyPrecision(mixed $value, string $type): string
    {
        $decimals = max(0, min(10, (int) $this->getPrecisionConfig(
            $type,
            $type === 'base' ? 6 : 4
        )));

        if ($this->getPrecisionConfig('strategy', 'round') === 'trim') {
            return $this->truncateDecimals($value, $decimals);
        }

        return number_format((float) $value, $decimals, '.', '');
    }

    /**
     * Discard the extra decimals toward zero on the decimal string rather than in
     * binary floating point, where 0.29 * 100 is 28.999999999999996 and floor()
     * would store 0.28 for a value that needed no truncation at all.
     */
    protected function truncateDecimals(mixed $value, int $decimals): string
    {
        $numeric = sprintf('%.'.($decimals + 6).'F', (float) $value);

        $isNegative = str_starts_with($numeric, '-');

        [$whole, $fraction] = array_pad(explode('.', ltrim($numeric, '-')), 2, '');

        $fraction = substr(str_pad($fraction, $decimals, '0'), 0, $decimals);

        $truncated = $whole.($decimals > 0 ? '.'.$fraction : '');

        if ($isNegative && trim($truncated, '0.') !== '') {
            return '-'.$truncated;
        }

        return $truncated;
    }

    /**
     * Read a measurement precision setting from the admin configuration,
     * falling back to the shipped default when it has never been saved.
     */
    protected function getPrecisionConfig(string $field, mixed $default): mixed
    {
        $value = core()->getConfigData("system.measurement.{$field}");

        return ($value === null || $value === '') ? $default : $value;
    }

    /**
     * Symbol configured for a unit within its measurement family.
     */
    public function getUnitSymbol(?string $unitCode, $family): ?string
    {
        if (! $unitCode || ! $family) {
            return null;
        }

        $unit = collect($family->units ?? [])->firstWhere('code', $unitCode);

        return $unit['symbol'] ?? null;
    }

    /**
     * Get the first available label for a unit.
     */
    protected function getLabelFromUnit(array $unit, ?string $locale = null): ?string
    {
        $labels = $this->getUnitLabels($unit, $locale);

        return $labels[0] ?? null;
    }

    /**
     * Get the unit labels ordered by locale preference.
     *
     * @param  array<string, mixed>  $unit
     */
    protected function getUnitLabels(array $unit, ?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $labels = $unit['labels'] ?? $unit['label'] ?? $unit['name'] ?? [];

        if (is_string($labels)) {
            return [$labels];
        }

        if (! is_array($labels)) {
            return [];
        }

        $orderedLabels = [];

        foreach (array_filter([$locale, 'en_US']) as $labelLocale) {
            if (! empty($labels[$labelLocale])) {
                $orderedLabels[] = $labels[$labelLocale];
            }
        }

        foreach ($labels as $label) {
            if (! empty($label)) {
                $orderedLabels[] = $label;
            }
        }

        return array_values(array_unique($orderedLabels));
    }

    /**
     * Normalise a unit value for comparison.
     */
    protected function normalizeUnitValue($value): ?string
    {
        if ($value === null) {
            return null;
        }

        return mb_strtolower(trim((string) $value));
    }
}
