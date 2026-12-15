<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Webkul\DataTransfer\Models\JobInstances;
use Webkul\DataTransfer\Models\JobTrack;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Jobs\PublishRun;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Publishing\Publisher;
use Webkul\SmartImport\Services\RecipeKeeper;
use Webkul\User\Contracts\Admin;

beforeEach(function (): void {
    Storage::fake('private');
});

function hardeningRun(Admin $owner): SmartImportRun
{
    Storage::disk('private')->put($path = 'smart-imports/'.uniqid().'.csv', "sku,name\nA-1,Shirt\n");

    return SmartImportRun::query()->forceCreate([
        'admin_id'   => $owner->id,
        'file_name'  => 'products.csv',
        'file_path'  => $path,
        'state'      => RunState::Ready,
        'definition' => ['targets' => [['from' => 'sku', 'to' => 'sku']], 'defaults' => ['family' => 'default', 'channel' => 'default', 'locale' => 'en_US']],
        'analysis'   => ['columns' => [['column' => 'sku', 'filled' => 1, 'distinct' => 1, 'samples' => ['A-1']]], 'sheets' => ['csv']],
        'totals'     => ['rows' => 1, 'ready' => 1, 'problems' => []],
    ]);
}

it('keeps the downloads of a run from an admin who cannot execute imports', function (string $route): void {
    $admin = $this->loginWithPermissions(permissions: ['dashboard', 'data_transfer', 'data_transfer.smart_imports']);
    $run = hardeningRun($admin);

    $this->get(route($route, $run->id))->assertForbidden();
})->with(['admin.smart_imports.report', 'admin.smart_imports.file']);

it('preserves supplier text inside the hidden option value on the Problems tab', function (): void {
    $value = 'Shelf "A" & <medium>';
    $html = view('smart-import::show.problem', [
        'index'   => 0,
        'problem' => ['label' => 'Size', 'column' => 'size', 'value' => $value, 'solution' => 'option', 'attribute_id' => 1],
    ])->render();

    $dom = new DOMDocument;
    $dom->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
    $fields = (new DOMXPath($dom))->query('//input[@name="fixes[0][value]"]');

    expect($html)->toContain('value="'.e($value).'"')
        ->and($fields->length)->toBe(1)
        ->and($fields->item(0)->getAttribute('value'))->toBe($value);
});

it('gives the downloads of a run to an admin who can execute imports', function (string $route): void {
    $admin = $this->loginWithPermissions(permissions: ['dashboard', 'data_transfer', 'data_transfer.smart_imports', 'data_transfer.smart_imports.execute']);
    $run = hardeningRun($admin);

    $this->get(route($route, $run->id))->assertOk();
})->with(['admin.smart_imports.report', 'admin.smart_imports.file']);

it('can retry an import when saving the mapping or dispatching publication fails', function (string $failure): void {
    $run = hardeningRun($this->loginWithPermissions('all'));
    $run->update(['fingerprint' => sha1('sku')]);
    $url = route('admin.smart_imports.import', $run->id);

    if ($failure === 'recipe') {
        $this->mock(RecipeKeeper::class)->shouldReceive('keep')->once()->andThrow(new RuntimeException('unavailable'));
    } else {
        Bus::shouldReceive('dispatch')->once()->andThrow(new RuntimeException('unavailable'));
    }

    $this->postJson($url)->assertServerError();
    expect($run->refresh()->state)->toBe(RunState::Ready)
        ->and($run->importing_since)->toBeNull();

    app()->forgetInstance(RecipeKeeper::class);
    Bus::fake();
    $this->postJson($url)->assertOk();
    Bus::assertDispatched(PublishRun::class);
})->with(['recipe', 'queue']);

it('shows the download links only to an admin who can execute imports', function (bool $mayExecute): void {
    $admin = $this->loginWithPermissions(permissions: ['dashboard', 'data_transfer', 'data_transfer.smart_imports', ...($mayExecute ? ['data_transfer.smart_imports.execute'] : [])]);
    $run = hardeningRun($admin);

    $run->update(['state' => RunState::Completed, 'totals' => ['rows' => 1, 'ready' => 0, 'imported' => 1, 'problems' => [['code' => 'price_zero', 'rows' => 1, 'level' => 'warn', 'column' => 'price']]]]);

    $response = $this->get(route('admin.smart_imports.show', $run->id))->assertOk();

    foreach (['admin.smart_imports.report', 'admin.smart_imports.file'] as $route) {
        $mayExecute ? $response->assertSee(route($route, $run->id)) : $response->assertDontSee(route($route, $run->id));
    }
})->with(['executor' => [true], 'viewer' => [false]]);

it('refuses a csv whose content is not text', function (string $content): void {
    Bus::fake();
    $this->loginWithPermissions(permissions: ['dashboard', 'data_transfer', 'data_transfer.smart_imports', 'data_transfer.smart_imports.create']);

    file_put_contents($path = tempnam(sys_get_temp_dir(), 'si'), $content);

    $this->postJson(route('admin.smart_imports.store'), ['file' => new UploadedFile($path, 'products.csv', null, null, true)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');

    expect(SmartImportRun::query()->count())->toBe(0);
})->with([
    'png' => [base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==')],
    'zip' => ["PK\x03\x04\x14\x00\x00\x00\x00\x00".str_repeat("\x00", 40)],
]);

it('keeps a published run of another admin out of the dashboard data transfers', function (bool $isOwner): void {
    $owner = $this->loginWithPermissions(permissions: ['dashboard']);

    $profile = JobInstances::query()->create(['code' => 'smart-import-'.uniqid(), 'entity_type' => 'products', 'type' => 'import', 'action' => 'append', 'validation_strategy' => 'skip-errors', 'allowed_errors' => 0, 'field_separator' => ';', 'file_path' => Publisher::FILE_PREFIX.uniqid().'.csv']);
    $track = JobTrack::query()->create(['state' => 'completed', 'type' => 'import', 'action' => 'append', 'validation_strategy' => 'skip-errors', 'allowed_errors' => 0, 'meta' => $profile->toArray(), 'job_instances_id' => $profile->id, 'user_id' => $owner->id]);

    if (! $isOwner) {
        $this->loginWithPermissions(permissions: ['dashboard']);
    }

    $stats = $this->getJson(route('admin.dashboard.stats', ['type' => 'data-transfer-status']))->assertOk()->json('statistics');
    $ids = array_column($stats['recentJobs'], 'id');
    expect((int) ($stats['jobSummary']['completed'] ?? 0))->toBe($isOwner ? 1 : 0);

    $isOwner ? expect($ids)->toContain($track->id) : expect($ids)->not->toContain($track->id);
})->with(['owner' => [true], 'other admin' => [false]]);
