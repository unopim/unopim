<?php

use Illuminate\Support\Facades\Storage;
use Webkul\SmartImport\Enums\RowStatus;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Models\SmartImportRun;

beforeEach(function (): void {
    Storage::fake('private');
    Storage::fake('public');
});

function oldRun(string $name, RunState $state, int $days, bool $imported = false): SmartImportRun
{
    Storage::disk('private')->put("smart-imports/{$name}.csv", 'sku');
    Storage::disk('public')->put("import-images/{$name}/1/a.jpg", 'a');

    $run = SmartImportRun::query()->create([
        'file_name'  => "{$name}.csv",
        'file_path'  => "smart-imports/{$name}.csv",
        'media_path' => "import-images/{$name}",
        'state'      => $state,
    ]);

    if ($imported) {
        $run->rows()->create(['number' => 2, 'sku' => 'A-1', 'status' => RowStatus::Imported->value, 'fields' => [], 'problems' => []]);
    }

    SmartImportRun::query()->whereKey($run->id)->update(['updated_at' => now()->subDays($days)]);

    return $run;
}

it('removes the files of runs older than the days to keep, but not images imported products use', function (): void {
    config(['smart_import.limits.keep_days' => 14]);

    $imported = oldRun('imported', RunState::Completed, 20, imported: true);
    $abandoned = oldRun('abandoned', RunState::NeedsReview, 20);
    $recent = oldRun('recent', RunState::Completed, 2);
    $busy = oldRun('busy', RunState::Importing, 20);

    $this->artisan('unopim:smart-import:clean')->assertSuccessful();

    Storage::disk('private')->assertMissing(['smart-imports/imported.csv', 'smart-imports/abandoned.csv']);
    Storage::disk('private')->assertExists(['smart-imports/recent.csv', 'smart-imports/busy.csv']);
    Storage::disk('public')->assertExists(['import-images/imported/1/a.jpg', 'import-images/recent/1/a.jpg', 'import-images/busy/1/a.jpg']);
    Storage::disk('public')->assertMissing('import-images/abandoned/1/a.jpg');

    expect($imported->fresh()->file_path)->toBeNull()
        ->and($abandoned->fresh()->isEditable())->toBeFalse()
        ->and($recent->fresh()->file_path)->not->toBeNull()
        ->and($busy->fresh()->file_path)->not->toBeNull();
});
