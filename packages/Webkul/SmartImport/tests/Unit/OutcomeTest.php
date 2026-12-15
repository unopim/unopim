<?php

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Webkul\DataTransfer\Models\JobTrack;
use Webkul\DataTransfer\Models\JobTrackBatch;
use Webkul\SmartImport\Enums\RowStatus;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Models\SmartImportRow;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Publishing\Outcome;
use Webkul\SmartImport\Repositories\SmartImportRunRepository;

it('fails the rows of rejected lines, loading rows once for each window of nearby lines', function (): void {
    $run = SmartImportRun::query()->create(['file_name' => 'feed.csv', 'state' => RunState::Importing]);

    $row = fn (int $first, int $last): SmartImportRow => $run->rows()->create([
        'number'     => $first,
        'sku'        => "SKU-{$first}",
        'status'     => RowStatus::Ready->value,
        'fields'     => [],
        'problems'   => [],
        'first_line' => $first,
        'last_line'  => $last,
    ]);

    $multiLine = $row(2, 3);
    $single = $row(4, 4);
    $clean = $row(6, 6);
    $far = $row(5000, 5000);

    $track = JobTrack::factory()->create([
        'state'  => 'completed',
        'errors' => ['Row(s) 2, 3, 4: Price is invalid.', 'Row(s) 5000: Name is required.', 'Something else went wrong.'],
    ]);

    $run->update(['job_track_id' => $track->id]);

    $reads = $writes = 0;

    DB::listen(function (QueryExecuted $query) use (&$reads, &$writes): void {
        $reads += (int) (preg_match('/\W?last_line\W?\s*>=/i', $query->sql) === 1);
        $writes += (int) (preg_match('/^(?:insert|update)\b/i', $query->sql) && str_contains($query->sql, 'smart_import_rows') && str_contains($query->sql, 'problems'));
    });

    app(Outcome::class)->record($run->fresh());

    $rejected = fn (SmartImportRow $row): array => array_column($row->fresh()->problems, 'value', 'code');

    expect($reads)->toBe(2)
        ->and($writes)->toBe(2)
        ->and($multiLine->fresh()->status)->toBe(RowStatus::Failed)
        ->and($rejected($multiLine))->toBe(['import_rejected' => 'Price is invalid.'])
        ->and(count($multiLine->fresh()->problems))->toBe(1)
        ->and($rejected($single))->toBe(['import_rejected' => 'Price is invalid.'])
        ->and($rejected($far))->toBe(['import_rejected' => 'Name is required.'])
        ->and($clean->fresh()->status)->toBe(RowStatus::Imported)
        ->and($run->fresh()->state)->toBe(RunState::CompletedWithErrors);
});

it('shows a completed tracker with a linking error as completed with errors', function (): void {
    $track = JobTrack::factory()->create(['state' => 'completed', 'errors_count' => 1]);
    $run = SmartImportRun::query()->create(['file_name' => 'links.csv', 'state' => RunState::Importing, 'job_track_id' => $track->id]);

    app(Outcome::class)->record($run);

    expect($run->fresh()->state)->toBe(RunState::CompletedWithErrors);
});

it('attaches a missing association to the imported supplier row across multiple generated lines', function (): void {
    $track = JobTrack::factory()->create(['state' => 'completed', 'errors_count' => 1]);
    $run = SmartImportRun::query()->create(['file_name' => 'links.csv', 'state' => RunState::Importing, 'job_track_id' => $track->id]);
    $row = $run->rows()->create(['number' => 1, 'sku' => 'source', 'status' => RowStatus::Ready,
        'fields'                          => [], 'problems' => [], 'first_line' => 2, 'last_line' => 4]);
    JobTrackBatch::factory()->create(['job_track_id' => $track->id, 'summary' => [
        'link_issues' => [['line' => 3, 'section' => 'up_sells', 'missing' => 'unknown']],
    ]]);

    app(Outcome::class)->record($run);

    expect($row->refresh()->status)->toBe(RowStatus::Imported)
        ->and($row->problems[0])->toMatchArray(['code' => 'related_unknown', 'column' => 'up_sells', 'value' => 'unknown']);
});

it('ignores a finished tracker from the previous attempt before updating any rows', function (): void {
    $track = JobTrack::factory()->create(['state' => 'failed']);
    $run = SmartImportRun::query()->create([
        'file_name'    => 'retry.csv',
        'state'        => RunState::Importing,
        'job_track_id' => $track->id,
    ]);
    $row = $run->rows()->create([
        'number' => 1, 'sku' => 'SKU-1', 'first_line' => 2, 'last_line' => 2,
        'status' => RowStatus::Ready, 'fields' => [], 'problems' => [],
    ]);
    $stalePoll = $run->fresh('jobTrack');
    $run->update(['state' => RunState::Ready]);
    $runs = app(SmartImportRunRepository::class);
    expect($runs->move($run->id, [RunState::Ready], RunState::Importing))->toBeTrue();

    app(Outcome::class)->record($stalePoll);

    expect($run->refresh()->job_track_id)->toBeNull()
        ->and($run->state)->toBe(RunState::Importing)
        ->and($row->refresh()->status)->toBe(RowStatus::Ready);
});
