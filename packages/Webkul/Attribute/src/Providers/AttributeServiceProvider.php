<?php

namespace Webkul\Attribute\Providers;

use Illuminate\Support\ServiceProvider;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Attribute\Services\AttributeService;
use Webkul\HistoryControl\Traits\RegistersBaselineHistoryModels;

class AttributeServiceProvider extends ServiceProvider
{
    use RegistersBaselineHistoryModels;

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        $this->registerConfig();

        $this->app->singleton(AttributeService::class, fn ($app): AttributeService => new AttributeService(
            $app->make(AttributeRepository::class)
        ));
    }

    /**
     * Register configuration.
     */
    public function registerConfig(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__).'/Config/attribute_types.php', 'attribute_types');
    }

    /**
     * Register services.
     */
    public function register(): void
    {
        $this->registerBaselineHistoryModels(__DIR__.'/../Config/history_baseline.php');
    }
}
