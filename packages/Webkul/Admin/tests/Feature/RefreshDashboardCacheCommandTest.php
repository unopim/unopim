<?php

use Illuminate\Support\Facades\Cache;
use Webkul\Core\Models\CoreConfig;
use Webkul\Core\Platform\ModuleGate;

/**
 * Every cache key `unopim:dashboard:refresh` warms, independent of
 * `Dashboard::PIM_WIDGETS` so a wrong mapping there can't make its own test pass.
 */
const DASHBOARD_CACHE_KEYS = [
    'dashboard.total_catalogs',
    'dashboard.total_configurations',
    'dashboard.product_stats',
    'dashboard.needs_attention',
    'dashboard.channel_readiness_by_locale',
];

it('skips every PIM-only widget, including channel readiness, while PIM is off', function (): void {
    config(['platform_modules.records' => ['name' => 'records', 'requires' => []]]);

    CoreConfig::query()->updateOrCreate(['code' => ModuleGate::CONFIG_KEY], ['value' => 'records']);

    app()->forgetScopedInstances();

    foreach (DASHBOARD_CACHE_KEYS as $key) {
        Cache::put($key, 'stale', now()->addHour());
    }

    $this->artisan('unopim:dashboard:refresh')->assertSuccessful();

    foreach (DASHBOARD_CACHE_KEYS as $key) {
        expect(Cache::get($key))->toBe('stale');
    }
});

it('warms every widget, including channel readiness, while PIM is on', function (): void {
    foreach (DASHBOARD_CACHE_KEYS as $key) {
        Cache::forget($key);
    }

    $this->artisan('unopim:dashboard:refresh')->assertSuccessful();

    foreach (DASHBOARD_CACHE_KEYS as $key) {
        expect(Cache::has($key))->toBeTrue();
    }
});
