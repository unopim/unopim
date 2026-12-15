<?php

namespace Webkul\SmartImport\Services;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Webkul\Product\Enums\ProductType;
use Webkul\SmartImport\Analysis\TableDetector;
use Webkul\SmartImport\Analysis\TableRows;
use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Catalog\FieldNormaliser;
use Webkul\SmartImport\Catalog\Gtin;
use Webkul\SmartImport\Checks\ChangeCheck;
use Webkul\SmartImport\Checks\CheckContext;
use Webkul\SmartImport\Checks\UniqueCheck;
use Webkul\SmartImport\Contracts\RowCheck;
use Webkul\SmartImport\Enums\RowStatus;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Exceptions\UnreadableFileException;
use Webkul\SmartImport\Media\SkuImages;
use Webkul\SmartImport\Models\SmartImportRow;
use Webkul\SmartImport\Models\SmartImportRowProxy;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Readers\ReaderFactory;
use Webkul\SmartImport\Recipe\ConvertedRow;
use Webkul\SmartImport\Recipe\Recipe;
use Webkul\SmartImport\Recipe\RecipeEngine;
use Webkul\SmartImport\Recipe\RecipeFactory;
use Webkul\SmartImport\Recipe\SourceRow;
use Webkul\SmartImport\Repositories\SmartImportRowRepository;

/**
 * Converts a file into staged rows and decides which of them may be imported.
 */
class RunChecker
{
    protected const int CHUNK = 500;

    protected const string STAGING = 'stage';

    protected const string GROUPING = 'group';

    protected const string INDEXING = 'unique';

    protected const string CHECKING = 'check';

    protected const string HOLDING = 'hold';

    /**
     * Products named with each problem.
     */
    protected const int EXAMPLES = 3;

    /**
     * Distinct problems totalled one by one; the values of any further ones are counted together by column.
     */
    protected const int TOTALLED_PROBLEMS = 2000;

    /**
     * Characters of a value kept to tell one problem from another.
     */
    protected const int VALUE_LENGTH = 200;

    /**
     * Problems of one row that make its whole product group unsafe to import.
     */
    protected const array GROUP_PROBLEMS = ['axis_empty', 'axis_missing', 'axis_unusable', 'variants_alike', 'parent_missing', 'too_many_variants'];

    /**
     * Problems solved once for each value rather than once for the column.
     */
    protected const array PROBLEMS_PER_VALUE = ['unknown_option', 'several_options', 'unknown_category', 'family_unknown', 'currency_differs'];

    /**
     * Problems that go away once the product they belong to is fixed.
     */
    protected const array DERIVED_PROBLEMS = ['group_held', 'parent_held'];

    /**
     * Stage converted rows and validate them against a shared catalog context.
     */
    public function __construct(
        protected ReaderFactory $readers,
        protected TableDetector $detector,
        protected TableRows $tableRows,
        protected RecipeFactory $recipes,
        protected RecipeEngine $engine,
        protected FieldNormaliser $normaliser,
        protected VariantGrouper $grouper,
        protected StructureCreator $structures,
        protected Catalog $catalog,
        protected Gtin $gtin,
        protected SkuImages $images,
        protected SmartImportRowRepository $rows,
    ) {}

    /**
     * Stage and check every row, returning the totals.
     *
     * @return array<string, mixed>
     */
    public function check(SmartImportRun $run): array
    {
        $from = null;

        do {
            $from = $this->checkSlice($run, $from, PHP_INT_MAX);
        } while ($from !== null);

        return $this->totals($run);
    }

