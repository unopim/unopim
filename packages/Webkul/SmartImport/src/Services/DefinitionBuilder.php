<?php

namespace Webkul\SmartImport\Services;

use Illuminate\Validation\ValidationException;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\SmartImport\Catalog\ScopedName;
use Webkul\SmartImport\Catalog\Targets;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Recipe\Recipe;
use Webkul\SmartImport\Recipe\RecipeFactory;
use Webkul\SmartImport\Sources\NameSource;

/**
 * Turns the choices made on the mapping screen into a recipe definition.
 */
class DefinitionBuilder
{
    /**
     * Translate mapping choices and scoped column names into a validated recipe.
     */
    public function __construct(
        protected Targets $targets,
        protected RecipeFactory $recipes,
        protected NameSource $names,
        protected ScopedName $scoped,
    ) {}

    /**
     * Definition for what was chosen for each column of the file; a variant axis must be a mapped column.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function fromColumns(SmartImportRun $run, array $input): array
    {
        $chosen = $this->chosen($run, $input['columns'], $input['scopes'] ?? [], $input['family']);
        $mapped = array_column($chosen, 'to');
        $axes = array_intersect($this->axes($input['family']), $mapped);
        $unmapped = array_diff($input['axes'], $axes);

        if ($unmapped !== []) {
            $labels = array_column($this->targets->all($input['family']), 'label', 'id');

            throw ValidationException::withMessages([
                'axes' => trans('smart-import::app.errors.axis-not-mapped', [
                    'names' => implode(', ', array_map(fn (string $code): string => (string) ($labels[$code] ?? $code), $unmapped)),
                ]),
            ]);
        }

        $isGrouped = fn (array $targets): bool => array_intersect(['group', 'parent'], $targets) !== [];

        $picked = $input['axes'] === [] && $isGrouped($mapped) && ! $isGrouped(array_column($run->definition['targets'] ?? [], 'to'))
            ? config('smart_import.axes', [])
            : $input['axes'];

        return $this->build($run, [
            'targets'  => $chosen,
            'values'   => $run->definition['values'] ?? [],
            'defaults' => [...$run->definition['defaults'] ?? [], ...array_intersect_key($input, array_flip(['family', 'channel', 'locale', 'currency']))],
            'axes'     => array_values(array_intersect($picked, $axes)),
            'options'  => [
                ...$run->definition['options'] ?? [],
                'fill_group'         => $input['fill_group'],
                'skipped'            => $input['skipped'],
                'create_attributes'  => $input['create_attributes'],
                'only'               => $input['only'] ?? null,
                'media'              => $input['media'] ?? true,
                'created_attributes' => array_values(array_unique([...$run->definition['options']['created_attributes'] ?? [], ...$input['created'] ?? []])),
            ],
        ]);
    }

    /**
     * Definition for another attribute family: what it lacks goes, and columns named like its fields are mapped.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function forFamily(SmartImportRun $run, array $input): array
    {
        $kept = array_values(array_filter(
            $this->chosen($run, $input['columns'], $input['scopes'] ?? [], $input['family']),
            fn (array $target): bool => $this->targets->exists($input['family'], $target['to']),
        ));

        $columns = array_column($run->analysis['columns'] ?? [], 'column');
        $choices = array_column($kept, 'to', 'from');

        foreach ($this->names->match(array_column(array_filter($run->analysis['columns'] ?? [], fn (array $column): bool => $column['filled'] > 0), 'samples', 'column'), $input['family']) as $column => $target) {
            if (! isset($choices[$column]) && ! in_array((string) $column, $input['skipped'], true) && (! in_array($target, $choices, true) || $this->targets->isGallery($input['family'], $target))) {
                $choices[$column] = $target;
            }
        }

        return $this->fromColumns($run, [
            ...$input,
            'columns' => array_map(fn (int|string $column): ?string => $choices[$column] ?? null, $columns),
            'axes'    => array_values(array_intersect($input['axes'] ?? [], $this->axes($input['family']), $choices)),
        ]);
    }

    /**
     * Definition with the answers given to the problems found.
     *
     * @param  list<array{column: string, value?: string|null, option?: string|null, text?: string|null}>  $fixes
     * @return array<string, mixed>
     */
    public function withFixes(SmartImportRun $run, array $fixes, bool $leaveEmpty, bool $includeWarnings): array
    {
        $definition = $run->definition;
        $values = $definition['values'] ?? [];
        $defaults = $definition['defaults'];

        $targets = $this->plain($definition['targets']);

        $axes = $definition['variants']['axes'] ?? [];

        foreach ($fixes as $fix) {
            $column = $fix['column'];

            if (in_array($fix['from'] ?? null, array_column($run->analysis['columns'] ?? [], 'column'), true)) {
                $targets = $this->withSource($targets, $definition['defaults']['family'], $column, $fix['from']);
            }

            $value = $fix['value'] ?? '';
            $answer = $fix['option'] ?? $fix['text'] ?? '';

            if ($value === '') {
                $defaults['values'][$column] = $answer;
            } elseif ($answer !== '') {
                $values[$column][$value] = $answer;
            } elseif ($leaveEmpty && ! in_array($column, $axes, true)) {
                $values[$column][$value] = '';
            } elseif (($values[$column][$value] ?? '') !== '') {
                unset($values[$column][$value]);
            }
        }

        $defaults['values'] = array_filter($defaults['values'] ?? [], fn (?string $value): bool => (string) $value !== '');

        return $this->build($run, [
            'targets'  => $targets,
            'values'   => $values,
            'defaults' => $defaults,
            'axes'     => $axes,
            'options'  => [...$definition['options'] ?? [], 'include_warnings' => $includeWarnings],
        ]);
    }

