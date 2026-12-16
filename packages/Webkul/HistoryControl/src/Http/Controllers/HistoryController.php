<?php

namespace Webkul\HistoryControl\Http\Controllers;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use OwenIt\Auditing\Contracts\Audit;
use Webkul\Attribute\Models\AttributeFamilyGroupMapping;
use Webkul\Attribute\Models\AttributeGroupProxy;
use Webkul\HistoryControl\DataGrids\HistoryDataGrid;
use Webkul\HistoryControl\Interfaces\HistoryPresenterInterface;
use Webkul\HistoryControl\Interfaces\PresentableHistoryInterface;
use Webkul\HistoryControl\Repositories\AuditRepository;
use Webkul\Measurement\Models\MeasurementUnitConversion;
use Webkul\Measurement\Presenters\UnitsPresenter;

class HistoryController extends Controller
{
    public function get(string $entityName, int $id)
    {
        if (request()->ajax()) {
            return resolve(HistoryDataGrid::class)->setEntityName($entityName)->setEntityId($id)->toJson();
        }
    }

    public function getHistoryView(string $entityName, int $id): void
    {
        // Your code here
    }

    public function getVersionHistoryView(string $entityName, int $id, int $versionId): JsonResponse
    {
        $versionData = resolve(AuditRepository::class)->getVersionDataByNameIdVersionId($entityName, $id, $versionId);

        $normalizedData = $this->normalize($versionData);

        return new JsonResponse($normalizedData);
    }

    /**
     * Normalized the data
     *
     *  [
     *      'version'   => '1',
     *      'dateTime'  => 'Thu, 30-05-2024 12:57:59 (8 hours ago)',
     *      'user'      => 'Example',
     *      'versionHistory' => [
     *          [
     *              'name'      => 'Name',
     *              'old'       => 'Default',
     *              'new'       => 'Bottle New',
     *          ],
     *          [
     *              'name'      => 'Root Category',
     *              'old'       => '\'\'',
     *              'new'       => 'Root',
     *          ],
     * ],
     */
    protected function normalize(Collection $items): array
    {
        $normalizedData = [
            'version'        => null,
            'dateTime'       => null,
            'user'           => null,
            'versionHistory' => [],
        ];

        $first = $items->first();

        if (! $first) {
            return $normalizedData;
        }

        $normalizedData['version'] = $first->version_id;
        $normalizedData['dateTime'] = core()->formatDateWithTimeZone($first->updated_at, 'D, d-m-Y H:i:s');
        $normalizedData['user'] = $first->user;

        $items = $items->values();
        $entries = $items->map($this->entriesFor(...))->all();
        $rowsPerName = array_count_values(array_merge([], ...array_map(array_keys(...), $entries)));
        $primary = $this->primaryIndex($items);
        $codes = $this->recordCodes($items);
        $parentCodes = $this->parentCodes($items, $codes);
        $groupCodes = $this->attributeGroupCodes($items);
        $usedNames = $rowsPerName;

        foreach ($items as $index => $item) {
            foreach ($entries[$index] as $field => $entry) {
                $name = $field;

                if ($rowsPerName[$field] > 1 && $index !== $primary) {
                    $label = $this->relatedLabel($item, $field, $parentCodes, $groupCodes);
                    $name = "{$label}: {$field}";
                    $occurrence = 1;

                    while (isset($usedNames[$name])) {
                        $occurrence++;
                        $name = "{$label} ({$occurrence}): {$field}";
                    }

                    $usedNames[$name] = true;
                    $entry['name'] = $name;
                }

                $entry['key'] = $item->id.':'.$field;
                $normalizedData['versionHistory'][$name] = $entry;
            }
        }

        $normalizedData['versionHistory'] = array_filter(
            $normalizedData['versionHistory'],
            fn (array $entry): bool => ! empty($entry['old']) || ! empty($entry['new'])
        );

        return $normalizedData;
    }

    /**
     * Resolve the group codes for mappings in this version in one query.
     */
    protected function attributeGroupCodes(Collection $items): array
    {
        $groupIds = $items
            ->filter(fn (Audit $item): bool => is_a($item->auditable_type, AttributeFamilyGroupMapping::class, true))
            ->map(fn (Audit $item): ?string => $this->recordValue($item, 'attribute_group_id'))
            ->filter()
            ->unique()
            ->values();

        return $groupIds->isEmpty() ? [] : AttributeGroupProxy::query()
            ->whereKey($groupIds->all())
            ->pluck('code', 'id')
            ->all();
    }