    /**
     * Stage and check rows for some seconds, starting where the last slice stopped; where to go on, or null when all are done.
     * A queue gives a job that runs past its retry time to another worker, so a large file is checked in slices.
     * Each staging slice reads the file again from its start, so the lines read by all of them are charged to one budget.
     * Grouping variants and holding unsafe groups cannot stop part way, so each starts a slice of its own once half of one is spent.
     *
     * @param  array{0: string, 1: int, 2?: int}|null  $from  Phase, "stage", "group", "check" or "hold", the last file line or row id done, and the lines staging has read
     * @return array{0: string, 1: int, 2?: int}|null
     *
     * @throws UnreadableFileException
     */
    public function checkSlice(SmartImportRun $run, ?array $from, int $seconds): ?array
    {
        $recipe = $this->recipes->make($run->definition ?? []);
        $deadline = microtime(true) + $seconds;
        $halfway = $deadline - $seconds / 2;
        [$phase, $after] = $from ?? [self::STAGING, 0];
        $read = (int) ($from[2] ?? 0);

        if ($phase === self::STAGING) {
            if ($from === null) {
                if ($run->staged_at !== null) {
                    $run->update(['staged_at' => null]);
                }

                DB::table('smart_import_unique_values')->where('run_id', $run->id)->delete();
                $run->rows()->delete();
            }

            $reached = $this->stage($run, $recipe, $after, $deadline, $read);

            if ($reached !== null) {
                return [self::STAGING, $reached, $read];
            }

            if (microtime(true) >= $halfway) {
                return [self::GROUPING, 0];
            }

            $phase = self::GROUPING;
        }

        if ($phase === self::GROUPING) {
            if ($recipe->options['media'] ?? true) {
                $this->images->attach($run, $recipe);
            }

            $this->grouper->group($run, $recipe);
            if ($run->state === RunState::Importing && bouncer()->hasPermission('data_transfer.smart_imports.execute')) {
                $this->structures->ensure($run, $recipe);
            }
            $run->update(['staged_at' => now()]);

            $after = 0;

            if (microtime(true) >= $deadline) {
                return [self::INDEXING, 0];
            }

            $phase = self::INDEXING;
        }

        if ($phase === self::INDEXING) {
            $unique = resolve(UniqueCheck::class);
            $reached = null;
            $this->chunks($run, function (Collection $rows, CheckContext $context) use ($unique, $recipe, $deadline, &$reached): bool {
                $wanted = $rows->filter(function (SmartImportRow $row) use ($context, $recipe): bool {
                    $row->is_update = $context->product($row->sku) !== null;

                    return $this->isWanted($row, $recipe);
                });
                $unique->index($context, $wanted);
                if (microtime(true) >= $deadline) {
                    $reached = (int) $rows->last()->id;

                    return false;
                }

                return true;
            }, fn (mixed $query): mixed => $query->where('id', '>', $after));

            if ($reached !== null) {
                return [self::INDEXING, $reached];
            }

            $after = 0;
            $phase = self::CHECKING;
        }

        if ($phase === self::CHECKING) {
            $reached = null;

            $this->chunks($run, function (Collection $rows, CheckContext $context) use ($recipe, $deadline, &$reached): bool {
                $this->checkChunk($rows, $context, $recipe);

                if (microtime(true) < $deadline) {
                    return true;
                }

                $reached = (int) $rows->last()->id;

                return false;
            }, fn (mixed $query): mixed => $query->where('id', '>', $after));

            if ($reached !== null) {
                return [self::CHECKING, $reached];
            }

            if (microtime(true) >= $halfway) {
                return [self::HOLDING, 0];
            }
        }

        $this->holdGroups($run);

        return null;
    }

    /**
     * Walk the run's rows in chunks with the catalog data they need.
     *
     * @param  callable(Collection<int, SmartImportRow>, CheckContext): (bool|void)  $callback  Returning false stops the walk
     */
    public function chunks(SmartImportRun $run, callable $callback, ?callable $scope = null): void
    {
        $recipe = $this->recipes->make($run->definition ?? []);

        $run->rows()->when($scope !== null, $scope)->chunkById(self::CHUNK, function (Collection $rows) use ($run, $recipe, $callback): bool {
            $parentSkus = $rows->pluck('parent_sku')->whereNotNull()->uniqueStrict();

            return $callback($rows, new CheckContext(
                $run,
                $recipe,
                $this->catalog->products([...$rows->pluck('sku'), ...$parentSkus]),
                $this->rows->firstBySku($run->id, $parentSkus)->all(),
            )) !== false;
        });
    }

