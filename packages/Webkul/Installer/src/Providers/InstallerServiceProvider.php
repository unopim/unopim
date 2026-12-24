<?php

namespace Webkul\Installer\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Webkul\Installer\Console\Commands\DefaultUser as DefaultUserCommand;
use Webkul\Installer\Console\Commands\Installer as InstallerCommand;
use Webkul\Installer\Console\Commands\MarkInstalled as MarkInstalledCommand;
use Webkul\Installer\Console\Commands\PurgeUnusedImages as PurgeUnusedImagesCommand;
use Webkul\Installer\Console\Commands\RecordBaselineHistory as RecordBaselineHistoryCommand;
use Webkul\Installer\Console\Commands\SeedDemoData as SeedDemoDataCommand;
use Webkul\Installer\Console\Commands\Upgrade as UpgradeCommand;
use Webkul\Installer\Http\Middleware\Locale;
use Webkul\Installer\Http\Middleware\RedirectIfInstalled;
use Webkul\Installer\Listeners\Installer;

class InstallerServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap the application events.
     */
    public function boot(): void
    {
        $this->app['router']->middlewareGroup('install', [RedirectIfInstalled::class]);

        RateLimiter::for('installer-connection', fn (Request $request): Limit => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('installer-prepare', fn (Request $request): Limit => Limit::perMinute(5)->by($request->ip()));

        $this->loadRoutesFrom(__DIR__.'/../Routes/web.php');

        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'installer');

        $this->loadTranslationsFrom(__DIR__.'/../Resources/lang', 'installer');

        $this->app['router']->aliasMiddleware('installer_locale', Locale::class);

        Event::listen('unopim.installed', [Installer::class, 'installed']);
    }

    /**
     * Register the service provider
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../Config/installer.php', 'installer');

        $this->mergeConfigFrom(__DIR__.'/../Config/upgrade.php', 'upgrade');

        $this->registerCommands();
    }

    /**
     * Register the Installer Commands of this package.
     */
    protected function registerCommands(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                InstallerCommand::class,
                MarkInstalledCommand::class,
                DefaultUserCommand::class,
                PurgeUnusedImagesCommand::class,
                RecordBaselineHistoryCommand::class,
                SeedDemoDataCommand::class,
                UpgradeCommand::class,
            ]);
        }
    }
}
