<?php

namespace Webkul\SmartImport\Services;

use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Webkul\SmartImport\Analysis\ColumnProfiler;
use Webkul\SmartImport\Catalog\Targets;
use Webkul\SmartImport\Checks\ChangeCheck;
use Webkul\SmartImport\Models\SmartImportRow;
use Webkul\SmartImport\Models\SmartImportRun;

/**
 * Puts a run into words for the screens and the report.
 */
class RunPresenter
{
    protected const int PREVIEW_FIELDS = 4;

    protected const array MAPPING_PROBLEMS = ['axis_missing', 'axis_unusable', 'children_unknown', 'column_missing', 'contradiction', 'not_in_family', 'no_variants', 'type_differs', 'wrong_level'];

    protected const array AXIS_PROBLEMS = ['axis_missing', 'axis_unusable', 'variants_alike'];

    protected const array CATALOG_PROBLEMS = ['currency_differs', 'family_unknown', 'parent_missing', 'related_unknown', 'several_options', 'unknown_category', 'unknown_option'];

    /**
     * Notes of values an import writes over, shown apart from the problems.
     */
    public const array CHANGE_PROBLEMS = ChangeCheck::CODES;

    /**
     * Resolve mapping targets and saved answers for the review screens and reports.
     */
    public function __construct(
        protected Targets $targets,
        protected DefinitionBuilder $definitions,
    ) {}

    /**
     * Fields a run can fill, with their names.
     *
     * @return list<array<string, mixed>>
     */
    public function targets(SmartImportRun $run): array
    {
        return $this->targets->all($run->definition['defaults']['family'] ?? '');
    }

    /**
     * How a column came to be mapped, in words, and whether the match is a guess to check.
     *
     * @return array{reason: string, label: string, guess: bool}|null
     */
    public function match(SmartImportRun $run, string $column): ?array
    {
        $reason = $run->analysis['matches'][$column] ?? null;

        if ($reason === null) {
            return null;
        }

        $key = 'smart-import::app.matches.'.$reason;

        return [
            'reason' => $reason,
            'label'  => trans()->has($key) ? trans($key) : trans('smart-import::app.matches.other'),
            'guess'  => in_array($reason, config('smart_import.guesses', []), true),
        ];
    }

    /**
     * Index the current family's display labels by mapping target.
     *
     * @return array<string, string>
     */
    public function labels(SmartImportRun $run): array
    {
        return array_column($this->targets($run), 'label', 'id');
    }

    /**
     * Format a staged problem or value change for the admin reviewing the run.
     *
     * @param  array<string, mixed>  $problem
     * @param  array<string, string>  $labels
     */
    public function describe(array $problem, array $labels): string
    {
        $isChange = $problem['code'] === ChangeCheck::CODE && isset($problem['new']);
        $column = $this->columnLabel((string) ($problem['column'] ?? ''), $labels);

        $text = trans($isChange ? 'smart-import::app.changes.row' : 'smart-import::app.problems.'.$problem['code'], [
            'column' => isset($problem['scope']) ? "{$column} ({$problem['scope']})" : $column,
            'value'  => $problem['value'] ?? '',
            'new'    => $problem['new'] ?? '',
            'count'  => $problem['count'] ?? '',
        ]);

        return isset($problem['value']) ? $text : (string) preg_replace('/[\s:：]+[.。]?$/u', '.', $text);
    }

    /**
     * Name of a column of the import file, with the currency of a price.
     *
     * @param  array<string, string>  $labels
     */
    public function columnLabel(string $column, array $labels): string
    {
        [$code, $currency] = array_pad(explode(' (', $column, 2), 2, null);

        return isset($labels[$code]) ? $labels[$code].($currency === null ? '' : " ({$currency}") : $column;
    }

    /**
     * Problems of a run, each with how it can be solved on the screen: option, text or null.
     *
     * @return list<array<string, mixed>>
     */
    public function problems(SmartImportRun $run): array
    {
        $targets = array_column($this->targets($run), null, 'id');
        $labels = array_column($targets, 'label', 'id');
        $mapped = array_column($run->definition['targets'] ?? [], 'to');
        $hasAxis = $mapped !== [] && array_intersect($mapped, $this->definitions->axes($run->definition['defaults']['family'] ?? '')) !== [];

        return array_map(function (array $problem) use ($run, $targets, $labels, $hasAxis): array {
            $target = $targets[explode(' (', (string) ($problem['column'] ?? ''), 2)[0]] ?? null;

            return [
                ...$problem,
                'label'        => $this->describe($problem, $labels),
                'attribute_id' => $target['key'] ?? null,
                'solution'     => $this->solution($problem, $target),
                'mappable'     => $problem['code'] === 'required_missing' && ! $this->isMapped($run, (string) $problem['column']),
                'advice'       => $problem['code'] === 'axis_missing' && ! $hasAxis ? 'file' : $this->advice($problem),
                'focus'        => in_array($problem['code'], self::AXIS_PROBLEMS, true) ? 'axes' : ($target['id'] ?? null),
            ];
        }, array_values(array_filter($run->totals['problems'] ?? [], fn (array $problem): bool => ! in_array($problem['code'], self::CHANGE_PROBLEMS, true))));
    }