    /**
     * Rows of the file after the given line until the deadline; the last line staged, or null when the file is done.
     * Lines already staged are skipped before conversion unless the recipe has steps, which may read across rows.
     */
    protected function stage(SmartImportRun $run, Recipe $recipe, int $after = 0, float $deadline = PHP_FLOAT_MAX, int &$read = 0): ?int
    {
        $reader = $this->readers->make(Storage::disk('private')->path($run->file_path));

        $table = isset($recipe->source['sheet'], $recipe->source['header_row'])
            ? $this->detector->at($reader, $recipe->source['sheet'], (int) $recipe->source['header_row'])
            : $this->detector->detect($reader);

        $buffer = [];
        $rows = $this->charged($this->tableRows->stream($reader, $table), $read);

        if ($after > 0 && $recipe->steps === []) {
            $rows = $this->linesAfter($rows, $after);
        }

        foreach ($this->engine->convert($recipe, $rows) as $converted) {
            if ($converted->number <= $after) {
                continue;
            }

            $buffer[] = $converted;

            if (count($buffer) === self::CHUNK) {
                $this->stageChunk($run, $recipe, $buffer);

                $buffer = [];

                if (microtime(true) >= $deadline) {
                    return $converted->number;
                }
            }
        }

        if ($buffer !== []) {
            $this->stageChunk($run, $recipe, $buffer);
        }

        return null;
    }

    /**
     * Normalize the chunk against its catalog candidates and store the resulting rows.
     *
     * @param  list<ConvertedRow>  $rows
     */
    protected function stageChunk(SmartImportRun $run, Recipe $recipe, array $rows): void
    {
        $this->normaliser->preload($recipe, $rows);
        SmartImportRowProxy::query()->insert(array_map(
            fn (ConvertedRow $row): array => $this->toRecord($run, $recipe, $this->normaliser->normalise($recipe, $row)),
            $rows,
        ));
    }

    /**
     * Blank lines a reader walks past are charged too: the gap between the numbers of the rows it gives.
     *
     * @param  iterable<SourceRow>  $rows
     * @return \Generator<SourceRow>
     *
     * @throws UnreadableFileException
     */
    protected function charged(iterable $rows, int &$read): \Generator
    {
        $most = (int) config('smart_import.limits.stream_rows') * (int) config('smart_import.limits.staging_passes');

        $last = 0;

        foreach ($rows as $row) {
            $read += max(1, $row->number - $last);
            $last = $row->number;

            throw_if($read > $most, UnreadableFileException::tooMuchData());

            yield $row;
        }
    }

