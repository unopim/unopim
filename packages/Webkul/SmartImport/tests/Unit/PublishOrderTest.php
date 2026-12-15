<?php

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Webkul\SmartImport\Enums\RowStatus;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Jobs\FetchMedia;
use Webkul\SmartImport\Jobs\PublishRun;
use Webkul\SmartImport\Models\SmartImportRun;

function smartImportImportingRun(int $adminId, array $skus, int $startedMinutesAgo = 0): SmartImportRun
{
    Storage::disk('private')->put($path = 'smart-imports/'.uniqid().'.csv', "sku\n".implode("\n", $skus)."\n");

    $run = SmartImportRun::query()->forceCreate([
        'admin_id'        => $adminId,
        'file_name'       => 'products.csv',
        'file_path'       => $path,
        'state'           => RunState::Importing,
        'importing_since' => now()->subMinutes($startedMinutesAgo),
        'staged_at'       => now(),
        'definition'      => ['version' => 1, 'targets' => [['from' => 'sku', 'to' => 'sku']], 'defaults' => ['family' => 'default', 'channel' => 'default', 'locale' => 'en_US']],
    ]);

    foreach ($skus as $index => $sku) {
        $run->rows()->create(['number' => $index + 2, 'sku' => $sku, 'status' => RowStatus::Ready->value, 'fields' => [], 'problems' => []]);
    }

    return $run;
}

beforeEach(function (): void {
    $this->admin = $this->loginAsAdmin();

    config(['queue.default' => 'database']);
});

it('waits while an earlier run imports the same products and keeps showing activity', function (): void {
    smartImportImportingRun($this->admin->id, ['SAME-1', 'OTHER-1'], 2);
    $later = smartImportImportingRun($this->admin->id, ['SAME-1', 'OTHER-2']);
    $touched = $later->updated_at;

    $this->travel(5)->minutes();

    Bus::fake();

    (new PublishRun($later))->handle();

    Bus::assertDispatched(PublishRun::class, fn (PublishRun $job): bool => $job->run->is($later) && $job->waitingSince !== null && $job->delay !== null);
    Bus::assertNotDispatched(FetchMedia::class);

    expect($later->refresh()->updated_at->isAfter($touched))->toBeTrue();
});

it('waits for a run that started importing first even when it was uploaded later', function (): void {
    $older = smartImportImportingRun($this->admin->id, ['SAME-1']);
    smartImportImportingRun($this->admin->id, ['SAME-1'], 5);

    Bus::fake();

    (new PublishRun($older))->handle();

    Bus::assertDispatched(PublishRun::class, fn (PublishRun $job): bool => $job->run->is($older) && $job->waitingSince !== null);
});

it('waits while the earlier run is rebuilding its staged rows', function (): void {
    $earlier = smartImportImportingRun($this->admin->id, ['SAME-1'], 2);
    $later = smartImportImportingRun($this->admin->id, ['SAME-1']);
    $earlier->update(['staged_at' => null]);
    $earlier->rows()->delete();

    Bus::fake();

    (new PublishRun($later))->handle();

    Bus::assertDispatched(PublishRun::class, fn (PublishRun $job): bool => $job->run->is($later) && $job->waitingSince !== null);
    Bus::assertNotDispatched(FetchMedia::class);
});

it('does not wait on a queue that runs jobs at once', function (): void {
    config(['queue.default' => 'sync']);

    smartImportImportingRun($this->admin->id, ['SAME-1'], 2);
    $later = smartImportImportingRun($this->admin->id, ['SAME-1']);

    Bus::fake();

    (new PublishRun($later))->handle();

    Bus::assertNotDispatched(PublishRun::class, fn (PublishRun $job): bool => $job->waitingSince !== null);
    Bus::assertNotDispatched(FetchMedia::class);
    expect($later->fresh()->state)->toBe(RunState::Ready);
});

it('does not wait for a later run, a finished run or a run with other products', function (string $case): void {
    $first = smartImportImportingRun($this->admin->id, ['SAME-1'], 2);
    $second = smartImportImportingRun($this->admin->id, [$case === 'other products' ? 'OTHER-1' : 'SAME-1']);

    if ($case === 'finished run') {
        $first->update(['state' => RunState::Completed]);
    }

    Bus::fake();

    (new PublishRun($case === 'later run' ? $first : $second))->handle();

    Bus::assertNotDispatched(PublishRun::class);
})->with(['later run', 'finished run', 'other products']);

it('stops waiting once the longest wait has passed', function (): void {
    smartImportImportingRun($this->admin->id, ['SAME-1'], 2);
    $later = smartImportImportingRun($this->admin->id, ['SAME-1']);

    Bus::fake();

    (new PublishRun($later, null, now()->subHour()->getTimestamp()))->handle();

    Bus::assertNotDispatched(PublishRun::class);
    Bus::assertNotDispatched(FetchMedia::class);
    expect($later->fresh()->state)->toBe(RunState::Ready);
});
