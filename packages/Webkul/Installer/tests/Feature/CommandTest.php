<?php

use Illuminate\Console\Attributes\Signature;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Webkul\Installer\Console\Commands\DefaultUser;
use Webkul\Installer\Console\Commands\Installer;
use Webkul\Installer\Http\Requests\AdminCredentialsRequest;
use Webkul\User\Models\Admin;

uses(DatabaseTransactions::class);

it('should ask for email if email option is not provided in the command', function () {
    $this->artisan('unopim:user:create', [
        '--name'      => 'New User',
        '--password'  => 'securepassword',
        '--ui_locale' => 'en_US',
        '--timezone'  => 'UTC',
        '--admin'     => false,
    ])
        ->expectsQuestion('Provide Email of User', 'new.user@example.com')
        ->assertExitCode(0);
});

it('should ask for ui_locale if ui_locale option is not provided in the command', function () {
    $this->artisan('unopim:user:create', [
        '--name'      => 'New User',
        '--email'     => 'new.user@example.com',
        '--password'  => 'securepassword',
        '--timezone'  => 'UTC',
        '--admin'     => false,
    ])
        ->expectsQuestion('Please select the default application locale', 'en_US')
        ->assertExitCode(0);
});

it('should ask for timezone if timezone option is not provided in the command', function () {
    $this->artisan('unopim:user:create', [
        '--name'      => 'New User',
        '--email'     => 'new.user@example.com',
        '--password'  => 'securepassword',
        '--ui_locale' => 'en_US',
        '--admin'     => false,
    ])
        ->expectsQuestion('Please select the default timezone', 'UTC')
        ->assertExitCode(0);
});

it('should ask for ui_locale for invalid ui_locale in the command', function () {
    $this->artisan('unopim:user:create', [
        '--name'      => 'New User',
        '--email'     => 'new.user@example.com',
        '--password'  => 'securepassword',
        '--ui_locale' => 58,
        '--timezone'  => 'UTC',
        '--admin'     => false,
    ])
        ->expectsQuestion('Please select the default application locale', 'en_US')
        ->assertExitCode(0);
});

it('should ask for timezone for invalid timezone in the command', function () {
    $this->artisan('unopim:user:create', [
        '--name'      => 'New User',
        '--email'     => 'new.user@example.com',
        '--password'  => 'securepassword',
        '--ui_locale' => 'en_US',
        '--timezone'  => 'invalid/timezone',
        '--admin'     => false,
    ])
        ->expectsQuestion('Please select the default timezone', 'UTC')
        ->assertExitCode(0);
});

it('should ask for name if name option is not provided in the command', function () {
    $this->artisan('unopim:user:create', [
        '--email'      => 'new.user@example.com',
        '--password'   => 'securepassword',
        '--ui_locale'  => 'en_US',
        '--timezone'   => 'UTC',
        '--admin'      => false,
    ])
        ->expectsQuestion('Set the Name for User', 'New User')
        ->assertExitCode(0);
});

it('should warn and ask for the name again when the name option is invalid', function (string $name): void {
    $this->artisan('unopim:user:create', [
        '--name'      => $name,
        '--email'     => 'name.limit.'.uniqid().'@example.com',
        '--password'  => 'securepassword',
        '--ui_locale' => 'en_US',
        '--timezone'  => 'UTC',
    ])
        ->expectsOutputToContain(DefaultUser::nameError($name))
        ->expectsQuestion('Set the Name for User', 'Valid Name')
        ->assertExitCode(0);
})->with([
    'one character'         => 'A',
    'only spaces'           => '    ',
    'one char among spaces' => '  A  ',
    'one over the maximum'  => fn (): string => str_repeat('a', AdminCredentialsRequest::NAME_MAX_LENGTH + 1),
]);

it('should fail without creating a user when the name option is invalid in non-interactive mode', function (): void {
    $email = 'name.silent.'.uniqid().'@example.com';

    $this->artisan('unopim:user:create', [
        '--name'           => 'A',
        '--email'          => $email,
        '--password'       => 'securepassword',
        '--ui_locale'      => 'en_US',
        '--timezone'       => 'UTC',
        '--no-interaction' => true,
    ])->assertFailed();

    expect(Admin::where('email', $email)->exists())->toBeFalse();
});

