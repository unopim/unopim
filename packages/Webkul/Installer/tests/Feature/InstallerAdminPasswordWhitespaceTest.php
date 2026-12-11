<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Webkul\Installer\Helpers\DatabaseManager;
use Webkul\Installer\Helpers\EnvironmentManager;

/**
 * The installer's Create Administrator step must validate the name, email and
 * password on the server, on both entry points (`prepare` and
 * `admin-config-setup`), before any install state is written.
 *
 * Admin forms, account settings, and password reset all reject a password
 * with surrounding whitespace; the installer must too, or it mints the one
 * admin account whose password the login page's leading-space guard can
 * never reproduce. Passwords are also capped at 72 bytes, where bcrypt
 * silently truncates. admin-config-setup only promotes the seeder's freshly
 * created admin, so beforeEach refreshes that admin's creation time.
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

    DB::table('admins')->where('id', 1)->update(['created_at' => now()]);
});

afterEach(function (): void {
    File::delete(storage_path('app/installer-state.json'));

    if ($this->markerExisted && ! file_exists($this->marker)) {
        file_put_contents($this->marker, (string) $this->markerContents);
    }
});

/**
 * Post the admin credentials to one of the two entry points and return the response with its error key prefix.
 *
 * @return array{0: TestResponse, 1: string}
 */
function postAdminCredentials(string $endpoint, array $admin): array
{
    $admin += [
        'admin'    => 'Admin',
        'email'    => 'admin@example.test',
        'password' => 'secret-pass-123',
    ];

    if ($endpoint === 'prepare') {
        return [test()->postJson('/install/api/prepare', ['admin' => $admin]), 'admin.'];
    }

    return [test()->postJson('/install/api/admin-config-setup', $admin + ['timezone' => 'UTC', 'locale' => 'en_US']), ''];
}

dataset('admin entry points', ['prepare', 'admin-config-setup']);

dataset('invalid admin credentials', [
    'name with html tag'                  => [['admin' => '<script>alert(1)</script>'], 'admin'],
    'name with ampersand'                 => [['admin' => 'Tom & Jerry'], 'admin'],
    'name with double quote'              => [['admin' => 'The "Admin"'], 'admin'],
    'empty name'                          => [['admin' => ''], 'admin'],
    'name over 60 characters'             => [['admin' => str_repeat('a', 61)], 'admin'],
    'malformed email'                     => [['email' => 'not-an-email'], 'email'],
    'email without dotted tld'            => [['email' => 'admin@localhost'], 'email'],
    'empty email'                         => [['email' => ''], 'email'],
    'email over 191 chars'                => [['email' => 'admin@'.str_repeat('a', 60).'.'.str_repeat('b', 60).'.'.str_repeat('c', 60).'.test'], 'email'],
    'password below minimum'              => [['password' => 'short'], 'password'],
    'password over 72 bytes'              => [['password' => str_repeat('a', 73)], 'password'],
    'multibyte password over 72 bytes'    => [['password' => str_repeat('é', 37)], 'password'],
    'password leading space'              => [['password' => ' secret-pass-123'], 'password'],
    'password trailing space'             => [['password' => 'secret-pass-123 '], 'password'],
    'password of only spaces'             => [['password' => '        '], 'password'],
]);

it('rejects invalid admin credentials on both entry points', function (string $endpoint, array $admin, string $field): void {
    [$response, $prefix] = postAdminCredentials($endpoint, $admin);

    $response->assertUnprocessable()->assertJsonValidationErrors([$prefix.$field]);

    expect(file_exists(storage_path('app/installer-state.json')))->toBeFalse();
})->with('admin entry points')->with('invalid admin credentials');

it('does not touch the seeded admin when admin-config-setup input is invalid', function (): void {
    $before = DB::table('admins')->where('id', 1)->first();

    [$response] = postAdminCredentials('admin-config-setup', ['email' => 'not-an-email']);

    $response->assertUnprocessable();

    $after = DB::table('admins')->where('id', 1)->first();

    expect($after->email)->toBe($before->email)
        ->and($after->password)->toBe($before->password);
});

it('accepts boundary admin credentials on prepare', function (array $admin): void {
    [$response] = postAdminCredentials('prepare', $admin);

    $response->assertOk();

    expect(file_exists(storage_path('app/installer-state.json')))->toBeTrue();
})->with([
    'name with apostrophe and spaces'      => [['admin' => "O'Brien Admin 2"]],
    'name at 60 characters'                => [['admin' => str_repeat('a', 60)]],
    'password at 72 bytes'                 => [['password' => str_repeat('a', 72)]],
    'multibyte password at 72 bytes'       => [['password' => str_repeat('é', 36)]],
    'password with interior spaces'        => [['password' => 'pass phrase 123']],
    'subdomain email'                      => [['email' => 'admin@mail.example.co.uk']],
]);

it('hands the client-side password messages to the wizard in the current locale', function (): void {
    app()->setLocale('fr_FR');

    $html = $this->get('/install')->assertOk()->getContent();

    preg_match('/window\.installerValidationMessages = (.+);/', $html, $matches);

    $replace = ['attribute' => '{field}', 'max' => '{0}'];

    expect($matches)->toHaveKey(1)
        ->and(json_decode($matches[1], true))->toBe([
            'no_surrounding_space' => trans('core::validation.password-surrounding-whitespace', $replace),
            'max_bytes'            => trans('installer::app.installer.index.create-administrator.password-max-bytes', $replace),
        ]);
});

it('does not trim surrounding spaces off the nested password before validating it', function (string $password): void {
    $this->withMiddleware();

    [$response] = postAdminCredentials('prepare', ['password' => $password]);

    $response->assertUnprocessable()->assertJsonValidationErrors(['admin.password']);

    expect(file_exists(storage_path('app/installer-state.json')))->toBeFalse();
})->with([
    'leading space'  => [' secret-pass-123'],
    'trailing space' => ['secret-pass-123 '],
]);
