<?php

use Fruitcake\LaravelDebugbar\LaravelDebugbar;
use Fruitcake\LaravelDebugbar\ServiceProvider as LaravelDebugbarServiceProvider;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Webkul\Core\Http\Middleware\EnableDebugForAllowedIps;
use Webkul\Core\Models\CoreConfig;

function seedDebug(string $enabled, string $ips): void
{
    // Remove any rows carried over in the shared test database so the seeded
    // values are the ones the repository resolves.
    CoreConfig::where('code', 'like', 'general.debug.settings.%')->delete();

    CoreConfig::create(['code' => 'general.debug.settings.enabled', 'value' => $enabled]);
    CoreConfig::create(['code' => 'general.debug.settings.allowed_ips', 'value' => $ips]);

    Cache::flush();
}

it('registers the debug settings section in the configuration tree', function (): void {
    $section = collect(config('core'))->firstWhere('key', 'general.debug.settings');

    expect($section)->not->toBeNull();

    $fields = collect($section['fields'])->pluck('name');

    expect($fields)->toContain('enabled')->and($fields)->toContain('allowed_ips');
});

it('enables debug for an allow-listed IP when IP-based debug is on', function (): void {
    seedDebug('1', '10.0.0.5, 127.0.0.1');

    config(['app.debug' => false]);

    (new EnableDebugForAllowedIps)->handle(
        Request::create('/x', 'GET', server: ['REMOTE_ADDR' => '10.0.0.5']),
        fn (Request $request): Response => response('ok')
    );

    expect(config('app.debug'))->toBeTrue()
        ->and(app(LaravelDebugbar::class)->isEnabled())->toBeTrue();

    app(LaravelDebugbar::class)->disable();
});

it('does not enable debug for a non allow-listed IP', function (): void {
    seedDebug('1', '10.0.0.5');

    config(['app.debug' => false]);
    config(['debugbar.enabled' => true]);

    (new EnableDebugForAllowedIps)->handle(
        Request::create('/x', 'GET', server: ['REMOTE_ADDR' => '203.0.113.9']),
        fn (Request $request): Response => response('ok')
    );

    expect(config('app.debug'))->toBeFalse()
        ->and(config('debugbar.enabled'))->toBeFalse();
});

it('does not enable debug when the feature is disabled', function (): void {
    seedDebug('0', '10.0.0.5');

    config(['app.debug' => false]);

    (new EnableDebugForAllowedIps)->handle(
        Request::create('/x', 'GET', server: ['REMOTE_ADDR' => '10.0.0.5']),
        fn (Request $request): Response => response('ok')
    );

    expect(config('app.debug'))->toBeFalse();
});

it('enables debug using forwarded client IP when request comes through a trusted proxy', function (): void {
    seedDebug('1', '198.51.100.25');

    config(['app.debug' => false]);

    // The loopback proxy is trusted, so Request::ip() honours its X-Forwarded-For.
    Request::setTrustedProxies(['127.0.0.1'], Request::HEADER_X_FORWARDED_FOR);

    try {
        $request = Request::create('/x', 'GET', server: ['REMOTE_ADDR' => '127.0.0.1']);
        $request->headers->set('X-Forwarded-For', '198.51.100.25');

        (new EnableDebugForAllowedIps)->handle(
            $request,
            fn (Request $request): Response => response('ok')
        );

        expect(config('app.debug'))->toBeTrue();
    } finally {
        Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);
    }
});

it('passes the request through with debug off when the configuration is unreadable pre-install', function (): void {
    $core = Mockery::mock(app('core'))->makePartial();
    $core->shouldReceive('getConfigData')->andThrow(
        new QueryException('mysql', 'select * from core_config', [], new RuntimeException('Base table or view not found'))
    );

    app()->instance('core', $core);

    config(['app.debug' => false]);
    config(['debugbar.enabled' => true]);

    $response = (new EnableDebugForAllowedIps)->handle(
        Request::create('/install', 'GET', server: ['REMOTE_ADDR' => '127.0.0.1']),
        fn (Request $request): Response => response('ok')
    );

    expect($response->getContent())->toBe('ok')
        ->and(config('app.debug'))->toBeFalse()
        ->and(config('debugbar.enabled'))->toBeTrue();
});

it('does not enable debug when an untrusted client spoofs a forwarded header', function (): void {
    seedDebug('1', '10.0.0.5');

    config(['app.debug' => false]);
    config(['debugbar.enabled' => true]);

    // No trusted proxies: the attacker connects directly (203.0.113.9) and forges
    // X-Forwarded-For for an allow-listed IP. Request::ip() must ignore the header
    // and return the real REMOTE_ADDR, so debug stays off.
    Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);

    $request = Request::create('/x', 'GET', server: ['REMOTE_ADDR' => '203.0.113.9']);
    $request->headers->set('X-Forwarded-For', '10.0.0.5');

    (new EnableDebugForAllowedIps)->handle(
        $request,
        fn (Request $request): Response => response('ok')
    );

    expect(config('app.debug'))->toBeFalse()
        ->and(config('debugbar.enabled'))->toBeFalse();
});

it('only keeps the environment bar for eligible requests when database debugging is off', function (?bool $enabled, bool $debug, string $allowed, bool $expected): void {
    seedDebug('0', '');
    config(['debugbar.enabled' => $enabled, 'app.debug' => $debug, 'app.debug_allowed_ips' => $allowed]);
    $bar = app(LaravelDebugbar::class);
    $bar->enable();

    (new EnableDebugForAllowedIps)->handle(
        Request::create('/x', 'GET', server: ['REMOTE_ADDR' => '10.0.0.5']),
        fn (Request $request): Response => response('ok')
    );

    expect($bar->isEnabled())->toBe($expected);
    $bar->disable();
})->with([
    'explicitly enabled'      => [true, false, '', true],
    'stale worker'            => [false, true, '', false],
    'disabled by default'     => [null, false, '', false],
    'inherits debug mode'     => [null, true, '', true],
    'outside deployment list' => [true, true, '10.0.0.6', false],
    'inside deployment list'  => [true, true, '10.0.0.5', true],
]);

it('disables the bar before injecting responses outside the web group', function (): void {
    config(['debugbar.enabled' => true, 'app.debug_allowed_ips' => '10.0.0.5']);
    app(LaravelDebugbar::class)->enable();

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->get('/up')->assertOk();

    expect(app(LaravelDebugbar::class)->isEnabled())->toBeFalse();
});

it('checks IP restrictions before every debug bar controller', function (): void {
    seedDebug('0', '');
    config(['debugbar.force_allow_enable' => true, 'debugbar.enabled' => true, 'app.debug_allowed_ips' => '10.0.0.5']);
    app()->register(LaravelDebugbarServiceProvider::class, force: true);
    Route::getRoutes()->refreshNameLookups();
    app(LaravelDebugbar::class)->enable();

    $route = Route::getRoutes()->getByName('debugbar.openhandler');

    expect($route)->not->toBeNull()
        ->and($route->gatherMiddleware())->toContain(EnableDebugForAllowedIps::class);

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
        ->get(route('debugbar.openhandler'))
        ->assertNotFound();
});
