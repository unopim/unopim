<?php

use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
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

    expect(deleteInstallerState($this->statePath))->toBeTrue();

    expect(file_exists($this->statePath))->toBeFalse();

    Exceptions::assertNothingReported();
});

it('is idempotent when the state file is already gone', function () {
    Exceptions::fake();

    expect(deleteInstallerState($this->statePath))->toBeTrue();
    expect(deleteInstallerState($this->statePath))->toBeTrue();

    expect(file_exists($this->statePath))->toBeFalse();

    Exceptions::assertNothingReported();
});

it('reports a state file that cannot be deleted instead of failing silently', function () {
    Exceptions::fake();

    mkdir($this->statePath);

    expect(deleteInstallerState($this->statePath))->toBeFalse();

    expect(file_exists($this->statePath))->toBeTrue();

    Exceptions::assertReported(fn (RuntimeException $e): bool => str_contains($e->getMessage(), 'Could not delete installer state file')
        && str_contains($e->getMessage(), $this->statePath));
});
