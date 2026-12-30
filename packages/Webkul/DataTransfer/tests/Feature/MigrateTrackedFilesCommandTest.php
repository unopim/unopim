<?php

use Illuminate\Support\Facades\Storage;
use Webkul\DataTransfer\Helpers\Export;
use Webkul\DataTransfer\Models\JobInstances;
use Webkul\DataTransfer\Models\JobTrack;

/**
 * Create a completed export job tracking a path that only exists on the public disk.
 */
function trackedOnPublicDisk(string $path, string $contents = "sku,name\nBATT-1,Battery\n"): JobTrack
{
    $jobInstance = JobInstances::create([
        'code'                => 'migrate-'.uniqid(),
        'entity_type'         => 'products',
        'type'                => 'export',
        'action'              => 'export',
        'validation_strategy' => 'stop-on-errors',
        'file_path'           => $path,
    ]);

    Storage::disk('public')->put($path, $contents);

    return JobTrack::create([
        'state'               => Export::STATE_COMPLETED,
        'type'                => 'export',
        'action'              => 'export',
        'validation_strategy' => 'stop-on-errors',
        'file_path'           => $path,
        'meta'                => json_encode($jobInstance->toArray()),
        'job_instances_id'    => $jobInstance->id,
        'started_at'          => now(),
        'completed_at'        => now(),
    ]);
}

describe('Migrate tracked files to the private disk', function (): void {
    beforeEach(function (): void {
        Storage::fake('public');
        Storage::fake('private');
    });

    it('lists public-disk files without moving them by default', function (): void {
        $path = 'exports/legacy-'.uniqid().'/products.csv';

        trackedOnPublicDisk($path);

        $this->artisan('unopim:data-transfer:migrate-tracked-files')
            ->expectsOutputToContain($path)
            ->assertSuccessful();

        expect(Storage::disk('public')->fileExists($path))->toBeTrue();
        expect(Storage::disk('private')->fileExists($path))->toBeFalse();
    });

    it('moves public-disk files to the private disk with --move', function (): void {
        $path = 'exports/legacy-'.uniqid().'/products.csv';

        trackedOnPublicDisk($path, "sku,name\nBATT-2,Charger\n");

        $this->artisan('unopim:data-transfer:migrate-tracked-files', ['--move' => true])
            ->expectsOutputToContain(trans('data_transfer::app.job.migrate.moved', ['count' => 1]))
            ->assertSuccessful();

        expect(Storage::disk('public')->fileExists($path))->toBeFalse();
        expect(Storage::disk('private')->fileExists($path))->toBeTrue();
        expect(Storage::disk('private')->get($path))->toBe("sku,name\nBATT-2,Charger\n");
    });

    it('moves every file of a tracked 2.x media export folder', function (): void {
        $folder = 'exports/legacy-media-'.uniqid();

        $jobInstance = JobInstances::create([
            'code'                => 'migrate-'.uniqid(),
            'entity_type'         => 'products',
            'type'                => 'export',
            'action'              => 'export',
            'validation_strategy' => 'stop-on-errors',
            'file_path'           => $folder,
        ]);

        Storage::disk('public')->put("{$folder}/product.csv", "sku\nBATT-1\n");
        Storage::disk('public')->put("{$folder}/media/front.jpg", 'binary');

        JobTrack::create([
            'state'               => Export::STATE_COMPLETED,
            'type'                => 'export',
            'action'              => 'export',
            'validation_strategy' => 'stop-on-errors',
            'file_path'           => $folder,
            'meta'                => json_encode($jobInstance->toArray()),
            'job_instances_id'    => $jobInstance->id,
            'started_at'          => now(),
            'completed_at'        => now(),
        ]);

        $this->artisan('unopim:data-transfer:migrate-tracked-files', ['--move' => true])
            ->assertSuccessful();

        expect(Storage::disk('public')->exists($folder))->toBeFalse();
        expect(Storage::disk('private')->get("{$folder}/product.csv"))->toBe("sku\nBATT-1\n");
        expect(Storage::disk('private')->get("{$folder}/media/front.jpg"))->toBe('binary');
    });

    it('leaves a file already on the private disk alone', function (): void {
        $path = 'exports/legacy-'.uniqid().'/products.csv';

        trackedOnPublicDisk($path);

        Storage::disk('private')->put($path, 'already-private');

        $this->artisan('unopim:data-transfer:migrate-tracked-files', ['--move' => true])
            ->assertSuccessful();

        expect(Storage::disk('public')->fileExists($path))->toBeTrue();
        expect(Storage::disk('private')->get($path))->toBe('already-private');
    });

    it('reports nothing pending when no tracked file is left on the public disk', function (): void {
        $this->artisan('unopim:data-transfer:migrate-tracked-files')
            ->expectsOutputToContain(trans('data_transfer::app.job.migrate.nothing-pending'))
            ->assertSuccessful();
    });
});
