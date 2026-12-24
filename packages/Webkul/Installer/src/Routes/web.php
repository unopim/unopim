<?php

use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Webkul\Installer\Http\Controllers\InstallerController;
use Webkul\Installer\Http\Middleware\ThrottleInstallerRequests;

Route::controller(InstallerController::class)->group(function (): void {
    Route::get('install', 'index')->name('installer.index')->middleware(['install', 'web', 'installer_locale']);

    Route::prefix('install/api')->group(function (): void {
        Route::middleware(['web', ThrottleInstallerRequests::using('installer-connection'), 'install', 'installer_locale'])->group(function (): void {
            Route::post('check-elasticsearch', 'checkElasticsearch')->name('installer.check_elasticsearch');

            Route::post('check-database', 'checkDatabase')->name('installer.check_database');
        });

        Route::post('prepare', 'prepareInstall')->name('installer.prepare')
            ->middleware(['web', ThrottleInstallerRequests::using('installer-prepare'), 'install', 'installer_locale']);

        Route::middleware(['install', 'web', 'installer_locale', StartSession::class])->group(function (): void {
            Route::post('env-file-setup', 'envFileSetup')->name('installer.env_file_setup');

            Route::post('run-migration', 'runMigration')->name('installer.run_migration')->withoutMiddleware('web');

            Route::post('run-seeder', 'runSeeder')->name('installer.run_seeder')->withoutMiddleware('web');

            Route::post('admin-config-setup', 'adminConfigSetup')->name('installer.admin_config_setup')->withoutMiddleware('web');

            Route::get('process', 'processInstall')->name('installer.process')->withoutMiddleware('web');
        });
    });
});
