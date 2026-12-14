<?php

namespace Webkul\SmartImport\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Console\Commands\CleanRuns;
use Webkul\SmartImport\Console\Commands\RunFeed;
use Webkul\SmartImport\Listeners\GuardOwnImports;
use Webkul\SmartImport\Listeners\HideOwnImports;
use Webkul\SmartImport\Listeners\RecordOutcome;
use Webkul\SmartImport\Media\MediaLibrary;
use Webkul\SmartImport\Media\MediaStores;

class SmartImportServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        Route::middleware('web')->group(__DIR__.'/../Routes/web.php');

        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'smart-import');

        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        foreach (['data_transfer.imports.completed', 'data_transfer.imports.cancelled', 'data_transfer.import.validate.state_failed'] as $event) {
            Event::listen($event, RecordOutcome::class);
        }

        Event::listen('data_transfer.imports.grid.query.after', HideOwnImports::class);
        Event::listen('data_transfer.job_instance.visible', [GuardOwnImports::class, 'visible']);
        Event::listen('data_transfer.tracker.grid.query.after', [GuardOwnImports::class, 'tracker']);
        Event::listen('admin.dashboard.data_transfer.query.after', [GuardOwnImports::class, 'dashboard']);

        $this->loadTranslationsFrom(__DIR__.'/../Resources/lang', 'smart-import');

        if ($this->app->runningInConsole()) {
            $this->commands([RunFeed::class, CleanRuns::class]);

            $this->app->booted(function (): void {
                $this->scheduleFeeds($this->app->make(Schedule::class));
            });
        }
    }

    /**
     * Old runs are cleaned daily; feeds with a time or cron expression run on Laravel's scheduler.
     */
    protected function scheduleFeeds(Schedule $schedule): void
    {
        $schedule->command('unopim:smart-import:clean')->daily()->withoutOverlapping();

        foreach (config('smart_import.feeds', []) as $name => $feed) {
            $event = match (true) {
                isset($feed['cron']) => $schedule->command('unopim:smart-import:feed', [$name])->cron((string) $feed['cron']),
                isset($feed['at'])   => $schedule->command('unopim:smart-import:feed', [$name])->dailyAt((string) $feed['at']),
                default              => null,
            };

            $event?->withoutOverlapping();
        }
    }

    /**
     * Register services.
     *
     * Each registry is merged on its own so a package can add one entry without restating the rest;
     * a cached configuration holds them merged already.
     */
    public function register(): void
    {
        $this->app->scoped(Catalog::class);
        $this->app->scoped(MediaLibrary::class);
        $this->app->scoped(MediaStores::class);

        $this->mergeConfigFrom(__DIR__.'/../Config/menu.php', 'menu.admin');
        $this->mergeConfigFrom(__DIR__.'/../Config/acl.php', 'acl');

        if ($this->app->configurationIsCached()) {
            return;
        }

        $defaults = require __DIR__.'/../Config/smart_import.php';

        foreach ($defaults as $key => $entries) {
            config(["smart_import.{$key}" => array_merge($entries, config("smart_import.{$key}", []))]);
        }
    }
}