    /**
     * Take a field, such as "price (EUR)", from a column too.
     *
     * @param  list<array<string, mixed>>  $targets
     * @return list<array<string, mixed>>
     */
    protected function withSource(array $targets, string $family, string $field, string $column): array
    {
        [$to, $currency] = array_pad(explode(' (', $field, 2), 2, null);

        if (! $this->targets->exists($family, $to)) {
            return $targets;
        }

        return [array_filter([
            'from'     => $column,
            'to'       => $to,
            'currency' => $currency === null ? null : rtrim($currency, ')'),
        ]), ...$targets];
    }

    /**
     * Attributes able to tell the variants of a family apart.
     *
     * @return list<string>
     */
    public function axes(string $family): array
    {
        return array_column(array_filter(
            $this->targets->all($family),
            fn (array $target): bool => in_array($target['type'], AttributeFamily::ALLOWED_VARIANT_OPTION_TYPES, true) && ! $target['per_locale'] && ! $target['per_channel'],
        ), 'id');
    }

    /**
     * Clean-up proposed for a column is kept while the column keeps its target.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function build(SmartImportRun $run, array $input): array
    {
        $current = $run->definition ?? [];
        $known = [];

        foreach ($current['targets'] ?? [] as $target) {
            $known[$target['from']."\n".$target['to']] = $target['transforms'] ?? [];
        }

        $decimals = array_column($run->analysis['columns'] ?? [], 'decimal', 'column');
        $samples = array_column($run->analysis['columns'] ?? [], 'samples', 'column');
        $separators = array_column($run->analysis['columns'] ?? [], 'separator', 'column');

        $targets = array_map(fn (array $target): array => [
            ...$target,
            'transforms' => $known[$target['from']."\n".$target['to']] ?? $this->targets->transforms($input['defaults']['family'], $target['to'], $decimals[$target['from']] ?? null, $samples[$target['from']] ?? [], $separators[$target['from']] ?? null),
            ...$this->targets->isGallery($input['defaults']['family'], $target['to']) ? ['join' => true] : [],
        ], $input['targets']);

        return $this->recipes->make([
            'version'  => Recipe::VERSION,
            'targets'  => $targets,
            'steps'    => $this->steps($current['steps'] ?? [], $input),
            'source'   => $current['source'] ?? [],
            'values'   => $input['values'] ?? [],
            'defaults' => $input['defaults'],
            'variants' => ['axes' => $input['axes'] ?? []],
            'options'  => $input['options'] ?? [],
        ])->toArray();
    }

    /**
     * Targets of the chosen columns; those the screen does not show stay: of unlisted columns, and second ones of a column.
     * A column keeps the scope chosen for it, else the one it had, else the one its name ends in.
     *
     * @param  array<int, string|null>  $columns  Target by position of the column
     * @param  array<int, array{locale?: string, channel?: string, currency?: string}>  $scopes  Scope chosen by position of the column
     * @return list<array<string, mixed>>
     */
    protected function chosen(SmartImportRun $run, array $columns, array $scopes, string $family): array
    {
        $listed = array_map(strval(...), array_column($run->analysis['columns'] ?? [], 'column'));
        $known = $this->plain($run->definition['targets'] ?? []);

        $shown = array_column($known, 'to', 'from');
        $targets = array_filter($known, fn (array $target): bool => ! in_array($target['from'], $listed, true));

        foreach ($listed as $index => $from) {
            $to = $columns[$index] ?? null;

            if ($to !== null) {
                $same = array_filter($known, fn (array $target): bool => $target['from'] === $from && $target['to'] === $to);

                $others = array_filter($known, fn (array $target): bool => $target['from'] === $from && ! in_array($target['to'], [$to, $shown[$from] ?? null, ...$columns], true));

                $scope = $scopes[$index] ?? null;

                $same = array_map(fn (array $target): array => $scope === null ? $target : [...array_diff_key($target, array_flip(ScopedName::KINDS)), ...$scope], $same)
                    ?: [['from' => $from, 'to' => $to, ...($scope ?? $this->scoped->of($from, $family, $to))]];

                array_push($targets, ...$others, ...$same);
            }
        }

        return array_values($targets);
    }

    /**
     * @param  list<array<string, mixed>>  $targets
     * @return list<array<string, mixed>>
     */
    protected function plain(array $targets): array
    {
        return array_map(fn (array $target): array => array_diff_key($target, ['transforms' => true]), $targets);
    }

    /**
     * A variant group stated only on its first row is repeated when the user says so.
     *
     * @param  list<array<string, mixed>>  $steps
     * @param  array<string, mixed>  $input
     * @return list<array<string, mixed>>
     */
    protected function steps(array $steps, array $input): array
    {
        $groups = array_column(array_filter($input['targets'], fn (array $target): bool => $target['to'] === 'group'), 'from');
        $fill = ['name' => 'fill_down', 'columns' => $groups];
        $others = array_values(array_filter($steps, fn (array $step): bool => $step != $fill));

        return $groups !== [] && ($input['options']['fill_group'] ?? false) ? [...$others, $fill] : $others;
    }
}
