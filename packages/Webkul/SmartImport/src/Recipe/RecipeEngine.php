<?php

namespace Webkul\SmartImport\Recipe;

use Webkul\SmartImport\Exceptions\CannotTransformException;

class RecipeEngine
{
    public function __construct(protected OperationRegistry $operations) {}

    /**
     * Convert source rows to UnoPim fields.
     *
     * @param  iterable<SourceRow>  $rows
     * @return iterable<ConvertedRow>
     */
    public function convert(Recipe $recipe, iterable $rows): iterable
    {
        foreach ($recipe->steps as $step) {
            $rows = $this->operations->step($step['name'])->apply($rows, $step);
        }

        foreach ($rows as $row) {
            yield $this->convertRow($recipe, $row);
        }
    }

    /**
     * Two sources giving one field different values are reported, never resolved by order.
     */
    protected function convertRow(Recipe $recipe, SourceRow $row): ConvertedRow
    {
        $fields = [];
        $problems = $this->relevantProblems($recipe, $row);

        foreach ($recipe->targets as $target) {
            if (! array_key_exists($target['from'], $row->values)) {
                $problems[] = ['code' => 'column_missing', 'column' => $target['from']];

                continue;
            }

            $source = Text::tidy((string) $row->values[$target['from']]);

            if (Text::isPlaceholder($source)) {
                continue;
            }
            $currency = $target['currency'] ?? $recipe->defaults['currency'] ?? '';

            if ($currency !== '' && in_array('number', array_column($target['transforms'] ?? [], 'name'), true) && StatedCurrency::differs($source, $currency)) {
                $problems[] = ['code' => 'currency_differs', 'column' => $target['to'], 'value' => $source];

                continue;
            }

            try {
                $value = $this->convertValue($recipe, $target, $source, $row->isNumber($target['from']));
            } catch (CannotTransformException) {
                $problems[] = ['code' => 'unclear_value', 'column' => $target['from']];

                continue;
            }

            if ($value === '') {
                continue;
            }

            $scope = [
                'to'       => $target['to'],
                'locale'   => $target['locale'] ?? null,
                'channel'  => $target['channel'] ?? null,
                'currency' => $target['currency'] ?? null,
            ];

            $key = json_encode($scope);

            if (isset($fields[$key]) && ($target['join'] ?? false)) {
                $fields[$key]['value'] .= "\n".$value;

                continue;
            }

            if (isset($fields[$key]) && mb_strtolower($fields[$key]['value']) !== mb_strtolower($value)) {
                $problems[] = ['code' => 'contradiction', 'column' => $target['from']];
            }

            $fields[$key] ??= [...$scope, 'value' => $value];
        }

        return new ConvertedRow($row->number, array_values($fields), $problems);
    }

    /**
     * Transforms learn whether the file stored the value as a number, which leaves no doubt about its decimal mark.
     *
     * @param  array{from: string, to: string, transforms?: list<array<string, mixed>>}  $target
     *
     * @throws CannotTransformException
     */
    protected function convertValue(Recipe $recipe, array $target, string $value, bool $isNumber = false): string
    {
        foreach ($target['transforms'] ?? [] as $transform) {
            if ($value === '') {
                return '';
            }

            $value = Text::trim($this->operations->transform($transform['name'])->apply($value, [...$transform, 'stored_number' => $isNumber]));
            $isNumber = false;
        }

        $matches = $recipe->values[$target['to']] ?? [];

        return array_key_exists($value, $matches) ? (string) $matches[$value] : $value;
    }

    /**
     * Cell problems in columns the recipe ignores do not matter.
     *
     * @return list<array{code: string, column: string|null}>
     */
    protected function relevantProblems(Recipe $recipe, SourceRow $row): array
    {
        $used = array_column($recipe->targets, 'from');

        return array_values(array_filter(
            $row->problems,
            fn (array $problem): bool => $problem['column'] === null || in_array($problem['column'], $used, true),
        ));
    }
}
