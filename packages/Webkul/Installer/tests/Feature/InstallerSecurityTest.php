<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Webkul\Installer\Helpers\DatabaseManager;
use Webkul\Installer\Helpers\DemoDataInstaller;
use Webkul\Installer\Helpers\EnvironmentManager;
use Webkul\Installer\Helpers\ServerRequirements;
use Webkul\Installer\Http\Controllers\InstallerController;

beforeEach(function () {

    config(['app.url' => 'http://localhost']);
    URL::forceRootUrl('http://localhost');

    $this->marker = storage_path('installed');
    $this->markerExisted = file_exists($this->marker);
    $this->markerContents = $this->markerExisted ? file_get_contents($this->marker) : null;

    DB::table('core_config')->where('code', 'installer.installed')->delete();
});

afterEach(function () {
    if ($this->markerExisted) {
        file_put_contents($this->marker, $this->markerContents);
    } elseif (file_exists($this->marker)) {
        unlink($this->marker);
    }

    DB::table('core_config')->where('code', 'installer.installed')->delete();
});

it('denies the installer landing page when completion markers are missing but admins exist', function (): void {
    if (file_exists($this->marker)) {
        unlink($this->marker);
    }

    expect(DB::table('admins')->exists())->toBeTrue();

    $this->get('/install')->assertForbidden();
});

/**
 * Pre-authentication administrative takeover via the installer.
 *
 * An unauthenticated attacker used to overwrite admin id 1 by POSTing to
 * `install/api/admin-config-setup` with an `X-Requested-With: XMLHttpRequest`
 * header (bypassing the CanInstall redirect). These tests lock both layers:
 * the CanInstall middleware seal and the controller defence-in-depth guard.
 */
describe('Installer pre-auth admin takeover', function () {
    it('seals the installer routes against the AJAX-header bypass once installed', function () {
        file_put_contents($this->marker, 'installed');

        $this->postJson('/install/api/admin-config-setup', [
            'admin'    => 'Unauthorized Setup',
            'email'    => 'unauthorized@example.test',
            'password' => 'unauthorized-pass',
            'timezone' => 'UTC',
            'locale'   => 'en_US',
        ])->assertRedirect();

        $this->assertDatabaseMissing('admins', ['email' => 'unauthorized@example.test']);
    });

    it('seals an encoded install URL once installed', function () {
        file_put_contents($this->marker, 'installed');

        $this->get('/%69nstall')->assertRedirect();
    });

    it('denies the installer index page at the controller even if middleware is bypassed', function () {
        file_put_contents($this->marker, 'installed');

        $this->withoutMiddleware()
            ->get('/install')
            ->assertForbidden();
    });

    it('denies admin-config-setup at the controller even if middleware is bypassed', function () {
        file_put_contents($this->marker, 'installed');

        $original = DB::table('admins')->where('id', 1)->first();

        $this->withoutMiddleware()
            ->postJson('/install/api/admin-config-setup', [
                'admin'    => 'Unauthorized Setup',
                'email'    => 'unauthorized@example.test',
                'password' => 'unauthorized-pass',
                'timezone' => 'UTC',
                'locale'   => 'en_US',
            ])
            ->assertForbidden();

        $after = DB::table('admins')->where('id', 1)->first();

        expect($after->email)->toBe($original->email);
        expect($after->password)->toBe($original->password);
    });

    it('denies overwrite of an established admin when both install seals are absent', function () {
        // Residual (b): a DB restored after the backfill migration was already
        // recorded (so `php artisan migrate` is a no-op and never re-sets the
        // flag) but before the install flag row was written, then redeployed
        // onto fresh storage. Both seals are absent, yet admin id 1 is an
        // ESTABLISHED account created at the original install. CanInstall does
        // not seal in this state, so a real unauthenticated request reaches the
        // controller — which must refuse to overwrite the established admin.
        if (file_exists($this->marker)) {
            unlink($this->marker);
        }

        DB::table('admins')->where('id', 1)->update(['created_at' => now()->subDays(30)]);

        $original = DB::table('admins')->where('id', 1)->first();

        $this->postJson('/install/api/admin-config-setup', [
            'admin'    => 'Attacker',
            'email'    => 'attacker@evil.test',
            'password' => 'pwned-pass',
            'timezone' => 'UTC',
            'locale'   => 'en_US',
        ])->assertForbidden();

        $after = DB::table('admins')->where('id', 1)->first();

        expect($after->email)->toBe($original->email);
        expect($after->password)->toBe($original->password);
    });

    it('denies admin-config-setup when sealed by the DB flag alone with the storage marker absent', function () {
        // Upgraded/restored instance: the ephemeral storage marker is gone but
        // the persistent installer.installed flag is present (set by the
        // backfill migration or a prior completed install). The flag alone must
        // seal the admin-overwrite endpoint even though the file marker is lost.
        if (file_exists($this->marker)) {
            unlink($this->marker);
        }

        DB::table('core_config')->updateOrInsert(
            ['code' => 'installer.installed'],
            ['value' => '1']
        );

        $original = DB::table('admins')->where('id', 1)->first();

        $this->withoutMiddleware()
            ->postJson('/install/api/admin-config-setup', [
                'admin'    => 'Unauthorized Setup',
                'email'    => 'unauthorized@example.test',
                'password' => 'unauthorized-pass',
                'timezone' => 'UTC',
                'locale'   => 'en_US',
            ])
            ->assertForbidden();

        $after = DB::table('admins')->where('id', 1)->first();

        expect($after->email)->toBe($original->email);
        expect($after->password)->toBe($original->password);
    });

    it('still allows admin-config-setup while the install is in progress', function () {

        if (file_exists($this->marker)) {
            unlink($this->marker);
        }

        // Model a genuine in-progress install: the base seeder created the
        // default admin id 1 moments before the admin step runs.
        DB::table('admins')->where('id', 1)->update(['created_at' => now()]);

        $this->withoutMiddleware()
            ->postJson('/install/api/admin-config-setup', [
                'admin'    => 'Real Admin',
                'email'    => 'realadmin@example.com',
                'password' => 'secret123',
                'timezone' => 'UTC',
                'locale'   => 'en_US',
            ])
            ->assertSuccessful();

        $this->assertDatabaseHas('admins', [
            'id'    => 1,
            'email' => 'realadmin@example.com',
        ]);
    });
});

