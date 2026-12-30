<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Webkul\AiAgent\Chat\Tools\ExportProducts;
use Webkul\AiAgent\Models\Proposal;
use Webkul\User\Models\Admin;

it('deletes expired chat uploads kept in per-conversation folders', function () {
    $directory = storage_path('app/public/ai-agent/images/0/'.sha1('cleanup-test'));
    File::ensureDirectoryExists($directory);

    $expired = $directory.'/expired.png';
    $recent = $directory.'/recent.png';
    File::put($expired, 'x');
    File::put($recent, 'x');
    touch($expired, now()->subDays(8)->timestamp);

    $this->artisan('ai-agent:cleanup')->assertSuccessful();

    expect(File::exists($expired))->toBeFalse()
        ->and(File::exists($recent))->toBeTrue();

    File::deleteDirectory(dirname($directory));
});

it('deletes expired ai exports from the private export disk', function (): void {
    Storage::fake(ExportProducts::DISK);

    $disk = Storage::disk(ExportProducts::DISK);
    $disk->put(ExportProducts::DIRECTORY.'/1/expired.csv', 'x');
    $disk->put(ExportProducts::DIRECTORY.'/1/recent.csv', 'x');
    touch($disk->path(ExportProducts::DIRECTORY.'/1/expired.csv'), now()->subDays(8)->timestamp);

    $this->artisan('ai-agent:cleanup')->assertSuccessful();

    expect($disk->exists(ExportProducts::DIRECTORY.'/1/expired.csv'))->toBeFalse()
        ->and($disk->exists(ExportProducts::DIRECTORY.'/1/recent.csv'))->toBeTrue();
});

it('deletes old proposals but keeps recent ones and any still being applied', function (): void {
    $admin = Admin::factory()->create();

    $proposal = fn (string $status, int $daysAgo): Proposal => tap(
        Proposal::query()->create([
            'user_id'   => $admin->id,
            'tool'      => 'update_product',
            'arguments' => [],
            'context'   => [],
            'status'    => $status,
        ]),
        fn (Proposal $row): int => DB::table('ai_agent_proposals')->where('id', $row->id)->update(['created_at' => now()->subDays($daysAgo)]),
    );

    $oldPending = $proposal('pending', 8);
    $oldApplied = $proposal('applied', 30);
    $oldApplying = $proposal('applying', 8);
    $recent = $proposal('rejected', 1);

    $this->artisan('ai-agent:cleanup', ['--dry-run' => true])
        ->expectsOutputToContain('Would delete 2 proposal')
        ->assertSuccessful();

    expect(Proposal::query()->count())->toBe(4);

    $this->artisan('ai-agent:cleanup')->assertSuccessful();

    expect(Proposal::query()->pluck('id')->sort()->values()->all())
        ->toBe(collect([$oldApplying->id, $recent->id])->sort()->values()->all())
        ->and($oldPending->fresh())->toBeNull()
        ->and($oldApplied->fresh())->toBeNull();
});
