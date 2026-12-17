<?php

use Illuminate\Support\Facades\Cache;
use Webkul\Admin\Listeners\DashboardCache;
use Webkul\Admin\Providers\EventServiceProvider;

it('drops every dashboard cache entry when flushed', function (): void {
    $keys = [
        'dashboard.total_catalogs',
        'dashboard.total_configurations',
        'dashboard.product_stats',
        'dashboard.needs_attention',
        'dashboard.channel_readiness',
    ];

    foreach ($keys as $key) {
        Cache::put($key, ['stale' => true], 3600);
    }

    app(DashboardCache::class)->flush();

    foreach ($keys as $key) {
        expect(Cache::has($key))->toBeFalse("{$key} survived the flush");
    }
});

it('flushes the dashboard cache after a bulk write outside eloquent', function (string $event): void {
    $listeners = (new EventServiceProvider(app()))->listens()[$event] ?? [];

    expect($listeners)->toContain([DashboardCache::class, 'flush']);
})->with([
    'import completed'        => 'data_transfer.imports.completed',
    'import cancelled'        => 'data_transfer.imports.cancelled',
    'demo data seeded'        => 'installer.demo_data.seed.after',
]);

it('retains configuration totals when only products have changed', function (string $event): void {
    Cache::put('dashboard.total_configurations', 42, 3600);
    Cache::put('dashboard.product_stats', [], 3600);

    event($event, ['ids' => [1]]);

    expect(Cache::get('dashboard.total_configurations'))->toBe(42)
        ->and(Cache::has('dashboard.product_stats'))->toBeFalse();
})->with(['catalog.product.bulk.edit.after', 'completeness.product.calculate.after']);
