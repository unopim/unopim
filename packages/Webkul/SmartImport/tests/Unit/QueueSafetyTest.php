<?php

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Webkul\DataTransfer\Jobs\Import\ImportTrackBatch;
use Webkul\DataTransfer\Models\JobTrack;
use Webkul\SmartImport\Checks\CheckContext;
use Webkul\SmartImport\Checks\SkuCheck;
use Webkul\SmartImport\Enums\RowStatus;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Exceptions\UnreadableFileException;
use Webkul\SmartImport\Jobs\AnalyseRun;
use Webkul\SmartImport\Jobs\CheckRun;
use Webkul\SmartImport\Jobs\FetchMedia;
use Webkul\SmartImport\Jobs\PublishRun;
use Webkul\SmartImport\Jobs\RunJob;
use Webkul\SmartImport\Models\SmartImportRow;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Publishing\Publisher;
use Webkul\SmartImport\Recipe\RecipeFactory;
use Webkul\SmartImport\Services\CategoryCreator;
use Webkul\SmartImport\Services\FamilyCreator;
use Webkul\SmartImport\Services\RunChecker;

function smartImportSafetyRun(RunState $state): SmartImportRun
{
    return SmartImportRun::query()->forceCreate([
        'admin_id'        => auth()->guard('admin')->id(),
        'file_name'       => 'products.csv',
        'state'           => $state,
        'importing_since' => $state === RunState::Importing ? now() : null,
        'definition'      => ['version' => 1, 'targets' => [['from' => 'sku', 'to' => 'sku']], 'defaults' => ['family' => 'default', 'channel' => 'default', 'locale' => 'en_US']],
    ]);
}

function smartImportReadyRows(SmartImportRun $run, int $count): string
{
    $uid = strtoupper(uniqid('QS'));

    foreach (array_chunk(range(0, $count - 1), 500) as $indexes) {
        SmartImportRow::query()->insert(array_map(fn (int $index): array => [
            'run_id'   => $run->id,
            'number'   => $index + 2,
            'sku'      => "{$uid}-{$index}",
            'sku_key'  => strtolower("{$uid}-{$index}"),
            'status'   => RowStatus::Ready->value,
            'fields'   => '[]',
            'problems' => '[]',
        ], $indexes));
    }

    return $uid;
}

beforeEach(function (): void {
    $this->loginAsAdmin();
});

it('stops a queued slice when its owner has been deactivated', function (): void {
    $run = smartImportSafetyRun(RunState::Checking);
    $job = new CheckRun($run);
    $job->chain = $run->refresh()->chain;
    $run->admin()->update(['status' => 0]);
    $this->mock(RunChecker::class)->shouldNotReceive('checkSlice');
    Bus::fake();

    $job->handle();

    expect($run->refresh()->state)->toBe(RunState::Failed)
        ->and($run->errorMessage())->toBe(trans('admin::app.common.unauthorized'));
    Bus::assertNothingDispatched();
});

it('checks all requested catalog permissions again before creating any records', function (string $revoked): void {
    $permissions = ['data_transfer.smart_imports.create', 'catalog.categories.create', 'catalog.families.create'];
    $owner = $this->loginWithPermissions(permissions: $permissions);
    $run = smartImportSafetyRun(RunState::Checking);
    $job = new CheckRun($run, creators: [CategoryCreator::class, FamilyCreator::class]);

    $owner->role->update(['permissions' => array_values(array_diff($permissions, [$revoked]))]);
    $this->mock(CategoryCreator::class)->shouldNotReceive('create');
    $this->mock(FamilyCreator::class)->shouldNotReceive('create');
    $this->mock(RunChecker::class)->shouldNotReceive('checkSlice');

    $job->handle();

    expect($run->refresh()->state)->toBe(RunState::Failed)
        ->and($run->errorMessage())->toBe(trans('admin::app.common.unauthorized'));
})->with(['data_transfer.smart_imports.create', 'catalog.categories.create', 'catalog.families.create']);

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

    $run = smartImportSafetyRun(RunState::Importing);
    $uid = smartImportReadyRows($run, 501);

    $publisher = app(Publisher::class);

    $written = $publisher->writeSlice($run, null, 0);

    expect($publisher->isWritten($written))->toBeFalse()
        ->and($run->rows()->whereNotNull('first_line')->count())->toBe(500);

    $slices = 1;

    while (! $publisher->isWritten($written)) {
        $written = $publisher->writeSlice($run, $written, 0);
        $slices++;
    }

    expect($slices)->toBeGreaterThan(1)
        ->and($run->rows()->whereNotNull('first_line')->count())->toBe(501);

    $track = $publisher->handOver($run, $written);

    $lines = array_values(array_filter(explode("\n", (string) Storage::disk('private')->get($track->file_path))));
    $skus = array_map(fn (string $line): string => str_getcsv($line, ';', '"', '')[0], array_slice($lines, 1));

    expect($skus)->toHaveCount(501)
        ->and($skus[0])->toBe("{$uid}-0")
        ->and($skus[500])->toBe("{$uid}-500")
        ->and($run->rows()->where('sku', "{$uid}-500")->value('first_line'))->toBe(501)
        ->and(Storage::disk('private')->files('smart-imports/publishing/'.$run->id))->toBe([]);
});

