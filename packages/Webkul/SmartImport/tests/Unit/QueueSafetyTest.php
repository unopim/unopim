<?php

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Webkul\SmartImport\Checks\CheckContext;
use Webkul\SmartImport\Checks\SkuCheck;
use Webkul\SmartImport\Enums\RowStatus;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Jobs\AnalyseRun;
use Webkul\SmartImport\Jobs\CheckRun;
use Webkul\SmartImport\Jobs\FetchMedia;
use Webkul\SmartImport\Jobs\PublishRun;
use Webkul\SmartImport\Jobs\RunJob;
use Webkul\SmartImport\Models\SmartImportRow;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Publishing\Publisher;
use Webkul\SmartImport\Recipe\RecipeFactory;
use Webkul\SmartImport\Services\RunChecker;

function smartImportSafetyRun(RunState $state): SmartImportRun
{
    return SmartImportRun::query()->create([
        'admin_id'        => auth()->guard('admin')->id(),
        'file_name'       => 'products.csv',
        'state'           => $state,
        'importing_since' => $state === RunState::Importing ? now() : null,
        'definition'      => ['version' => 1, 'targets' => [['from' => 'sku', 'to' => 'sku']], 'defaults' => ['family' => 'default', 'channel' => 'default', 'locale' => 'en_US']],
    ]);
}

beforeEach(function (): void {
    $this->loginAsAdmin();
});

it('leaves a run alone when a second worker reports the job failed after the run moved on', function (string $job, RunState $state): void {
    $run = smartImportSafetyRun($state);

    (new $job($run))->failed(new MaxAttemptsExceededException('attempted too many times'));

    expect($run->fresh()->state)->toBe($state)
        ->and($run->fresh()->error)->toBeNull();
})->with([
    'check, now importing'     => [CheckRun::class, RunState::Importing],
    'check, now ready'         => [CheckRun::class, RunState::Ready],
    'analyse, now checking'    => [AnalyseRun::class, RunState::Checking],
    'publish, now completed'   => [PublishRun::class, RunState::Completed],
    'media, now with warnings' => [FetchMedia::class, RunState::CompletedWithWarnings],
]);

it('marks a run failed when the job fails in a state it works in', function (string $job, RunState $state): void {
    $run = smartImportSafetyRun($state);

    (new $job($run))->failed(new MaxAttemptsExceededException('attempted too many times'));

    expect($run->fresh()->state)->toBe(RunState::Failed);
})->with([
    'check'   => [CheckRun::class, RunState::Checking],
    'analyse' => [AnalyseRun::class, RunState::Uploaded],
    'media'   => [FetchMedia::class, RunState::Importing],
]);

it('marks a run failed when the job itself throws, whatever state the run reached', function (): void {
    $run = smartImportSafetyRun(RunState::Importing);

    (new CheckRun($run))->failed(new RuntimeException('broken'));

    expect($run->fresh()->state)->toBe(RunState::Failed);
});

it('writes the import file over several slices and hands it over once', function (): void {
    Bus::fake();

    $uid = strtoupper(uniqid('QS'));
    $run = smartImportSafetyRun(RunState::Importing);

    SmartImportRow::query()->insert(array_map(fn (int $index): array => [
        'run_id'   => $run->id,
        'number'   => $index + 2,
        'sku'      => "{$uid}-{$index}",
        'sku_key'  => strtolower("{$uid}-{$index}"),
        'status'   => RowStatus::Ready->value,
        'fields'   => '[]',
        'problems' => '[]',
    ], range(0, 500)));

    $publisher = app(Publisher::class);

    $first = $publisher->writeSlice($run, null, 0);

    expect($first)->not->toBeNull()
        ->and($run->rows()->whereNotNull('first_line')->count())->toBe(500);

    $from = $first;
    $slices = 1;

    while ($from !== null) {
        $from = $publisher->writeSlice($run, $from, 0);
        $slices++;
    }

    expect($slices)->toBeGreaterThan(1)
        ->and($run->rows()->whereNotNull('first_line')->count())->toBe(501);

    $track = $publisher->handOver($run);

    $lines = array_values(array_filter(explode("\n", (string) Storage::disk('private')->get($track->file_path))));
    $skus = array_map(fn (string $line): string => str_getcsv($line, ';', '"', '')[0], array_slice($lines, 1));

    expect($skus)->toHaveCount(501)
        ->and($skus[0])->toBe("{$uid}-0")
        ->and($skus[500])->toBe("{$uid}-500")
        ->and($run->rows()->where('sku', "{$uid}-500")->value('first_line'))->toBe(501)
        ->and(Storage::disk('private')->exists('smart-imports/publishing/'.$run->id.'-0.jsonl'))->toBeFalse();
});