/**
 * Every state-changing installer endpoint must refuse to run on a live
 * instance, so re-installation / re-seeding cannot be triggered after setup.
 */
describe('Installer endpoints sealed once installed', function () {
    beforeEach(function () {
        file_put_contents($this->marker, 'installed');
    });

    it('forbids the environment summary even without installer middleware', function (): void {
        $this->withoutMiddleware()->get('/install')->assertForbidden();
    });

    it('forbids env-file-setup once installed', function () {
        $this->withoutMiddleware()
            ->postJson('/install/api/env-file-setup', ['db_prefix' => 'ab'])
            ->assertForbidden();
    });

    it('forbids run-migration once installed', function () {
        $this->withoutMiddleware()
            ->postJson('/install/api/run-migration')
            ->assertForbidden();
    });

    it('forbids run-seeder once installed', function () {
        $this->withoutMiddleware()
            ->postJson('/install/api/run-seeder')
            ->assertForbidden();
    });

    it('does not register a standalone sample-data seeding route', function (): void {
        expect(app('router')->has('installer.seed_sample_data'))->toBeFalse();
        $this->withoutMiddleware()->postJson('/install/api/seed-sample-data')->assertNotFound();
    });

    it('returns 404 for sample seeding when install seals are lost and the admin is established', function (): void {
        unlink($this->marker);

        DB::table('admins')->where('id', 1)->update(['created_at' => now()->subDays(30)]);

        $installer = new class extends DemoDataInstaller
        {
            public bool $seeded = false;

            public function seed(?Closure $reporter = null, bool $force = false, bool $large = false): array
            {
                $this->seeded = true;

                return ['success' => true];
            }
        };

        app()->instance(DemoDataInstaller::class, $installer);

        $this->withoutMiddleware()
            ->postJson('/install/api/seed-sample-data')
            ->assertNotFound();

        expect($installer->seeded)->toBeFalse()
            ->and(file_exists($this->marker))->toBeFalse();
    });

    it('forbids admin-config-setup when the install seals were lost and the default admin is gone', function () {
        unlink($this->marker);

        DB::table('admins')->where('id', 1)->delete();

        $this->withoutMiddleware()
            ->postJson('/install/api/admin-config-setup', [
                'admin'    => 'Attacker',
                'email'    => 'missing-admin@example.test',
                'password' => 'Attacker@12345',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('admins', ['email' => 'missing-admin@example.test']);
    });

    it('returns 404 for sample seeding when install seals and the default admin are missing', function (): void {
        unlink($this->marker);

        DB::table('admins')->where('id', 1)->delete();

        $installer = new class extends DemoDataInstaller
        {
            public bool $seeded = false;

            public function seed(?Closure $reporter = null, bool $force = false, bool $large = false): array
            {
                $this->seeded = true;

                return ['success' => true];
            }
        };

        app()->instance(DemoDataInstaller::class, $installer);

        $this->withoutMiddleware()
            ->postJson('/install/api/seed-sample-data')
            ->assertNotFound();

        expect($installer->seeded)->toBeFalse();
    });
});

/**
 * The completion marker must be written at the true end of the UI flow so the
 * installer seals itself, while still allowing the optional demo-data step
 * that legitimately runs after the admin is created.
 */
describe('Installer completion marker', function () {
    beforeEach(function () {
        if (file_exists($this->marker)) {
            unlink($this->marker);
        }
    });

    it('seals the installer after admin setup when no demo data is requested', function () {
        DB::table('admins')->where('id', 1)->update(['created_at' => now()]);

        $this->withoutMiddleware()
            ->postJson('/install/api/admin-config-setup', [
                'admin'    => 'Real Admin',
                'email'    => 'realadmin@example.com',
                'password' => 'secret123',
                'timezone' => 'UTC',
                'locale'   => 'en_US',
            ])
            ->assertSuccessful();

        expect(file_exists($this->marker))->toBeTrue();
    });

    it('seals legacy admin setup even when demo data is requested', function (): void {
        DB::table('admins')->where('id', 1)->update(['created_at' => now()]);

        $this->withoutMiddleware()
            ->postJson('/install/api/admin-config-setup', [
                'admin'            => 'Real Admin',
                'email'            => 'realadmin@example.com',
                'password'         => 'secret123',
                'timezone'         => 'UTC',
                'locale'           => 'en_US',
                'seed_sample_data' => true,
            ])
            ->assertSuccessful();

        expect(file_exists($this->marker))->toBeTrue();
    });
});

/**
 * DB::purge() inside the reload would discard the suite's transaction and
 * reconnect every later write to the workspace's real .env database, so under
 * the test runner the reload must leave the configured connection untouched.
 */
it('forbids run-seeder when the reloaded database cannot start a migration', function () {
    if (file_exists($this->marker)) {
        unlink($this->marker);
    }

    DB::table('core_config')->where('code', 'installer.installed')->delete();

    $manager = new class extends DatabaseManager
    {
        public function isWebInstallerClosed(): bool
        {
            return false;
        }

        public function isInstalled(): bool
        {
            return false;
        }

        public function canStartMigration(): bool
        {
            return false;
        }
    };

    app()->instance(DatabaseManager::class, $manager);

    app()->bind(InstallerController::class, fn (): InstallerController => new InstallerController(
        app(ServerRequirements::class),
        app(EnvironmentManager::class),
        $manager
    ));

    $this->withoutMiddleware()
        ->postJson('/install/api/run-seeder')
        ->assertForbidden();
});

it('never repoints the database connection at the physical .env under the test runner', function () {
    $connection = config('database.default');
    $sentinel = config("database.connections.{$connection}.database");

    $method = new ReflectionMethod(InstallerController::class, 'reloadDatabaseConfigFromEnv');
    $method->invoke(app(InstallerController::class));

    expect(config("database.connections.{$connection}.database"))->toBe($sentinel);
});
