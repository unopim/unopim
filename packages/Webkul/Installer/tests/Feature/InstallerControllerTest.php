<?php

use Illuminate\Cache\RateLimiter;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Js;
use Illuminate\Support\Str;
use Webkul\Installer\Helpers\DatabaseManager;
use Webkul\Installer\Helpers\EnvironmentManager;
use Webkul\Installer\Helpers\ServerRequirements;
use Webkul\Installer\Http\Controllers\InstallerController;
use Webkul\Installer\Http\Middleware\ThrottleInstallerRequests;

beforeEach(function () {

    $this->withoutMiddleware();

    $this->adminCredentials = ['admin' => 'Test Admin', 'email' => 'admin@example.com', 'password' => 'test password 123'];

    config(['app.url' => 'http://localhost']);
    URL::forceRootUrl('http://localhost');

    $this->marker = storage_path('installed');
    $this->markerExisted = file_exists($this->marker);
    $this->markerContents = $this->markerExisted ? file_get_contents($this->marker) : null;

    if ($this->markerExisted) {
        unlink($this->marker);
    }

    DB::table('core_config')->where('code', 'installer.installed')->delete();

    // Fake the not-yet-installed DB state so the abortIfDatabasePopulated() guard
    // allows the env-file-setup steps against the always-seeded test database.
    app()->instance(DatabaseManager::class, new class extends DatabaseManager
    {
        public function isInstalled(): bool
        {
            return false;
        }

        public function isMarkedInstalled(): bool
        {
            return false;
        }
    });
});

afterEach(function () {
    if ($this->markerExisted) {
        file_put_contents($this->marker, $this->markerContents);
    } elseif (file_exists($this->marker)) {
        unlink($this->marker);
    }

    DB::table('core_config')->where('code', 'installer.installed')->delete();
});

it('requires database settings before advancing or preparing the installation', function (string $missing): void {
    $connection = config('database.default');
    config([
        "database.connections.{$connection}.url"        => null,
        "database.connections.{$connection}.database"   => 'installer_test',
        "database.connections.{$connection}.username"   => 'installer_user',
        "database.connections.{$connection}.password"   => 'test-password',
        "database.connections.{$connection}.{$missing}" => '',
    ]);

    foreach (['check-database', 'prepare'] as $endpoint) {
        $payload = $endpoint === 'prepare' ? ['admin' => $this->adminCredentials] : [];

        $this->postJson('/install/api/'.$endpoint, $payload)
            ->assertUnprocessable()
            ->assertJsonPath('step', 'envDatabase');
    }
})->with(['database', 'username', 'password']);

it('uses URL-only credentials for the database summary without rendering the password', function (): void {
    $connection = config('database.default');
    config([
        "database.connections.{$connection}.url"      => 'postgres://url_user:private%40password@db.example.test:5433/catalog',
        "database.connections.{$connection}.database" => '',
        "database.connections.{$connection}.username" => '',
        "database.connections.{$connection}.password" => '',
    ]);

    $this->get('/install')->assertOk()
        ->assertViewHas('environmentSummary', fn (array $summary): bool => $summary['credentials_complete']
            && $summary['connection'] === 'pgsql'
            && $summary['host'] === 'db.example.test'
            && $summary['port'] === '5433'
            && $summary['database'] === 'catalog'
            && $summary['username'] === 'url_user')
        ->assertDontSee('private@password')
        ->assertDontSee('private%40password');
});

it('uses the application timezone until an administrator chooses another one', function (): void {
    config(['app.timezone' => 'Asia/Kolkata']);

    $this->get('/install')->assertOk()
        ->assertSee('timezone: '.Js::from('Asia/Kolkata'), false)
        ->assertSee('v-model="adminParams.timezone"', false);
});

it('returns a database step error for a missing SQLite file', function (): void {
    $original = config('database.default');
    config([
        'database.default'                     => 'sqlite',
        'database.connections.sqlite.database' => storage_path('missing-'.Str::uuid().'.sqlite'),
    ]);

    try {
        foreach (['check-database', 'prepare'] as $endpoint) {
            $this->postJson('/install/api/'.$endpoint, ['admin' => $this->adminCredentials])
                ->assertUnprocessable()
                ->assertJsonPath('step', 'envDatabase');
        }
    } finally {
        DB::purge('sqlite');
        DB::setDefaultConnection($original);
    }
});

it('runs CSRF protection before consuming the installer rate limit', function (string $name, string $limiter): void {
    $router = app('router');
    $middleware = $router->gatherRouteMiddleware($router->getRoutes()->getByName($name));
    $csrf = array_search(PreventRequestForgery::class, $middleware, true);
    $throttle = array_search(ThrottleInstallerRequests::using($limiter), $middleware, true);

    expect($csrf)->toBeInt()->and($throttle)->toBeInt()->toBeGreaterThan($csrf);
})->with([
    ['installer.prepare', 'installer-prepare'],
    ['installer.check_database', 'installer-connection'],
    ['installer.check_elasticsearch', 'installer-connection'],
]);