it('validates a user name for both command prompts', function (string $name, bool $valid): void {
    expect(DefaultUser::nameError($name) === null)->toBe($valid);
})->with([
    'too short'    => ['A', false],
    'too long'     => [fn (): string => str_repeat('a', 61), false],
    'markup'       => ['<b>Jane</b>', false],
    'at the limit' => [fn (): string => str_repeat('a', 60), true],
    'apostrophe'   => ["O'Brien", true],
    'normal'       => ['Jane Doe', true],
]);

it('should accept names exactly at the minimum and maximum length', function (string $name): void {
    $email = 'name.edge.'.uniqid().'@example.com';

    $this->artisan('unopim:user:create', [
        '--name'      => $name,
        '--email'     => $email,
        '--password'  => 'securepassword',
        '--ui_locale' => 'en_US',
        '--timezone'  => 'UTC',
    ])->assertExitCode(0);

    expect(Admin::where('email', $email)->value('name'))->toBe($name);
})->with([
    'minimum' => fn (): string => str_repeat('a', AdminCredentialsRequest::NAME_MIN_LENGTH),
    'maximum' => fn (): string => str_repeat('a', AdminCredentialsRequest::NAME_MAX_LENGTH),
]);

it('should ask for password if password option is not provided in the command', function () {
    $this->artisan('unopim:user:create', [
        '--name'      => 'New User',
        '--email'     => 'new.user@example.com',
        '--ui_locale' => 'en_US',
        '--timezone'  => 'UTC',
        '--admin'     => false,
    ])
        ->expectsQuestion('Input a Secure Password for User', 'password')
        ->assertExitCode(0);
});

it('should ask for password if password length is less than the configured minimum', function () {
    $this->artisan('unopim:user:create', [
        '--name'      => 'New User',
        '--password'  => str_repeat('a', config('admin.auth.password_min') - 1),
        '--email'     => 'new.user@example.com',
        '--ui_locale' => 'en_US',
        '--timezone'  => 'UTC',
        '--admin'     => false,
    ])
        ->expectsQuestion('Input a Secure Password for User', 'password')
        ->assertExitCode(0);
});

it('should create an admin user with command', function () {
    $this->artisan('unopim:user:create', [
        '--name'      => 'John Cena',
        '--email'     => 'john.cena@example.com',
        '--password'  => 'securepassword',
        '--ui_locale' => 'en_US',
        '--timezone'  => 'UTC',
        '--admin'     => true,
    ])
        ->assertExitCode(0);

    $this->assertDatabaseHas('admins', [
        'name'  => 'John Cena',
        'email' => 'john.cena@example.com',
    ]);
});

it('should not expose the password after creating a user', function () {
    $password = 'Adm#13$X';

    $this->artisan('unopim:user:create', [
        '--name'      => 'Secure User',
        '--email'     => 'secure.user@example.com',
        '--password'  => $password,
        '--ui_locale' => 'en_US',
        '--timezone'  => 'UTC',
        '--admin'     => true,
    ])
        ->expectsOutput(trans('admin::app.settings.users.create-success'))
        ->doesntExpectOutputToContain('use the following credentials')
        ->doesntExpectOutputToContain('Email:')
        ->doesntExpectOutputToContain('Password:')
        ->doesntExpectOutputToContain($password)
        ->assertSuccessful();

    $user = Admin::query()
        ->where('email', 'secure.user@example.com')
        ->firstOrFail();

    expect(Hash::check($password, $user->password))->toBeTrue();
});

it('should create a user with command', function () {
    $this->artisan('unopim:user:create', [
        '--name'      => 'New User',
        '--email'     => 'new.user@example.com',
        '--password'  => 'securepassword',
        '--ui_locale' => 'en_US',
        '--timezone'  => 'UTC',
        '--admin'     => false,
    ])
        ->assertExitCode(0);

    $this->assertDatabaseHas('admins', [
        'name'  => 'New User',
        'email' => 'new.user@example.com',
    ]);
});

it('should not create a user if one with same already exists for same email with command', function () {
    Admin::factory()->create([
        'email' => 'new.user@example.com',
        'name'  => 'New User',
    ]);

    if (! Admin::where('email', 'admin@example.com')->exists()) {
        Admin::factory()->create(['email' => 'admin@example.com']);
    }

    $this->artisan('unopim:user:create', [
        '--name'      => 'New User',
        '--email'     => 'new.user@example.com',
        '--password'  => 'securepassword',
        '--ui_locale' => 'en_US',
        '--timezone'  => 'UTC',
        '--admin'     => false,
    ])
        ->expectsQuestion('Provide Email of User', 'admin@example.com')
        ->assertExitCode(1);
});

