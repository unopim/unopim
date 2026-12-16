<?php

namespace Webkul\SmartImport\Services;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Webkul\SmartImport\Analysis\ColumnProfile;
use Webkul\SmartImport\Analysis\ColumnProfiler;
use Webkul\SmartImport\Analysis\DetectedTable;
use Webkul\SmartImport\Analysis\PairFinder;
use Webkul\SmartImport\Analysis\ScopeDetector;
use Webkul\SmartImport\Analysis\TableDetector;
use Webkul\SmartImport\Analysis\TableRows;
use Webkul\SmartImport\Contracts\RecipeCompleter;
use Webkul\SmartImport\Contracts\RecipeSource;
use Webkul\SmartImport\Exceptions\InvalidRecipeException;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Readers\ReaderFactory;
use Webkul\SmartImport\Recipe\OperationRegistry;
use Webkul\SmartImport\Recipe\RecipeFactory;
use Webkul\SmartImport\Recipe\SourceRow;
use Webkul\SmartImport\Sources\SavedRecipeSource;

/**
 * Reads an uploaded file and proposes how to map it.
 */
class RunAnalyser
{
    /**
     * Analyse supported file formats with the registered recipe operations and catalog defaults.
     */
    public function __construct(
        protected ReaderFactory $readers,
        protected TableDetector $detector,
        protected TableRows $rows,
        protected ColumnProfiler $profiler,
        protected RecipeFactory $recipes,
        protected RunDefaults $defaults,
        protected ScopeDetector $scopes,
        protected PairFinder $pairs,
        protected OperationRegistry $operations,
    ) {}

    /**
     * Persist the detected table, column profiles and proposed mapping for the selected sheet.
     */
    public function analyse(SmartImportRun $run, ?string $sheet = null): void
    {
        Event::dispatch('smart_import.analyse.before', $run);

        $reader = $this->readers->make(Storage::disk('private')->path($run->file_path));
        $table = $this->detector->detect($reader, $sheet);
        $steps = $this->pairs->find($table->columns, $this->rows->stream($reader, $table));
        $profiles = $this->profiler->profile([...$table->columns, ...$this->pairs->outputs($steps)], $this->withSteps($steps, $this->rows->stream($reader, $table)));

        [$source, $definition, $reasons] = $this->propose($table, $profiles);
        [$definition, $reasons] = $source === SavedRecipeSource::NAME ? [$definition, $reasons] : $this->complete($table, $profiles, $definition, $reasons);
        $definition = $this->withDecimals([...$definition, 'steps' => $this->mergeSteps($steps, $definition['steps'] ?? [])], $profiles);
        $detected = $this->scopes->detect($profiles);
        $preferred = isset($definition['defaults']['channel']) ? [] : $this->defaults->recent(array_map(fn (ColumnProfile $profile): string => $profile->column, $profiles));

        $run->update([
            'fingerprint' => $table->fingerprint(),
            'definition'  => [
                ...$definition,
                'defaults' => [...$this->defaults->make($detected, $preferred), ...$definition['defaults'] ?? []],
                'source'   => ['sheet' => $table->sheet, 'header_row' => $table->headerRow],
            ],
            'analysis' => [
                'source'   => $source,
                'sheets'   => $reader->sheets(),
                'columns'  => array_map(get_object_vars(...), $profiles),
                'detected' => $detected,
                'matches'  => $this->matches($definition, $reasons, $source),
            ],
        ]);

        Event::dispatch('smart_import.analyse.after', $run);
    }

    /**
     * Reason of each mapped column; one the source gave none for is credited to the source.
     *
     * @param  array<string, mixed>  $definition
     * @param  array<string, string>  $reasons
     * @return array<string, string>
     */
    protected function matches(array $definition, array $reasons, ?string $source): array
    {
        $matches = [];

        foreach ($definition['targets'] ?? [] as $target) {
            $matches[$target['from']] ??= $reasons[$target['from']] ?? $source ?? 'other';
        }

        return $matches;
    }

    /**
     * @param  list<array<string, mixed>>  $steps
     * @param  iterable<SourceRow>  $rows
     * @return iterable<SourceRow>
     */
    protected function withSteps(array $steps, iterable $rows): iterable
    {
        foreach ($steps as $step) {
            $rows = $this->operations->step($step['name'])->apply($rows, $step);
        }

        return $rows;
    }

    /**
     * The pairs this file holds replace those a saved mapping unpacked; its other steps stay.
     *
     * @param  list<array<string, mixed>>  $found
     * @param  list<array<string, mixed>>  $proposed
     * @return list<array<string, mixed>>
     */
    protected function mergeSteps(array $found, array $proposed): array
    {
        return [...$found, ...array_values(array_filter($proposed, fn (array $step): bool => ! in_array($step['name'], ['named_pairs', 'extract_pairs', 'join_columns'], true) || ! (isset($step['names']) || isset($step['into']))))];
    }

    /**
     * A mapping saved from another file keeps its columns, but numbers follow the decimal mark this file shows.
     *
     * @param  array<string, mixed>  $definition
     * @param  list<ColumnProfile>  $profiles
     * @return array<string, mixed>
     */
    protected function withDecimals(array $definition, array $profiles): array
    {
        $decimals = array_filter(array_column($profiles, 'decimal', 'column'));

        foreach ($definition['targets'] ?? [] as $index => $target) {
            foreach ($target['transforms'] ?? [] as $position => $transform) {
                if ($transform['name'] === 'number' && isset($decimals[$target['from']])) {
                    $definition['targets'][$index]['transforms'][$position]['decimal'] = $decimals[$target['from']];
                }
            }
        }

        return $definition;
    }

    /**
     * Let each completer map columns the sources left; one whose result is not a valid recipe is reported and dropped.
     * A saved mapping is the user's own answer and is never completed.
     *
     * @param  list<ColumnProfile>  $profiles
     * @param  array<string, mixed>  $definition
     * @param  array<string, string>  $reasons
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    protected function complete(DetectedTable $table, array $profiles, array $definition, array $reasons): array
    {
        foreach (config('smart_import.completers', []) as $class) {
            $completer = resolve($class);

            if (! $completer instanceof RecipeCompleter) {
                continue;
            }

            try {
                $result = $completer->complete($table, $profiles, $definition, $reasons);
                $definition = $this->recipes->make($result['definition'])->toArray();
                $reasons = [...$reasons, ...$result['reasons']];
            } catch (InvalidRecipeException $exception) {
                report($exception);
            }
        }

        return [$definition, $reasons];
    }

    /**
     * First valid proposal, with the name of the source that made it and why it matched each column.
     *
     * @param  list<ColumnProfile>  $profiles
     * @return array{0: string|null, 1: array<string, mixed>, 2: array<string, string>}
     */
    protected function propose(DetectedTable $table, array $profiles): array
    {
        foreach (config('smart_import.sources', []) as $name => $class) {
            $source = resolve($class);

            try {
                $definition = $source instanceof RecipeSource ? $source->propose($table, $profiles) : null;

                if ($definition !== null) {
                    $reasons = $definition['reasons'] ?? [];
                    unset($definition['reasons']);

                    return [$name, $this->recipes->make($definition)->toArray(), $reasons];
                }
            } catch (InvalidRecipeException $exception) {
                report($exception);
            }
        }

        return [null, ['version' => 1, 'targets' => []], []];
    }
}
