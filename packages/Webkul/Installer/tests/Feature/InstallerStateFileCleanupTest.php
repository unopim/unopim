<?php

use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Webkul\Installer\Helpers\DatabaseManager;
use Webkul\Installer\Helpers\EnvironmentManager;
use Webkul\Installer\Helpers\ServerRequirements;
use Webkul\Installer\Http\Controllers\InstallerController;

/**
 * installer-state.json holds the admin password in plaintext, so it must be
 * removed as soon as the admin exists, and a delete that fails must be
 * reported rather than silently leave the password on disk.
 */
function deleteInstallerState(string $path): void
{
    $controller = new InstallerController(
        app(ServerRequirements::class),
        app(EnvironmentManager::class),
        app(DatabaseManager::class),
    );

    (new ReflectionMethod($controller, 'deleteInstallerState'))->invoke($controller, $path);
}

beforeEach(function () {
    $this->statePath = storage_path('app/installer-state-test-'.uniqid().'.json');
});

afterEach(function () {
    if (is_dir($this->statePath)) {
        File::deleteDirectory($this->statePath);
    }

    File::delete($this->statePath);
});

it('removes the state file holding the admin password', function () {
    Exceptions::fake();

    file_put_contents($this->statePath, json_encode(['admin' => ['password' => 'secret-pass-123']]));

    deleteInstallerState($this->statePath);

    expect(file_exists($this->statePath))->toBeFalse();

    Exceptions::assertNothingReported();
});

it('is idempotent when the state file is already gone', function () {
    Exceptions::fake();

    deleteInstallerState($this->statePath);
    deleteInstallerState($this->statePath);

    expect(file_exists($this->statePath))->toBeFalse();

    Exceptions::assertNothingReported();
});

it('reports a state file that cannot be deleted instead of failing silently', function () {
    Exceptions::fake();

    // unlink() cannot remove a non-empty directory, which forces the failure path.
    mkdir($this->statePath);
    file_put_contents($this->statePath.'/keep', 'x');

    deleteInstallerState($this->statePath);

    expect(file_exists($this->statePath))->toBeTrue();

    Exceptions::assertReported(fn (RuntimeException $e) => str_contains($e->getMessage(), 'Could not delete installer state file')
        && str_contains($e->getMessage(), $this->statePath));
});