    /**
     * Qualify a repeated field with the group, translation or conversion it belongs to.
     */
    protected function relatedLabel(Audit $item, string $field, array $parentCodes, array $groupCodes): string
    {
        if (is_a($item->auditable_type, AttributeFamilyGroupMapping::class, true)) {
            $group = $groupCodes[$this->recordValue($item, 'attribute_group_id')] ?? null;

            if ($group !== null) {
                return $group;
            }
        }

        $label = $this->recordValue($item, 'code')
            ?? $this->recordValue($item, 'sku')
            ?? $this->recordValue($item, 'name')
            ?? $parentCodes[$item->auditable_type.'#'.$item->auditable_id]
            ?? Str::headline(class_basename($item->auditable_type));

        $locale = $this->recordValue($item, 'locale');

        if ($locale !== null && ! str_ends_with($field, "({$locale})")) {
            return "{$label} ({$locale})";
        }

        if (is_a($item->auditable_type, MeasurementUnitConversion::class, true)) {
            $operator = $this->recordValue($item, 'operator');
            $value = $this->recordValue($item, 'value');
            $operation = trim(($operator === null ? '' : UnitsPresenter::operatorLabel($operator)).' '.$value);

            if ($operation !== '') {
                return "{$label} ({$operation})";
            }
        }

        return $label;
    }

    /**
     * Build the history entries of one audit row, keyed by field name.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function entriesFor(Audit $item): array
    {
        $entries = [];
        $oldValues = $item->old_values;
        $newValues = $item->new_values;

        foreach ($this->getPresenters($item) as $fieldName => $presenter) {
            if (
                (
                    ! empty($oldValues[$fieldName])
                    || ! empty($newValues[$fieldName])
                )
                && in_array(HistoryPresenterInterface::class, class_implements($presenter))
            ) {
                $presentedValues = $presenter::representValueForHistory(
                    oldValues: ($oldValues[$fieldName] ?? []),
                    newValues: ($newValues[$fieldName] ?? []),
                    fieldName: $fieldName
                );

                if (! empty($presentedValues)) {
                    $entries += $presentedValues;

                    unset($oldValues[$fieldName]);

                    unset($newValues[$fieldName]);
                }
            }
        }

        foreach (['old' => $oldValues, 'new' => $newValues] as $side => $values) {
            foreach ($values as $locale => $value) {
                if (! is_array($value)) {
                    $entries[$locale][$side] = $value;
                    $entries[$locale]['name'] = $locale;

                    continue;
                }

                foreach ($value as $name => $localeValue) {
                    if ($locale !== 'common') {
                        $name .= ' ('.$locale.')';
                    }

                    $entries[$name][$side] = is_array($localeValue) ? implode(', ', $localeValue) : $localeValue;
                    $entries[$name]['name'] = $name;
                }
            }
        }

        return $entries;
    }

    /**
     * Map the foreign key that would point at each audited record to that record's code.
     *
     * @return array<string, array<int|string, string>>
     */
    protected function recordCodes(Collection $items): array
    {
        $codes = [];

        foreach ($items as $item) {
            $code = $this->recordValue($item, 'code');

            if ($code !== null && $item->auditable_type) {
                $codes[Str::snake(class_basename($item->auditable_type)).'_id'][$item->auditable_id] = $code;
            }
        }

        return $codes;
    }

    /**
     * Get the index of the audit row written for the history entity itself, whose fields keep
     * their plain names, or null when the version holds only related records.
     */
    protected function primaryIndex(Collection $items): ?int
    {
        $rowsPerType = $items->countBy('auditable_type');

        $index = $items->search(fn (Audit $item): bool => (int) $item->auditable_id === (int) $item->history_id
            && $rowsPerType[$item->auditable_type] === 1);

        return $index === false ? null : $index;
    }

    /**
     * Get, for each audit row without a code of its own, the code of the record in the same
     * version it belongs to, loading the audited records with one query per model.
     *
     * @param  array<string, array<int|string, string>>  $codes
     * @return array<string, string>
     */
    protected function parentCodes(Collection $items, array $codes): array
    {
        $parentCodes = [];

        $rows = $items->filter(fn (Audit $item): bool => $this->recordValue($item, 'code') === null
            && is_string($item->auditable_type)
            && is_subclass_of($item->auditable_type, Model::class));

        foreach ($rows->groupBy('auditable_type') as $typeRows) {
            $type = $typeRows->first()->auditable_type;

            foreach ($type::query()->whereKey($typeRows->pluck('auditable_id')->all())->get() as $record) {
                foreach ($record->getAttributes() as $column => $value) {
                    if (is_scalar($value) && isset($codes[$column][$value])) {
                        $parentCodes[$type.'#'.$record->getKey()] = $codes[$column][$value];

                        break;
                    }
                }
            }
        }

        return $parentCodes;
    }

    /**
     * Get a scalar value an audit row recorded for a column, new value first.
     */
    protected function recordValue(Audit $item, string $column): ?string
    {
        $value = $item->new_values[$column] ?? $item->old_values[$column] ?? null;

        return is_scalar($value) && $value !== '' ? (string) $value : null;
    }

    public function restoreHistory(string $entityName, int $id): void
    {
        // Your code here
    }

    public function deleteHistory(string $entityName, int $id): void
    {
        // Your code here
    }

    /**
     * Gets any value Presenters for columns that may need different way to normalize history data
     */
    private function getPresenters(Audit $item): array
    {
        if (
            in_array(PresentableHistoryInterface::class, class_implements($item->auditable_type))
        ) {
            return $item->auditable_type::getPresenters();
        }

        return [];
    }
}