    /**
     * @param  iterable<SourceRow>  $rows
     * @return \Generator<SourceRow>
     */
    protected function linesAfter(iterable $rows, int $after): \Generator
    {
        foreach ($rows as $row) {
            if ($row->number > $after) {
                yield $row;
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function toRecord(SmartImportRun $run, Recipe $recipe, ConvertedRow $row): array
    {
        $gtin = array_find($row->fields, fn (array $field): bool => $this->gtin->isGtinAttribute($field['to']));
        $hasChildren = (string) $row->value('children') !== '';

        $sku = $this->key($row->value('sku'));

        return [
            'run_id'     => $run->id,
            'number'     => $row->number,
            'sku'        => $sku,
            'sku_key'    => SmartImportRow::skuKey($sku),
            'parent_sku' => $this->key($row->value('parent')),
            'group_key'  => SmartImportRow::skuKey($this->key($row->value('group'))),
            'gtin'       => $gtin ? mb_substr($this->gtin->comparable($gtin['value']), 0, 20) : null,
            'type'       => $hasChildren ? ProductType::Configurable->value : $this->type($row),
            'scope'      => mb_substr($row->value('channel').'|'.$row->value('locale'), 0, 100),
            'status'     => RowStatus::Held->value,
            'fields'     => json_encode($row->fields, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
            'problems'   => json_encode($row->problems, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
        ];
    }

    protected function type(ConvertedRow $row): string
    {
        return ProductType::tryFrom(mb_strtolower((string) $row->value('type')))->value ?? ProductType::Simple->value;
    }

    /**
     * Over-long keys are kept recognisably invalid rather than cut to a different valid one.
     */
    protected function key(?string $value): ?string
    {
        return $value === null || mb_strlen($value) <= 255 ? $value : mb_substr($value, 0, 254).';';
    }

    /**
     * @param  Collection<int, SmartImportRow>  $rows
     */
    protected function checkChunk(Collection $rows, CheckContext $context, Recipe $recipe): void
    {
        foreach ($rows as $row) {
            $product = $context->product($row->sku);

            $row->is_update = $product !== null;

            if ($product && $row->value('type') === null && $row->type === ProductType::Simple->value) {
                $row->type = $product->type;
            }
        }

        [$checked, $skipped] = $rows->partition(fn (SmartImportRow $row): bool => $this->isWanted($row, $recipe));

        foreach (config('smart_import.checks', []) as $check) {
            $check = resolve($check);

            if ($check instanceof RowCheck) {
                $check->check($context, $checked);
            }
        }

        foreach ($checked as $row) {
            $row->problems = array_values(array_unique([...$row->problems, ...$context->problemsOf($row)], SORT_REGULAR));
            $row->status = $this->status($row, $recipe);
        }

        foreach ($skipped as $row) {
            $row->problems = [];
            $row->status = RowStatus::Skipped;
        }

        $this->save($rows);
    }

    /**
     * Rows changing the same way are saved with one query.
     *
     * @param  Collection<int, SmartImportRow>  $rows
     */
    protected function save(Collection $rows): void
    {
        $changed = $rows->filter(fn (SmartImportRow $row): bool => $row->isDirty());

        DB::transaction(function () use ($changed): void {
            foreach ($changed->groupBy(fn (SmartImportRow $row): string => serialize($row->getDirty())) as $alike) {
                SmartImportRowProxy::query()->whereKey($alike->modelKeys())->update($alike->first()->getDirty());
            }
        });
    }

    /**
     * A run may import only the products the catalog has, or only new ones; the rest are left out unchecked.
     */
    protected function isWanted(SmartImportRow $row, Recipe $recipe): bool
    {
        return match ($recipe->options['only'] ?? null) {
            'existing' => $row->is_update,
            'new'      => ! $row->is_update,
            default    => true,
        };
    }

    protected function status(SmartImportRow $row, Recipe $recipe): RowStatus
    {
        $levels = array_map(fn (array $problem): string => $problem['level'] ?? CheckContext::HOLD, $row->problems);

        return match (true) {
            in_array(CheckContext::HOLD, $levels, true)                                                             => RowStatus::Held,
            in_array(CheckContext::WARN, $levels, true) && ! ($recipe->options['include_warnings'] ?? false)        => RowStatus::Warning,
            default                                                                                                 => RowStatus::Ready,
        };
    }

    /**
     * Hold a product and all its variants together when the group is unsafe, and variants of a held parent.
     * A parent the run leaves out holds nothing: with only new products it exists already, with only existing ones its new variants are left out too.
     */
    protected function holdGroups(SmartImportRun $run): void
    {
        $run->rows()
            ->where('status', RowStatus::Held)
            ->chunkById(self::CHUNK, function (Collection $held) use ($run): void {
                $skus = $held
                    ->filter(fn (SmartImportRow $row): bool => array_intersect(array_column($row->problems, 'code'), self::GROUP_PROBLEMS) !== [])
                    ->map(fn (SmartImportRow $row): string => (string) ($row->parent_sku ?? $row->sku))
                    ->uniqueStrict()
                    ->values()
                    ->all();

                if ($skus !== []) {
                    $this->holdRows($run->rows()->whereIn('sku', $skus), 'group_held');
                    $this->holdRows($run->rows()->whereIn('parent_sku', $skus), 'group_held');
                }
            });

        $run->rows()
            ->where('type', ProductType::Configurable->value)
            ->whereNotIn('status', [RowStatus::Ready, RowStatus::Skipped])
            ->select(['id', 'sku'])
            ->chunkById(self::CHUNK, function (Collection $parents) use ($run): void {
                $this->holdRows($run->rows()->whereIn('parent_sku', $parents->pluck('sku')->whereNotNull()), 'parent_held');
            });

        $this->holdEmptyParents($run);
    }

    /**
     * A parent made up for the group is pointless once none of its variants import.
     */
    protected function holdEmptyParents(SmartImportRun $run): void
    {
        $run->rows()
            ->where('generated', true)
            ->where('status', RowStatus::Ready)
            ->select(['id', 'sku'])
            ->chunkById(self::CHUNK, function (Collection $parents) use ($run): void {
                $used = $run->rows()
                    ->whereIn('parent_sku', $parents->pluck('sku'))
                    ->where('status', RowStatus::Ready)
                    ->distinct()
                    ->pluck('parent_sku');

                $run->rows()->whereKey($parents->whereNotIn('sku', $used)->modelKeys())->update(['status' => RowStatus::Held->value]);
            });
    }

    /**
     * Hold the rows of a query that are not held yet, a chunk at a time: a file decides how many rows share a group.
     * A held row changes nothing, so its change notes go.
     *
     * @param  HasMany<SmartImportRow, SmartImportRun>  $rows
     */
    protected function holdRows(HasMany $rows, string $code): void
    {
        $rows->where('status', '!=', RowStatus::Held)
            ->select(['id', 'sku', 'parent_sku', 'status', 'problems'])
            ->chunkById(self::CHUNK, function (Collection $chunk) use ($code): void {
                foreach ($chunk as $row) {
                    $kept = array_filter($row->problems, fn (array $problem): bool => ! in_array($problem['code'], ChangeCheck::CODES, true));

                    $row->problems = [...$kept, ['code' => $code, 'column' => null, 'level' => CheckContext::HOLD, 'value' => $row->parent_sku ?? $row->sku]];
                    $row->status = RowStatus::Held;
                }

                $this->save($chunk);
            });
    }

    /**
     * Changes to existing products are kept apart from the cap on listed problems, so they never crowd problems out.
     *
     * @return array<string, mixed>
     */
    public function totals(SmartImportRun $run): array
    {
        $problems = [];
        $examples = [];

        foreach ($run->rows()->whereJsonLength('problems', '>', 0)->select(['id', 'number', 'sku', 'problems'])->lazyById(self::CHUNK) as $row) {
            $keys = [];

            foreach ($row->problems as $problem) {
                $kind = [$problem['code'], $problem['column'] ?? null, $problem['level'] ?? CheckContext::HOLD];
                $value = in_array($problem['code'], self::PROBLEMS_PER_VALUE, true) && isset($problem['value']) ? mb_substr((string) $problem['value'], 0, self::VALUE_LENGTH) : null;
                $key = json_encode([...$kind, $value]);

                if (! isset($problems[$key]) && count($problems) >= self::TOTALLED_PROBLEMS) {
                    $key = json_encode([...$kind, null]);
                }

                $keys[$key] = true;
            }

            foreach (array_keys($keys) as $key) {
                $problems[$key] = ($problems[$key] ?? 0) + 1;

                if ($problems[$key] <= self::EXAMPLES) {
                    $examples[$key][] = (string) $row->sku === '' ? trans('smart-import::app.review.row', ['number' => $row->number]) : $row->sku;
                }
            }
        }

        arsort($problems);

        $count = fn (array $where): int => $run->rows()->where($where)->count();
        $real = ['generated' => false];

        [$changes, $listed] = collect($problems)
            ->reject(fn (int $rows, string $key): bool => in_array(json_decode($key, true)[0], self::DERIVED_PROBLEMS, true))
            ->partition(fn (int $rows, string $key): bool => in_array(json_decode($key, true)[0], ChangeCheck::CODES, true));

        return [
            'rows'      => $count($real),
            'ready'     => $count([...$real, 'status' => RowStatus::Ready->value]),
            'warning'   => $count([...$real, 'status' => RowStatus::Warning->value]),
            'held'      => $count([...$real, 'status' => RowStatus::Held->value]),
            'imported'  => $count([...$real, 'status' => RowStatus::Imported->value]),
            'failed'    => $count([...$real, 'status' => RowStatus::Failed->value]),
            'skipped'   => $count([...$real, 'status' => RowStatus::Skipped->value]),
            'new'       => $count([...$real, 'status' => RowStatus::Ready->value, 'is_update' => false]),
            'update'    => $count([...$real, 'status' => RowStatus::Ready->value, 'is_update' => true]),
            'generated' => $count(['generated' => true, 'status' => RowStatus::Ready->value]),
            'problems'  => $listed->take(100)->union($changes)->map(function (int $rows, string $key) use ($examples): array {
                [$code, $column, $level, $value] = json_decode($key, true);

                return [...compact('code', 'column', 'level', 'value', 'rows'), 'examples' => array_values(array_unique($examples[$key]))];
            })->values()->all(),
        ];
    }
}