it('should ask for name if invalid user name given in the command', function () {
    $this->artisan('unopim:user:create', [
        '--name'      => 'New --User',
        '--email'     => 'new.user@example.com',
        '--password'  => 'securepassword',
        '--ui_locale' => 'en_US',
        '--timezone'  => 'UTC',
        '--admin'     => false,
    ])
        ->expectsQuestion('Set the Name for User', 'Admin')
        ->assertExitCode(0);
});

it('should validate database prefix in unopim:install command', function () {
    $this->app->extend(Installer::class, function ($service) {
        // An anonymous subclass doesn't inherit the parent's #[Signature], so restate it to register a name.
        return new #[Signature('unopim:install
            { --skip-env-check : Skip env check. }
            { --skip-admin-creation : Skip admin creation. }
            { --with-demo-data : Seed sample products and demo data. }
            { --with-packages= : Comma-separated optional packages to install (dam). }')] class extends Installer
        {
            public function call($command, array $arguments = [], $output = null)
            {
                return 0;
            }

            protected function databaseConnectionSuccessful(array $config): bool
            {
                return true;
            }

            protected function envUpdate(string $key, string $value): void
            { /* Mute */
            }

            public function handle(): void
            {
                // Ensure prompts occur even if .env exists
                $this->askForDatabaseDetails();
            }
        };
    });

    $this->artisan('unopim:install', ['--skip-admin-creation' => true])
        ->expectsQuestion('Please select the database connection', 'mysql')
        ->expectsQuestion('Please enter the database host', '127.0.0.1')
        ->expectsQuestion('Please enter the database port', '3306')
        ->expectsQuestion('Please enter the database name', 'unopim')
        ->expectsQuestion('Please enter the database prefix', 'too_long_prefix_')
        ->assertExitCode(1);

    $this->artisan('unopim:install', ['--skip-admin-creation' => true])
        ->expectsQuestion('Please select the database connection', 'mysql')
        ->expectsQuestion('Please enter the database host', '127.0.0.1')
        ->expectsQuestion('Please enter the database port', '3306')
        ->expectsQuestion('Please enter the database name', 'unopim')
        ->expectsQuestion('Please enter the database prefix', 'invalid-char!')
        ->assertExitCode(1);

    $this->artisan('unopim:install', ['--skip-admin-creation' => true])
        ->expectsQuestion('Please select the database connection', 'mysql')
        ->expectsQuestion('Please enter the database host', '127.0.0.1')
        ->expectsQuestion('Please enter the database port', '3306')
        ->expectsQuestion('Please enter the database name', 'unopim')
        ->expectsQuestion('Please enter the database prefix', 'uno_')
        ->expectsQuestion('Please enter your database username', 'root')
        ->expectsQuestion('Please enter your database password', 'root')
        ->assertExitCode(0);
});

it('should reject an invalid admin name, email and password in unopim:install command', function (): void {
    $command = new class extends Installer
    {
        public function credentialError(string $field, string $value, array $rules): ?string
        {
            return $this->firstCredentialError($field, $value, $rules);
        }
    };

    expect($command->credentialError('admin', 'Bad<Name>', AdminCredentialsRequest::nameRules()))->not->toBeNull()
        ->and($command->credentialError('admin', 'Admin User', AdminCredentialsRequest::nameRules()))->toBeNull()
        ->and($command->credentialError('email', 'not-an-email', AdminCredentialsRequest::emailRules()))->not->toBeNull()
        ->and($command->credentialError('email', 'admin@example.com', AdminCredentialsRequest::emailRules()))->toBeNull()
        ->and($command->credentialError('password', 'short', AdminCredentialsRequest::passwordRules()))->not->toBeNull()
        ->and($command->credentialError('password', '1234567', AdminCredentialsRequest::passwordRules()))->not->toBeNull()
        ->and($command->credentialError('password', '12345678', AdminCredentialsRequest::passwordRules()))->toBeNull()
        ->and($command->credentialError('password', str_repeat('é', 40), AdminCredentialsRequest::passwordRules()))->not->toBeNull()
        ->and($command->credentialError('password', 'securepassword', AdminCredentialsRequest::passwordRules()))->toBeNull();
});
