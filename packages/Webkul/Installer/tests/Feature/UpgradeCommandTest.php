<?php

use Illuminate\Console\Command;
use Illuminate\Console\OutputStyle;
use Illuminate\Contracts\Console\Kernel as KernelContract;
use Illuminate\Foundation\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Webkul\HistoryControl\Services\BaselineHistory;
use Webkul\Installer\Console\Commands\Upgrade;
use Webkul\Installer\Helpers\Upgrade\MigrationInspector;

/**
 * The command's contract: read-only until the operator confirms, and no
 * mutation at all once a preflight gate has failed.
 */
it('aborts before mutating anything when a preflight check fails', function () {
    config(['upgrade.required_extensions' => ['an_extension_that_does_not_exist']]);

    $this->artisan('unopim:upgrade')
        ->expectsOutputToContain(trans('installer::app.upgrade.phase.preflight'))
        ->assertFailed();

    expect(app()->isDownForMaintenance())->toBeFalse();
});

it('does not reach the migration phase during a dry run', function () {
    /**
     * Preflight reads live state, and a database that happens to carry a
     * running import would fail the run for reasons unrelated to what this
     * test asserts. Only the gates under test are left active.
     */
    config([
        'upgrade.active_job_states'       => [],
        'upgrade.source_version_sentinel' => app(MigrationInspector::class)->ran()[0],
    ]);

    $this->artisan('unopim:upgrade', ['--dry-run' => true])
        ->expectsOutputToContain(trans('installer::app.upgrade.dry-run-complete'))
        ->assertSuccessful();

    expect(app()->isDownForMaintenance())->toBeFalse();
});

it('registers the upgrade command', function () {
    expect(array_key_exists('unopim:upgrade', Artisan::all()))->toBeTrue();
});

/**
 * An upgrade command wired to the console application, writing to the returned buffer.
 *
 * @return array{0: Upgrade, 1: BufferedOutput}
 */
function upgradeCommand(): array
{
    $upgrade = app(Upgrade::class);

    $upgrade->setLaravel(app());

    /**
     * `runStep` delegates to Command::call, which resolves the child command
     * through the console application rather than the container. The kernel
     * must be the bound singleton that `Artisan::command()` registers on.
     */
    $upgrade->setApplication(
        Closure::bind(fn () => $this->getArtisan(), app(KernelContract::class), Kernel::class)()
    );

    $buffer = new BufferedOutput;

    foreach (['input' => new ArrayInput([]), 'output' => new OutputStyle(new ArrayInput([]), $buffer)] as $property => $value) {
        $reflected = new ReflectionProperty(Command::class, $property);
        $reflected->setValue($upgrade, $value);
    }

    return [$upgrade, $buffer];
}

/**
 * Artisan only propagates an exception for the errors that throw; a step that
 * merely returns a non-zero code would otherwise pass unnoticed and the site
 * would come back up on a half-migrated schema.
 */
function runUpgradeStep(string $command): void
{
    [$upgrade] = upgradeCommand();

    $step = new ReflectionMethod(Upgrade::class, 'runStep');

    $step->invoke($upgrade, $command, []);
}

it('fails closed when a migration step returns a non-zero exit code', function () {
    Artisan::command('upgrade-test:fails', fn () => 1);

    expect(fn () => runUpgradeStep('upgrade-test:fails'))
        ->toThrow(RuntimeException::class, trans('installer::app.upgrade.step-failed', [
            'command' => 'upgrade-test:fails',
            'code'    => 1,
        ]));
});

it('accepts a migration step that succeeds', function () {
    Artisan::command('upgrade-test:succeeds', fn () => 0);

    runUpgradeStep('upgrade-test:succeeds');

    expect(true)->toBeTrue();
});

it('records the baseline history after cutover and only warns when it fails', function () {
    app()->instance(BaselineHistory::class, new class extends BaselineHistory
    {
        public function recordMissing(?array $models = null, array $except = []): int
        {
            throw new RuntimeException('history backfill exploded');
        }
    });

    [$upgrade, $buffer] = upgradeCommand();

    (new ReflectionMethod(Upgrade::class, 'recordBaselineHistory'))->invoke($upgrade);

    expect($buffer->fetch())
        ->toContain(trans('installer::app.upgrade.history-baseline.failed', ['error' => 'history backfill exploded']))
        ->toContain('php artisan unopim:history:baseline');
});

it('records the baseline history after cutover without a warning when it succeeds', function () {
    app()->instance(BaselineHistory::class, new class extends BaselineHistory
    {
        public function recordMissing(?array $models = null, array $except = []): int
        {
            return 3;
        }
    });

    [$upgrade, $buffer] = upgradeCommand();

    (new ReflectionMethod(Upgrade::class, 'recordBaselineHistory'))->invoke($upgrade);

    expect($buffer->fetch())
        ->toContain(trans('installer::app.history-baseline.recorded', ['count' => 3]))
        ->not->toContain('php artisan unopim:history:baseline');
});
