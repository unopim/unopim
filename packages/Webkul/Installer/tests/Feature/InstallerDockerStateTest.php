<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Webkul\Core\RequestMemo;
use Webkul\Installer\Helpers\DatabaseManager;

it('recognizes a populated database when configuration comes from the environment', function (): void {
    $base = app()->basePath();
    $manager = app(DatabaseManager::class);
    DB::table('core_config')->where('code', DatabaseManager::INSTALLED_CONFIG_CODE)->delete();
    expect(DB::table('admins')->exists())->toBeTrue();

    try {
        app()->setBasePath($this->app->storagePath('framework/testing/environment-only'));
        app(RequestMemo::class)->forget(DatabaseManager::INSTALLED_MEMO_KEY);

        expect(file_exists(base_path('.env')))->toBeFalse()
            ->and($manager->isInstalled())->toBeTrue()
            ->and($manager->canStartMigration())->toBeFalse();
    } finally {
        app()->setBasePath($base);
    }
});

it('persists the Docker completion flag across repeated setup runs', function (): void {
    DB::table('core_config')->where('code', DatabaseManager::INSTALLED_CONFIG_CODE)->delete();

    $this->artisan('unopim:install:mark-complete')->assertSuccessful();
    $this->artisan('unopim:install:mark-complete')->assertSuccessful();

    expect(app(DatabaseManager::class)->isMarkedInstalled())->toBeTrue()
        ->and(DB::table('core_config')->where('code', DatabaseManager::INSTALLED_CONFIG_CODE)->count())->toBe(1);

    Schema::shouldReceive('hasTable')->with('admins')->andReturn(false);
    Schema::shouldReceive('hasTable')->with('core_config')->andReturn(true);

    expect(app(DatabaseManager::class)->canStartMigration())->toBeFalse();
});

it('allows initial migration of an empty schema and propagates inspection errors', function (): void {
    $manager = app(DatabaseManager::class);

    Schema::shouldReceive('hasTable')->with('admins')->once()->andReturn(false);
    Schema::shouldReceive('hasTable')->with('core_config')->once()->andReturn(false);

    expect($manager->canStartMigration())->toBeTrue();

    Schema::shouldReceive('hasTable')->with('admins')->once()->andThrow(new RuntimeException('Database unavailable'));

    expect(fn () => $manager->canStartMigration())->toThrow(RuntimeException::class);
});

it('seals externally managed databases only after an administrator exists', function (): void {
    DB::table('core_config')->where('code', DatabaseManager::INSTALLED_CONFIG_CODE)->delete();
    Schema::shouldReceive('hasTable')->with('admins')->twice()->andReturn(false, true);

    $this->artisan('unopim:install:mark-complete', ['--if-populated' => true])->assertSuccessful();
    expect(DB::table('core_config')->where('code', DatabaseManager::INSTALLED_CONFIG_CODE)->exists())->toBeFalse();

    $this->artisan('unopim:install:mark-complete', ['--if-populated' => true])->assertSuccessful();
    expect(DB::table('core_config')->where('code', DatabaseManager::INSTALLED_CONFIG_CODE)->exists())->toBeTrue();
});