it('limits preparation independently from the connection checks before probing the database', function (): void {
    $this->withMiddleware();
    config(['elasticsearch.connection' => 'missing']);

    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/install/api/check-elasticsearch')->assertUnprocessable();
    }

    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/install/api/prepare')->assertUnprocessable();
    }

    $database = $this->mock(DatabaseManager::class);
    $database->shouldNotReceive('isMarkedInstalled', 'isInstalled');

    foreach (['check-database', 'check-elasticsearch', 'prepare'] as $endpoint) {
        $this->postJson('/install/api/'.$endpoint)
            ->assertTooManyRequests()
            ->assertHeader('Retry-After');
    }
});

it('throttles before migrations when the database cache table is missing', function (): void {
    $path = storage_path('framework/testing/installer-'.Str::uuid());
    config([
        'cache.default'               => 'database',
        'cache.stores.database.table' => 'missing_installer_cache',
        'cache.stores.file.path'      => $path,
        'session.driver'              => 'file',
        'session.files'               => $path.'/sessions',
    ]);
    File::ensureDirectoryExists($path.'/sessions');
    Cache::forgetDriver(['file', 'database']);
    app()->forgetInstance(RateLimiter::class);
    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
    $this->withMiddleware();

    DB::connection()->beforeExecuting(function (string $query): void {
        expect($query)->not->toContain('missing_installer_cache');
    });

    try {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/install/api/check-database')->assertOk()->assertJsonPath('success', true);
            $this->postJson('/install/api/prepare')->assertUnprocessable();
        }

        foreach (['check-database', 'check-elasticsearch', 'prepare'] as $endpoint) {
            $this->postJson('/install/api/'.$endpoint)->assertTooManyRequests()->assertHeader('Retry-After');
        }

        expect(config('cache.default'))->toBe('database');
    } finally {
        File::deleteDirectory($path);
    }
});

it('reports incomplete Elasticsearch credentials on both installer endpoints', function (string $mode, array $settings): void {
    config([
        'elasticsearch.enabled'             => true,
        'elasticsearch.connection'          => $mode,
        "elasticsearch.connections.{$mode}" => $settings,
    ]);

    foreach (['check-elasticsearch', 'prepare'] as $endpoint) {
        $this->postJson('/install/api/'.$endpoint, [
            'admin'                => $this->adminCredentials,
            'enable_elasticsearch' => true,
        ])->assertUnprocessable()
            ->assertJsonPath('step', 'envConfiguration')
            ->assertJsonPath('error', trans('installer::app.installer.index.environment-configuration.search-failed'));
    }
})->with([
    'missing API key'        => ['api', ['hosts' => ['http://localhost:9200'], 'key' => null]],
    'missing API host'       => ['api', ['hosts' => [null], 'key' => 'key']],
    'missing cloud ID'       => ['cloud', ['id' => null, 'api_key' => 'key']],
    'missing cloud user'     => ['cloud', ['id' => 'test:'.base64_encode('example.test$es$kb'), 'api_key' => null, 'user' => null, 'pass' => 'pass']],
    'missing cloud password' => ['cloud', ['id' => 'test:'.base64_encode('example.test$es$kb'), 'api_key' => null, 'user' => 'user', 'pass' => null]],
]);

it('rejects an unusable Elasticsearch connection before starting installation', function (): void {
    config([
        'elasticsearch.enabled'    => false,
        'elasticsearch.connection' => 'missing',
    ]);

    $this->postJson('/install/api/check-elasticsearch')
        ->assertUnprocessable()->assertJsonPath('step', 'envConfiguration');

    $this->postJson('/install/api/prepare', [
        'enable_elasticsearch' => true,
        'admin'                => $this->adminCredentials,
    ])->assertUnprocessable()->assertJsonPath('step', 'envConfiguration');

    expect(config('elasticsearch.enabled'))->toBeFalse();
});

describe('InstallerController::resolveComposerBinary', function () {
    it('probes the bundled bin/composer/composer.phar', function () {
        $controller = app(InstallerController::class);

        $method = new ReflectionMethod($controller, 'composerProbePaths');
        $paths = $method->invoke($controller);

        expect($paths)->toContain(base_path('bin/composer/composer.phar'))
            ->and($paths)->toContain(base_path('composer.phar'));
    });

    it('returns a php + phar argument prefix when only the bundled phar exists', function () {
        $controller = new class(app(ServerRequirements::class), app(EnvironmentManager::class), app(DatabaseManager::class)) extends InstallerController
        {
            protected function composerProbePaths(): array
            {
                return [base_path('bin/composer/composer.phar')];
            }

            public function exposedResolveComposerBinary(): array
            {
                return $this->resolveComposerBinary();
            }
        };

        expect($controller->exposedResolveComposerBinary())
            ->toBe([PHP_BINARY, base_path('bin/composer/composer.phar')]);
    });
});
