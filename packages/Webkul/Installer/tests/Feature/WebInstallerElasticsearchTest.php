<?php

use Illuminate\Support\Facades\Artisan;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Webkul\Installer\Helpers\DatabaseManager;
use Webkul\Installer\Helpers\DemoDataInstaller;
use Webkul\Installer\Helpers\EnvironmentManager;
use Webkul\Installer\Helpers\ServerRequirements;
use Webkul\Installer\Http\Controllers\InstallerController;

beforeEach(function (): void {
    $this->database = $this->mock(DatabaseManager::class);
    $this->controller = Mockery::mock(InstallerController::class, [
        app(ServerRequirements::class),
        app(EnvironmentManager::class),
        $this->database,
    ])->makePartial()->shouldAllowMockingProtectedMethods();
});

it('blocks the installer summary when the reloaded connection is already installed', function (string $guard): void {
    $reloaded = false;

    $this->controller->shouldReceive('reloadDatabaseConfigFromEnv')->once()->andReturnUsing(function () use (&$reloaded): void {
        $reloaded = true;
    });

    $this->database->shouldReceive('isWebInstallerClosed')->andReturnUsing(function () use (&$reloaded, $guard): bool {
        return $reloaded && $guard === 'marked';
    });
    $this->database->shouldReceive('isInstalled')->andReturnUsing(function () use (&$reloaded, $guard): bool {
        return $reloaded && $guard === 'populated';
    });

    expect(fn () => $this->controller->index())->toThrow(function (HttpException $exception): void {
        expect($exception->getStatusCode())->toBe(403);
    });
})->with(['marked', 'populated']);

it('renders a labelled Elasticsearch checkbox locked only when already enabled', function (bool $enabled): void {
    config(['elasticsearch.enabled' => $enabled]);
    $this->database->shouldReceive('isWebInstallerClosed', 'isInstalled')->andReturnFalse();

    $html = $this->controller->index()->render();

    preg_match('/<input[^>]*id="enable_elasticsearch"[^>]*>/', $html, $input);

    expect($input[0] ?? '')->toContain('type="checkbox"', 'class="sr-only peer"', 'aria-labelledby="enable_elasticsearch_label"')
        ->and($html)->toContain('id="enable_elasticsearch_label"', 'for="enable_elasticsearch"')
        ->and(str_contains($input[0], 'disabled'))->toBe($enabled);
})->with([true, false]);

it('runs the category and product indexers after demo seeding only when enabled', function (bool $enabled): void {
    config(['elasticsearch.enabled' => $enabled]);
    $statePath = tempnam(sys_get_temp_dir(), 'installer-');

    $this->database->shouldReceive('isWebInstallerClosed', 'isInstalled')->andReturnFalse();
    $this->database->shouldReceive('canStartMigration')->andReturnTrue();
    $this->database->shouldReceive('createDatabaseIfNotExists', 'dropCurrentPrefixTables')->once();
    $this->database->shouldReceive('seeder')->once()->globally()->ordered()->andReturnNull();

    $this->controller->shouldReceive('installerStatePath')->andReturn($statePath);
    $this->controller->shouldReceive('prepareStreamOutput', 'createAdminFromSession')->once();

    $this->partialMock(DemoDataInstaller::class)->shouldReceive('seedCatalog')
        ->with(null, false, false, true)
        ->once()->globally()->ordered()->andReturn(['success' => true]);

    Artisan::shouldReceive('call')->with('migrate', ['--force' => true])->once()->andReturn(0);
    Artisan::shouldReceive('output')->andReturn('');
    Artisan::shouldReceive('registerCommand')->times($enabled ? 2 : 0);

    foreach (['unopim:category:index', 'unopim:product:index'] as $command) {
        Artisan::shouldReceive('call')->with($command)->times($enabled ? 1 : 0)->globally()->ordered()->andReturn(0);
    }

    $this->controller->shouldReceive('markInstalled')->once()->globally()->ordered();

    file_put_contents($statePath, json_encode(['sample' => true, 'enable_elasticsearch' => $enabled]));

    $level = ob_get_level();
    $stream = '';
    ob_start(function (string $chunk) use (&$stream): string {
        $stream .= $chunk;

        return '';
    });

    try {
        $this->controller->processInstall()->sendContent();
    } finally {
        while (ob_get_level() > $level) {
            ob_end_clean();
        }

        if (file_exists($statePath)) {
            unlink($statePath);
        }
    }

    expect($stream)->toContain('event: done')->not->toContain('event: install-error');
})->with([true, false]);