    /**
     * Columns the run changes on existing products, a price once per currency, with how many products each, most changed first.
     * Products changing more fields than a row notes are counted last, under other fields.
     *
     * @return list<array{column: string, label: string, count: int}>
     */
    public function changes(SmartImportRun $run): array
    {
        $counts = [];
        $more = 0;

        foreach ($run->totals['problems'] ?? [] as $problem) {
            $column = (string) ($problem['column'] ?? '');

            if ($problem['code'] === ChangeCheck::CODE) {
                $counts[$column] = ($counts[$column] ?? 0) + (int) $problem['rows'];
            } elseif ($problem['code'] === ChangeCheck::MORE) {
                $more += (int) $problem['rows'];
            }
        }

        arsort($counts);

        $labels = $this->labels($run);

        $changes = array_map(fn (int|string $column, int $count): array => [
            'column' => (string) $column,
            'label'  => $this->columnLabel((string) $column, $labels),
            'count'  => $count,
        ], array_keys($counts), $counts);

        if ($more > 0) {
            $changes[] = ['column' => ChangeCheck::MORE, 'label' => trans('smart-import::app.changes.more'), 'count' => $more];
        }

        return $changes;
    }

    /**
     * Columns of the file a missing field can be taken from.
     *
     * @return list<array{id: string, label: string}>
     */
    public function sources(SmartImportRun $run): array
    {
        $columns = array_filter($run->analysis['columns'] ?? [], fn (array $column): bool => $column['filled'] > 0);

        return array_values(array_map(fn (array $column): array => [
            'id'    => $column['column'],
            'label' => $column['column'].' ('.mb_strimwidth((string) ($column['samples'][0] ?? ''), 0, 40, '…').')',
        ], $columns));
    }

    /**
     * Answers given earlier, in the shape of the problems they solve.
     *
     * @return list<array<string, mixed>>
     */
    public function answers(SmartImportRun $run): array
    {
        $targets = array_column($this->targets($run), null, 'id');
        $labels = array_column($targets, 'label', 'id');
        $answers = [];

        foreach ($run->definition['defaults']['values'] ?? [] as $column => $answer) {
            $answers[] = ['column' => (string) $column, 'code' => 'required_missing', 'solution' => 'text', 'answer' => $answer];
        }

        foreach ($run->definition['values'] ?? [] as $column => $choices) {
            foreach (isset($targets[$column]['key']) ? $choices : [] as $value => $answer) {
                $answers[] = [
                    'column'       => (string) $column,
                    'value'        => (string) $value,
                    'code'         => $this->isList((string) $value) ? 'several_options' : 'unknown_option',
                    'solution'     => 'option',
                    'answer'       => $answer,
                    'attribute_id' => $targets[$column]['key'],
                ];
            }
        }

        return array_map(fn (array $answer): array => [...$answer, 'label' => $this->describe($answer, $labels)], $answers);
    }

    /**
     * Attributes shown beside the SKU of each row, by code.
     *
     * @return array<string, string>
     */
    public function previewFields(SmartImportRun $run): array
    {
        $codes = fn (array $columns): array => array_map(fn (int|string $column): string => explode(' (', (string) $column, 2)[0], $columns);

        $used = [
            ...array_column($run->definition['targets'] ?? [], 'to'),
            ...$codes(array_keys(array_filter($run->definition['defaults']['values'] ?? []))),
        ];

        $fields = array_column(
            array_filter($this->targets($run), fn (array $target): bool => $target['kind'] === 'attribute' && in_array($target['id'], $used, true)),
            'label',
            'id',
        );

        $usual = array_flip(array_filter(config('smart_import.preview', []), fn (string $code): bool => isset($fields[$code])));

        return array_slice([...array_intersect_key([...$usual, ...$fields], $usual), ...$fields], 0, self::PREVIEW_FIELDS);
    }