it('refuses to hand over an import file missing a part in the middle', function (): void {
    Bus::fake();

    $run = smartImportSafetyRun(RunState::Importing);
    smartImportReadyRows($run, 1001);

    $publisher = app(Publisher::class);
    $written = null;

    do {
        $written = $publisher->writeSlice($run, $written, 0);
    } while (! $publisher->isWritten($written));

    expect($written[3])->toBe(3);

    Storage::disk('private')->delete('smart-imports/publishing/'.$run->id.'/1.jsonl');

    expect(fn (): mixed => $publisher->handOver($run, $written))->toThrow(UnexpectedValueException::class)
        ->and(Storage::disk('private')->files('smart-imports/publishing/'.$run->id))->toBe([])
        ->and($run->fresh()->job_track_id)->toBeNull();

    Bus::assertNotDispatched(ImportTrackBatch::class);
});

it('removes every part of the import file, also past a gap', function (): void {
    $run = smartImportSafetyRun(RunState::Importing);
    $folder = 'smart-imports/publishing/'.$run->id;

    Storage::disk('private')->put("{$folder}/0.jsonl", "{}\n");
    Storage::disk('private')->put("{$folder}/2.jsonl", "{}\n");

    app(Publisher::class)->discard($run);

    expect(Storage::disk('private')->files($folder))->toBe([]);
});

it('drops a queued slice once the run was marked failed', function (RunJob $job): void {
    Bus::fake();

    $job->run->update(['state' => RunState::Failed]);
    $job->chain = $job->run->chain;

    $job->handle();

    Bus::assertNothingDispatched();

    expect($job->run->fresh()->state)->toBe(RunState::Failed)
        ->and($job->run->rows()->whereNotNull('first_line')->count())->toBe(0)
        ->and(Storage::disk('private')->files('smart-imports/publishing/'.$job->run->id))->toBe([]);
})->with([
    'media'   => fn (): RunJob => new FetchMedia(tap(smartImportSafetyRun(RunState::Importing), fn (SmartImportRun $run): string => smartImportReadyRows($run, 3)), 0, [1, 0, 0, 0]),
    'check'   => fn (): RunJob => new CheckRun(smartImportSafetyRun(RunState::Checking), ['check', 0]),
    'publish' => fn (): RunJob => new PublishRun(smartImportSafetyRun(RunState::Importing), ['check', 0]),
]);

it('drops a slice of an earlier chain after the run is checked again', function (): void {
    Bus::fake();

    $run = smartImportSafetyRun(RunState::Checking);
    $run->rows()->create(['number' => 2, 'sku' => 'OLD-1', 'status' => RowStatus::Held->value, 'fields' => [], 'problems' => []]);
    $run->update(['chain' => 2]);

    $job = new CheckRun($run, ['check', 0]);
    $job->chain = 1;

    $job->handle();

    Bus::assertNothingDispatched();

    expect($run->fresh()->state)->toBe(RunState::Checking)
        ->and($run->fresh()->chain)->toBe(2)
        ->and($run->rows()->sole()->status)->toBe(RowStatus::Held);
});

