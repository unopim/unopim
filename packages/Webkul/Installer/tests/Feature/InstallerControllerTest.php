<?php

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Webkul\Installer\Helpers\DatabaseManager;
use Webkul\Installer\Helpers\EnvironmentManager;
use Webkul\Installer\Helpers\ServerRequirements;
use Webkul\Installer\Http\Controllers\InstallerController;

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
    $throttle = array_search(ThrottleRequests::class.':'.$limiter, $middleware, true);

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
