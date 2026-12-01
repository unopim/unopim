<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Webkul\Installer\Helpers\DatabaseManager;
use Webkul\Installer\Helpers\EnvironmentManager;

/**
 * Admin forms, account settings, and password reset all reject a password
 * with surrounding whitespace; the installer must too, or it mints the one
 * admin account whose password the login page's leading-space guard can
 * never reproduce.
 */
beforeEach(function (): void {
    $this->withoutMiddleware();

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

        public function canConfirmNotInstalled(): bool
        {
            return true;
        }
    });

    app()->instance(EnvironmentManager::class, new class(app(DatabaseManager::class)) extends EnvironmentManager
    {
        public function setEnvConfiguration(array $request): bool
        {
            return true;
        }
    });

    $this->marker = storage_path('installed');
    $this->markerExisted = file_exists($this->marker);
    $this->markerContents = $this->markerExisted ? file_get_contents($this->marker) : null;

    if ($this->markerExisted) {
        unlink($this->marker);
    }
});

afterEach(function (): void {
    File::delete(storage_path('app/installer-state.json'));

    if ($this->markerExisted && ! file_exists($this->marker)) {
        file_put_contents($this->marker, (string) $this->markerContents);
    }
});

it('rejects an admin password that begins or ends with whitespace', function (string $password): void {
    $this->postJson('/install/api/prepare', [
        'admin' => [
            'admin'    => 'Admin',
            'email'    => 'admin@example.test',
            'password' => $password,
        ],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['admin.password']);

    expect(file_exists(storage_path('app/installer-state.json')))->toBeFalse();
})->with([
    'leading space'  => [' secret123'],
    'trailing space' => ['secret123 '],
    'spaces only'    => ['        '],
]);

it('accepts an admin password with only interior spaces', function (): void {
    $this->postJson('/install/api/prepare', [
        'admin' => [
            'admin'    => 'Admin',
            'email'    => 'admin@example.test',
            'password' => 'pass phrase 123',
        ],
    ])->assertOk();

    expect(file_exists(storage_path('app/installer-state.json')))->toBeTrue();
});

dataset('installer admin endpoints', [
    'admin-config-setup' => ['/install/api/admin-config-setup', ''],
    'prepare'            => ['/install/api/prepare', 'admin.'],
]);

function installerAdminPayload(string $prefix, array $overrides = []): array
{
    $fields = array_merge([
        'admin'    => 'Admin',
        'email'    => 'admin@example.test',
        'password' => 'secret1234',
    ], $overrides);

    if ($prefix === '') {
        return $fields + ['locale' => 'en_US'];
    }

    return ['admin' => $fields];
}

function freshenSeededAdmin(): void
{
    DB::table('admins')->where('id', 1)->update(['created_at' => now()]);
}

it('rejects an invalid admin name, email or password on both endpoints', function (string $url, string $prefix, array $overrides, string $field): void {
    freshenSeededAdmin();

    $this->postJson($url, installerAdminPayload($prefix, $overrides))
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$prefix.$field]);

    expect(file_exists(storage_path('app/installer-state.json')))->toBeFalse();
})->with('installer admin endpoints')->with([
    'name with angle bracket'  => [['admin' => 'Bob <script>'], 'admin'],
    'missing name'             => [['admin' => ''], 'admin'],
    'name over 60 characters'  => [['admin' => str_repeat('a', 61)], 'admin'],
    'email without domain dot' => [['email' => 'admin@localhost'], 'email'],
    'password too short'       => [['password' => 'short'], 'password'],
]);

it('does not cap the admin password length', function (): void {
    $this->postJson('/install/api/prepare', installerAdminPayload('admin.', ['password' => str_repeat('a', 73)]))
        ->assertOk();
});