    /**
     * Labels, in the run's locale, of the options the given rows choose, by attribute and option code.
     *
     * @param  Collection<int, SmartImportRow>  $rows
     * @return array<string, array<string, string>>
     */
    public function optionLabels(SmartImportRun $run, Collection $rows): array
    {
        $fields = $rows->flatMap(fn (SmartImportRow $row): array => $row->fields ?? []);
        $codes = $fields->flatMap(fn (array $field): array => explode(',', (string) $field['value']))->map(fn (string $code): string => trim($code))->filter()->unique()->values();

        if ($codes->isEmpty()) {
            return [];
        }

        $locale = (string) ($run->definition['defaults']['locale'] ?? app()->getLocale());
        $labels = [];

        $options = DB::table('attribute_options')
            ->join('attributes', 'attributes.id', '=', 'attribute_options.attribute_id')
            ->leftJoin('attribute_option_translations', function (JoinClause $join) use ($locale): void {
                $join->on('attribute_option_translations.attribute_option_id', '=', 'attribute_options.id')
                    ->where('attribute_option_translations.locale', $locale);
            })
            ->whereIn('attributes.type', ['select', 'multiselect'])
            ->whereIn('attributes.code', $fields->pluck('to')->unique()->values())
            ->whereIn('attribute_options.code', $codes)
            ->get(['attributes.code as attribute', 'attribute_options.code', 'attribute_option_translations.label']);

        foreach ($options as $option) {
            $labels[$option->attribute][$option->code] = (string) ($option->label ?: $option->code);
        }

        return $labels;
    }

    /**
     * Values a row will be imported with; a variant takes what it lacks from its parent. Chosen options show by label when known.
     *
     * @param  array<string, array<string, string>>  $optionLabels
     * @return array<string, string>
     */
    public function values(SmartImportRun $run, SmartImportRow $row, ?SmartImportRow $parent, array $optionLabels = []): array
    {
        $values = [];

        foreach ([$parent?->fields ?? [], $row->fields] as $fields) {
            $own = [];

            foreach ($fields as $field) {
                $value = isset($optionLabels[$field['to']])
                    ? implode(', ', array_map(fn (string $code): string => $optionLabels[$field['to']][trim($code)] ?? trim($code), explode(',', (string) $field['value'])))
                    : $field['value'];

                $own[$field['to']][] = trim($value.' '.($field['currency'] ?? ''));
            }

            $values = [...$values, ...$own];
        }

        foreach ($row->is_update ? [] : $run->definition['defaults']['values'] ?? [] as $column => $value) {
            [$code, $currency] = array_pad(explode(' (', (string) $column, 2), 2, null);

            $text = trim($value.' '.rtrim((string) $currency, ')'));

            $isFilled = $currency === null
                ? isset($values[$code])
                : array_any($values[$code] ?? [], fn (string $known): bool => str_ends_with($known, ' '.rtrim($currency, ')')));

            if ((string) $value !== '' && ! $isFilled) {
                $values[$code][] = $text;
            }
        }

        return array_map(fn (array $texts): string => mb_substr(implode(', ', $texts), 0, 120), $values);
    }

    protected function isMapped(SmartImportRun $run, string $field): bool
    {
        [$code, $currency] = array_pad(explode(' (', $field, 2), 2, null);
        $currency = $currency === null ? null : rtrim($currency, ')');

        return array_any(
            $run->definition['targets'] ?? [],
            fn (array $target): bool => $target['to'] === $code && ($currency === null || ($target['currency'] ?? $run->definition['defaults']['currency'] ?? null) === $currency),
        );
    }

    /**
     * Where a problem is solved: the mapping, the catalog or the file.
     *
     * @param  array<string, mixed>  $problem
     */
    protected function advice(array $problem): string
    {
        return match (true) {
            in_array($problem['code'], self::MAPPING_PROBLEMS, true)              => 'mapping',
            in_array($problem['code'], ['may_not_create', 'may_not_edit'], true)  => 'permission',
            in_array($problem['code'], self::CATALOG_PROBLEMS, true)              => 'catalog',
            default                                                               => 'file',
        };
    }

    protected function isList(string $value): bool
    {
        $separator = array_find(ColumnProfiler::SEPARATORS, fn (string $separator): bool => str_contains($value, $separator));

        return $separator !== null && count(array_filter(array_map(trim(...), explode($separator, $value)), fn (string $entry): bool => $entry !== '')) > 1;
    }

    /**
     * @param  array<string, mixed>  $problem
     * @param  array<string, mixed>|null  $target
     */
    protected function solution(array $problem, ?array $target): ?string
    {
        $isText = $target && ! $target['unique'] && in_array($target['type'], ['text', 'textarea', 'price', 'measurement'], true);

        return match (true) {
            in_array($problem['code'], ['unknown_option', 'several_options'], true) && isset($target['key']) => 'option',
            $problem['code'] === 'required_missing' && $isText                                               => 'text',
            default                                                                                          => null,
        };
    }
}
