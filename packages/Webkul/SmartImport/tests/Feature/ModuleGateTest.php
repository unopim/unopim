<?php

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Webkul\Core\Tests\Concerns\InteractsWithPlatformModules;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Jobs\AnalyseRun;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Providers\SmartImportServiceProvider;
use Webkul\SmartImport\Services\RunAnalyser;
use Webkul\User\Models\Admin;

uses(InteractsWithPlatformModules::class);

beforeEach(function (): void {
    config(['platform_modules.records' => ['name' => 'records', 'requires' => []]]);
});

it('exposes the smart import menu, ACL and routes only while PIM is on', function (string $module, bool $available): void {
    $gate = $this->setPlatformModules($module);
    $this->loginWithPermissions('all');

    $menu = app('unopim.admin.menu')['tree']->items;
    expect(isset($menu['data_transfer']['children']['smart_imports']))->toBe($available)
        ->and($gate->allowsKey('data_transfer.smart_imports.execute'))->toBe($available);

    foreach (Route::getRoutes() as $route) {
        if ($route->named('admin.smart_imports.*')) {
            expect($gate->allowsRoute($route->getName()))->toBe($available);
        }
    }

    $this->get(route('admin.smart_imports.index'))->assertStatus($available ? 200 : 404);
})->with([['records', false], ['pim', true]]);

it('refuses a configured feed before copying its file while PIM is off', function (): void {
    $this->setPlatformModules('records');
    Storage::fake('private');
    Storage::fake('supplier')->put('products.csv', "sku,name\nA,Shirt\n");
    Bus::fake();

    $owner = Admin::factory()->create(['status' => 1]);
    config(['smart_import.feeds.stock' => ['disk' => 'supplier', 'user' => $owner->email]]);

    $this->artisan('unopim:smart-import:feed', ['feed' => 'stock'])->assertFailed();

    expect(SmartImportRun::query()->where('feed', 'stock')->exists())->toBeFalse()
        ->and(Storage::disk('private')->allFiles())->toBe([]);
    Bus::assertNothingDispatched();
});

it('skips scheduled feeds while PIM is off and resumes them when enabled', function (): void {
    config(['smart_import.feeds' => ['stock' => ['at' => '05:30']]]);
    $schedule = new Schedule;
    (new ReflectionMethod(SmartImportServiceProvider::class, 'scheduleFeeds'))
        ->invoke(new SmartImportServiceProvider(app()), $schedule);
    $feed = collect($schedule->events())->sole(fn (Event $event): bool => str_contains($event->command, 'smart-import:feed'));

    $this->setPlatformModules('records');
    expect($feed->filtersPass(app()))->toBeFalse();

    $this->setPlatformModules('pim');
    expect($feed->filtersPass(app()))->toBeTrue();
});

it('stops a queued run when PIM is switched off after dispatch', function (): void {
    $this->setPlatformModules('pim');
    $owner = $this->loginAsAdmin();
    $run = SmartImportRun::query()->forceCreate([
        'admin_id'  => $owner->id,
        'file_name' => 'products.csv',
        'state'     => RunState::Uploaded,
    ]);
    $job = new AnalyseRun($run);

    $this->setPlatformModules('records');
    $this->mock(RunAnalyser::class)->shouldNotReceive('analyse');
    Bus::fake();

    $job->handle();

    expect($run->refresh()->state)->toBe(RunState::Failed)
        ->and($run->errorMessage())->toBe(trans('data_transfer::app.job.module-disabled', ['type' => 'products']));
    Bus::assertNothingDispatched();
});
