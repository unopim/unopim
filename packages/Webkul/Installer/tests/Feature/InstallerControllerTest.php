<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Webkul\Installer\Helpers\DatabaseManager;
use Webkul\Installer\Helpers\DemoDataInstaller;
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

it('requires database settings before advancing or preparing the installation', function (string $missing) {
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

it('throttles all connection checks and preparation before probing the database', function () {
    $this->withMiddleware();
    config(['elasticsearch.connection' => 'missing']);

    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/install/api/check-elasticsearch')->assertUnprocessable();
    }

    $database = $this->mock(DatabaseManager::class);
    $database->shouldNotReceive('isMarkedInstalled', 'isInstalled');

    foreach (['check-database', 'check-elasticsearch', 'prepare'] as $endpoint) {
        $this->postJson('/install/api/'.$endpoint)
            ->assertTooManyRequests()
            ->assertHeader('Retry-After');
    }
});

it('rejects an unusable Elasticsearch connection before starting installation', function () {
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

describe('InstallerController::seedSampleData (issue #794)', function () {
    it('returns success: true when the demo data installer reports success', function () {
        app()->instance(DemoDataInstaller::class, new class extends DemoDataInstaller
        {
            public function seed(?Closure $reporter = null, bool $force = false, bool $large = false): array
            {
                return ['success' => true];
            }
        });

        $this->postJson('/install/api/seed-sample-data')
            ->assertOk()
            ->assertJson(['success' => true]);
    });

    it('returns 500 and forwards the seeder error message on failure', function () {
        app()->instance(DemoDataInstaller::class, new class extends DemoDataInstaller
        {
            public function seed(?Closure $reporter = null, bool $force = false, bool $large = false): array
            {
                return ['success' => false, 'error' => 'demo_extras.json missing'];
            }
        });

        $this->postJson('/install/api/seed-sample-data')
            ->assertStatus(500)
            ->assertJson([
                'success' => false,
                'error'   => 'demo_extras.json missing',
            ]);
    });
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