it('writes and hands over the import file in a slice of the current chain', function (): void {
    Bus::fake();

    $run = smartImportSafetyRun(RunState::Importing);
    smartImportReadyRows($run, 3);
    $run->update(['chain' => 4]);

    $job = new FetchMedia($run, 0, [1, 0, 0, 0]);
    $job->chain = 4;

    $job->handle();

    Bus::assertDispatched(ImportTrackBatch::class);
    Bus::assertNotDispatched(FetchMedia::class);

    expect($run->fresh()->job_track_id)->not->toBeNull();
});

it('starts a chain for a job queued from outside one and passes it on', function (): void {
    Bus::fake();

    $run = smartImportSafetyRun(RunState::Importing);
    $run->update(['chain' => 6]);

    (new PublishRun($run, ['hold', 0]))->handle();

    expect($run->fresh()->chain)->toBe(7);

    Bus::assertDispatched(FetchMedia::class, fn (FetchMedia $job): bool => $job->chain === 7);
});

it('leaves an importing run alone once its file went to the importer', function (bool $handedOver): void {
    $run = smartImportSafetyRun(RunState::Importing);
    $run->update(['importing_since' => now()->subMinute()]);

    $track = JobTrack::factory()->create([
        'file_path'  => 'imports/products.csv',
        'created_at' => $handedOver ? now() : now()->subHour(),
    ]);

    $run->update(['job_track_id' => $track->id]);

    (new FetchMedia($run))->failed(new MaxAttemptsExceededException('attempted too many times'));

    expect($run->fresh()->state)->toBe($handedOver ? RunState::Importing : RunState::Failed);
})->with([
    'track of this import'    => [true],
    'track of an earlier one' => [false],
]);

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
            ->and($variant->fresh()->problems)->toEqual([$held]);
    }

    expect($noted->fresh()->status)->toBe(RowStatus::Held)
        ->and($noted->fresh()->problems)->toEqual([['code' => 'price_low', 'column' => 'price', 'level' => CheckContext::WARN], $held])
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

it('makes the categories the user asked for from the last check before it stages the rows again', function (): void {
    $this->loginWithPermissions(permissions: ['data_transfer.smart_imports.create', 'catalog.categories.create']);
    $run = smartImportSafetyRun(RunState::Checking);
    $run->rows()->create([
        'number'   => 2,
        'sku'      => 'A-1',
        'status'   => RowStatus::Held->value,
        'fields'   => [],
        'problems' => [['code' => 'unknown_category', 'column' => 'categories', 'level' => 'warn', 'value' => 'Zq Yard > Zq Rakes']],
    ]);

    $checker = $this->mock(RunChecker::class);
    $checker->shouldReceive('checkSlice')->once()->with(Mockery::type(SmartImportRun::class), null, Mockery::any())->andReturnUsing(function (SmartImportRun $checked): null {
        expect(DB::table('categories')->whereIn('code', ['zq_yard', 'zq_rakes'])->count())->toBe(2);

        return null;
    });
    $checker->shouldReceive('totals')->andReturn(['rows' => 1, 'ready' => 0, 'problems' => []]);

    (new CheckRun($run, creators: [CategoryCreator::class]))->handle();

    expect($run->fresh()->state)->toBe(RunState::Ready);
});

it('keeps why a run failed as a key, so each admin reads it in their own language', function (): void {
    $run = smartImportSafetyRun(RunState::Analysing);

    (new AnalyseRun($run))->failed(UnreadableFileException::noTable());

    $failed = $run->fresh();

    expect(json_decode($failed->error, true))->toBe(['key' => 'smart-import::app.errors.no-table', 'replace' => []])
        ->and($failed->errorMessage())->toBe(trans('smart-import::app.errors.no-table', [], 'en_US'));

    app()->setLocale('fr_FR');

    expect($failed->errorMessage())->toBe(trans('smart-import::app.errors.no-table', [], 'fr_FR'))
        ->and($failed->errorMessage())->not->toBe(trans('smart-import::app.errors.no-table', [], 'en_US'));

    $failed->error = 'Saved as plain text.';

    expect($failed->errorMessage())->toBe('Saved as plain text.');
});
