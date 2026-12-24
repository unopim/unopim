<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Mockery\MockInterface;
use Webkul\Installer\Helpers\DatabaseManager;
use Webkul\Installer\Helpers\DemoDataInstaller;
use Webkul\Installer\Helpers\EnvironmentManager;
use Webkul\Installer\Helpers\ServerRequirements;
use Webkul\Installer\Http\Controllers\InstallerController;

/**
 * installer-state.json holds the admin password in plaintext, so it must be
 * removed as soon as the admin exists, and a delete that fails must be
 * reported rather than silently leave the password on disk.
 */
function deleteInstallerState(string $path): bool
{
    $controller = app(InstallerController::class);

    return (new ReflectionMethod($controller, 'deleteInstallerState'))->invoke($controller, $path);
}

beforeEach(function (): void {
    $this->statePath = storage_path('app/installer-state-test-'.uniqid().'.json');
});

afterEach(function (): void {
    if (is_dir($this->statePath)) {
        File::deleteDirectory($this->statePath);
    }

    File::delete($this->statePath);
});

it('removes the state file holding the admin password', function (): void {
    Exceptions::fake();

    file_put_contents($this->statePath, json_encode(['admin' => ['password' => 'secret-pass-123']]));

    expect(deleteInstallerState($this->statePath))->toBeTrue();

    expect(file_exists($this->statePath))->toBeFalse();

    Exceptions::assertNothingReported();
});

it('is idempotent when the state file is already gone', function (): void {
    Exceptions::fake();

    expect(deleteInstallerState($this->statePath))->toBeTrue();
    expect(deleteInstallerState($this->statePath))->toBeTrue();

    expect(file_exists($this->statePath))->toBeFalse();

    Exceptions::assertNothingReported();
});

it('reports a state file that cannot be deleted instead of failing silently', function (): void {
    Exceptions::fake();

    mkdir($this->statePath);

    expect(deleteInstallerState($this->statePath))->toBeFalse();

    expect(file_exists($this->statePath))->toBeTrue();

    Exceptions::assertReported(fn (RuntimeException $e): bool => str_contains($e->getMessage(), 'Could not delete installer state file')
        && str_contains($e->getMessage(), $this->statePath));
});

it('deletes the state file right after the admin is created, before sample data runs', function (): void {
    config(['elasticsearch.enabled' => false]);

    $statePath = storage_path('app/installer-state.json');
    $marker = storage_path('installed');
    $markerContents = file_exists($marker) ? file_get_contents($marker) : null;

    if ($markerContents !== null) {
        unlink($marker);
    }

    $observed = [];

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

        public function canStartMigration(): bool
        {
            return true;
        }

        public function createDatabaseIfNotExists(): void {}

        public function dropCurrentPrefixTables(): void {}

        public function seeder(array $data): ?string
        {
            return null;
        }
    });

    app()->bind(InstallerController::class, fn (): InstallerController => new class(app(ServerRequirements::class), app(EnvironmentManager::class), app(DatabaseManager::class)) extends InstallerController
    {
        public array $observed = [];

        protected function createAdminFromSession(array $admin): void
        {
            $this->observed['present_during_admin_creation'] = file_exists($this->installerStatePath());
        }

        protected function markInstalled(): void {}

        protected function prepareStreamOutput(): void {}
    });

    Artisan::shouldReceive('call')->once()->andReturn(0);
    Artisan::shouldReceive('output')->andReturn('');

    $this->mock(DemoDataInstaller::class, function (MockInterface $mock) use (&$observed, $statePath): void {
        $mock->shouldReceive('seedCatalog')->once()->andReturnUsing(function () use (&$observed, $statePath): array {
            $observed['present_when_sample_data_runs'] = file_exists($statePath);

            return ['success' => true];
        });
    });

    file_put_contents($statePath, json_encode([
        'admin'                => ['admin' => 'Admin', 'email' => 'admin@example.test', 'password' => 'secret-pass-123'],
        'sample'               => true,
        'enable_elasticsearch' => false,
    ]));

    try {
        $controller = app(InstallerController::class);

        $level = ob_get_level();

        ob_start(fn (): string => '');

        $controller->processInstall()->sendContent();

        while (ob_get_level() > $level) {
            ob_end_clean();
        }

        expect($observed)->toBe(['present_when_sample_data_runs' => false])
            ->and($controller->observed['present_during_admin_creation'])->toBeTrue()
            ->and(file_exists($statePath))->toBeFalse();
    } finally {
        File::delete($statePath);

        if ($markerContents !== null) {
            file_put_contents($marker, $markerContents);
        }
    }
});
