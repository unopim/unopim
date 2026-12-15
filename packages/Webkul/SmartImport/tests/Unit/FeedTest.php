<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Jobs\AnalyseRun;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Services\FeedFetcher;
use Webkul\User\Models\Admin;

beforeEach(function (): void {
    Storage::fake('private');
    Storage::fake('erp');

    Storage::disk('erp')->put('out/stock-old.xlsx', 'old');
    Storage::disk('erp')->put('out/stock-new.xlsx', 'new');
    Storage::disk('erp')->put('out/readme.pdf', 'not a product file');

    touch(Storage::disk('erp')->path('out/stock-old.xlsx'), time() - 3600);
});

it('takes the newest product file a feed offers', function (): void {
    $feed = ['disk' => 'erp', 'path' => 'out', 'pattern' => 'stock-*'];
    $latest = app(FeedFetcher::class)->latest($feed);
    $file = app(FeedFetcher::class)->copy($feed, $latest['file']);

    expect($file['name'])->toBe('stock-new.xlsx')
        ->and(Storage::disk('private')->get($file['path']))->toBe('new');
});

it('stores nothing of a feed file holding more bytes than an upload may', function (): void {
    config(['smart_import.limits.file_kilobytes' => 1]);

    Storage::disk('erp')->put('out/stock-big.csv', str_repeat('x', 1025));

    expect(app(FeedFetcher::class)->copy(['disk' => 'erp', 'path' => 'out'], 'out/stock-big.csv'))->toBeNull()
        ->and(Storage::disk('private')->allFiles())->toBe([]);
});

it('finds nothing when no file matches', function (): void {
    expect(app(FeedFetcher::class)->latest(['disk' => 'erp', 'path' => 'out', 'pattern' => 'prices-*']))->toBeNull();
});

it('starts a run in the name of the feed user', function (): void {
    Queue::fake();

    $admin = Admin::factory()->create(['status' => 1]);

    config(['smart_import.feeds' => ['erp' => ['disk' => 'erp', 'path' => 'out', 'pattern' => 'stock-*', 'user' => $admin->email]]]);

    $this->artisan('unopim:smart-import:feed', ['feed' => 'erp'])->assertSuccessful();

    $run = SmartImportRun::query()->latest('id')->first();

    expect($run->feed)->toBe('erp')
        ->and($run->admin_id)->toBe($admin->id)
        ->and($run->state)->toBe(RunState::Uploaded);

    Queue::assertPushed(AnalyseRun::class);
});

it('skips a file the feed already took', function (): void {
    Queue::fake();

    $admin = Admin::factory()->create(['status' => 1]);

    config(['smart_import.feeds' => ['erp' => ['disk' => 'erp', 'path' => 'out', 'pattern' => 'stock-*', 'user' => $admin->email]]]);

    $this->artisan('unopim:smart-import:feed', ['feed' => 'erp'])->assertSuccessful();
    $this->artisan('unopim:smart-import:feed', ['feed' => 'erp'])->assertSuccessful();

    expect(SmartImportRun::query()->where('feed', 'erp')->count())->toBe(1);

    Storage::disk('erp')->put('out/stock-new.xlsx', 'newer');
    touch(Storage::disk('erp')->path('out/stock-new.xlsx'), time() + 60);

    $this->artisan('unopim:smart-import:feed', ['feed' => 'erp'])->assertSuccessful();

    expect(SmartImportRun::query()->where('feed', 'erp')->count())->toBe(2);
});

it('refuses a feed without an active user', function (): void {
    config(['smart_import.feeds' => ['erp' => ['disk' => 'erp', 'path' => 'out', 'user' => 'nobody@example.test']]]);

    $this->artisan('unopim:smart-import:feed', ['feed' => 'erp'])->assertFailed();

    expect(SmartImportRun::query()->where('feed', 'erp')->exists())->toBeFalse();
});

it('queues one copy when two commands fetch the same version', function (): void {
    Queue::fake();
    $admin = Admin::factory()->create(['status' => 1]);
    config(['smart_import.feeds.erp' => ['disk' => 'erp', 'path' => 'out', 'pattern' => 'stock-*', 'user' => $admin->email]]);

    $fetcher = new FeedFetcher;
    $overlapped = false;
    $this->partialMock(FeedFetcher::class)->shouldReceive('copy')->andReturnUsing(function (array $feed, string $path) use ($fetcher, &$overlapped): ?array {
        if (! $overlapped) {
            $overlapped = true;
            Artisan::call('unopim:smart-import:feed', ['feed' => 'erp']);
        }

        return $fetcher->copy($feed, $path);
    });

    $this->artisan('unopim:smart-import:feed', ['feed' => 'erp'])->assertSuccessful();

    Queue::assertPushed(AnalyseRun::class, 1);
    expect(SmartImportRun::query()->where('feed', 'erp')->count())->toBe(1)
        ->and(Storage::disk('private')->allFiles())->toHaveCount(1);
});

it('retries the same feed version after a failure', function (): void {
    Queue::fake();
    $admin = Admin::factory()->create(['status' => 1]);
    config(['smart_import.feeds.erp' => ['disk' => 'erp', 'path' => 'out', 'pattern' => 'stock-*', 'user' => $admin->email]]);
    $this->artisan('unopim:smart-import:feed', ['feed' => 'erp'])->assertSuccessful();
    SmartImportRun::query()->where('feed', 'erp')->update(['state' => RunState::Failed]);
    $this->artisan('unopim:smart-import:feed', ['feed' => 'erp'])->assertSuccessful();
    Queue::assertPushed(AnalyseRun::class, 1);
    $this->travel(1)->hours();

    $this->artisan('unopim:smart-import:feed', ['feed' => 'erp'])->assertSuccessful();
    $this->artisan('unopim:smart-import:feed', ['feed' => 'erp'])->assertSuccessful();

    Queue::assertPushed(AnalyseRun::class, 2);
    expect(SmartImportRun::query()->where('feed', 'erp')->where('state', RunState::Uploaded)->count())->toBe(1);

    config(['smart_import.limits.feed_attempts' => 2]);
    SmartImportRun::query()->where('feed', 'erp')->update(['state' => RunState::Failed]);
    $this->travel(1)->days();
    $this->artisan('unopim:smart-import:feed', ['feed' => 'erp'])->assertSuccessful();
    Queue::assertPushed(AnalyseRun::class, 2);
});

it('imports a feed run on its own only when a saved mapping read the file', function (?string $feed, string $source, bool $imports): void {
    $run = new SmartImportRun(['feed' => $feed, 'analysis' => ['source' => $source]]);

    expect($run->importsItself())->toBe($imports);
})->with([
    'feed with saved mapping' => ['erp', 'saved', true],
    'feed needing review'     => ['erp', 'names', false],
    'upload by a person'      => [null, 'saved', false],
]);

it('refuses a feed file larger than an upload may be', function (): void {
    Queue::fake();
    config(['smart_import.limits.file_kilobytes' => 1]);
    Storage::disk('erp')->put('out/stock-new.xlsx', str_repeat('x', 2048));

    $admin = Admin::factory()->create(['status' => 1]);

    config(['smart_import.feeds' => ['erp' => ['disk' => 'erp', 'path' => 'out', 'pattern' => 'stock-*', 'user' => $admin->email]]]);

    $this->artisan('unopim:smart-import:feed', ['feed' => 'erp'])->assertFailed();

    expect(SmartImportRun::query()->where('feed', 'erp')->exists())->toBeFalse()
        ->and(Storage::disk('private')->allFiles())->toBe([]);

    Queue::assertNotPushed(AnalyseRun::class);
});