it('stores a lowercased sku key and flags skus that differ only in letter case through it', function (): void {
    $uid = strtoupper(uniqid('QS'));
    $run = smartImportSafetyRun(RunState::Checking);
    $recipe = app(RecipeFactory::class)->make($run->definition);

    $row = fn (string $sku): SmartImportRow => $run->rows()->create(['number' => 2, 'sku' => $sku, 'status' => RowStatus::Ready->value, 'fields' => [], 'problems' => []]);

    $upper = $row("{$uid}-A");
    $lower = $row(strtolower("{$uid}-A"));
    $other = $row("{$uid}-B");

    $queries = [];

    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    $context = new CheckContext($run, $recipe, [], []);
    app(SkuCheck::class)->check($context, collect([$upper, $lower, $other]));

    $grouping = array_values(array_filter($queries, fn (string $sql): bool => str_contains($sql, 'having')));

    expect($upper->fresh()->sku_key)->toBe(strtolower("{$uid}-a"))
        ->and(array_column($context->problemsOf($upper), 'code'))->toContain('sku_repeated')
        ->and(array_column($context->problemsOf($lower), 'code'))->toContain('sku_repeated')
        ->and(array_column($context->problemsOf($other), 'code'))->not->toContain('sku_repeated')
        ->and($grouping)->toHaveCount(1)
        ->and($grouping[0])->toContain('sku_key')
        ->and(strtolower($grouping[0]))->not->toContain('lower(');
});

it('holds a whole unsafe group with one update for rows changing alike', function (): void {
    $uid = strtoupper(uniqid('QS'));
    $run = smartImportSafetyRun(RunState::Checking);

    $create = fn (string $sku, ?string $parent, RowStatus $status, array $problems): SmartImportRow => $run->rows()->create([
        'number'     => 2,
        'sku'        => $sku,
        'parent_sku' => $parent,
        'status'     => $status->value,
        'fields'     => [],
        'problems'   => $problems,
    ]);

    $create("{$uid}-P", null, RowStatus::Held, [['code' => 'variants_alike', 'column' => null, 'level' => CheckContext::HOLD]]);

    $alike = array_map(fn (int $index): SmartImportRow => $create("{$uid}-V{$index}", "{$uid}-P", RowStatus::Ready, []), range(1, 4));

    $noted = $create("{$uid}-V5", "{$uid}-P", RowStatus::Warning, [
        ['code' => 'value_changes', 'column' => 'name', 'level' => CheckContext::NOTE, 'value' => 'A', 'new' => 'B'],
        ['code' => 'price_low', 'column' => 'price', 'level' => CheckContext::WARN],
    ]);

    $apart = $create("{$uid}-X", null, RowStatus::Ready, []);

    $updates = 0;

    DB::listen(function (QueryExecuted $query) use (&$updates): void {
        if (str_starts_with(strtolower($query->sql), 'update') && str_contains($query->sql, 'smart_import_rows')) {
            $updates++;
        }
    });

    (fn (): mixed => $this->holdGroups($run))->call(app(RunChecker::class));

    $held = ['code' => 'group_held', 'column' => null, 'level' => CheckContext::HOLD, 'value' => "{$uid}-P"];

    foreach ($alike as $variant) {
        expect($variant->fresh()->status)->toBe(RowStatus::Held)
            ->and($variant->fresh()->problems)->toBe([$held]);
    }

    expect($noted->fresh()->status)->toBe(RowStatus::Held)
        ->and($noted->fresh()->problems)->toBe([['code' => 'price_low', 'column' => 'price', 'level' => CheckContext::WARN], $held])
        ->and($apart->fresh()->status)->toBe(RowStatus::Ready)
        ->and($updates)->toBe(2);
});

it('keeps the base job owning every busy state', function (): void {
    $states = (fn (): array => $this->states())->call(new class(smartImportSafetyRun(RunState::Checking)) extends RunJob
    {
        protected function work(): void {}
    });

    expect($states)->toBe([RunState::Uploaded, RunState::Analysing, RunState::Checking, RunState::Importing]);
});
