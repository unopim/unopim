<?php

use Dotenv\Dotenv;
use Dotenv\Repository\Adapter\ArrayAdapter;
use Dotenv\Repository\RepositoryBuilder;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Webkul\Installer\Helpers\DatabaseManager;
use Webkul\Installer\Helpers\DemoDataInstaller;
use Webkul\Installer\Helpers\EnvironmentManager;
use Webkul\Installer\Helpers\ServerRequirements;
use Webkul\Installer\Http\Controllers\InstallerController;
use Webkul\Installer\Http\Requests\PrepareInstallRequest;

beforeEach(function (): void {
    $this->originalEnvironment = app()->environmentFilePath();
    $this->originalRepository = Env::getRepository();
    $this->envPath = tempnam(sys_get_temp_dir(), 'installer-env-');
    app()->useEnvironmentPath(dirname($this->envPath))->loadEnvironmentFrom(basename($this->envPath));
    installerSearchSetting($this->envPath);

    $this->database = $this->partialMock(DatabaseManager::class);
    $this->controller = Mockery::mock(InstallerController::class, [
        app(ServerRequirements::class),
        app(EnvironmentManager::class),
        $this->database,
    ])->makePartial()->shouldAllowMockingProtectedMethods();
});

afterEach(function (): void {
    (new ReflectionProperty(Env::class, 'repository'))->setValue(null, $this->originalRepository);
    app()->useEnvironmentPath(dirname($this->originalEnvironment))->loadEnvironmentFrom(basename($this->originalEnvironment));

    if (is_file($this->envPath)) {
        unlink($this->envPath);
    }
});

it('blocks installer requests when the reloaded connection is already installed', function (string $method, string $guard): void {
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

    expect(fn (): View|JsonResponse => $this->controller->{$method}())->toThrow(function (HttpException $exception): void {
        expect($exception->getStatusCode())->toBe(403);
    });
})->with(['index', 'checkElasticsearch', 'checkDatabase'])->with(['marked', 'populated']);

/**
 * Load the effective search setting with a fresh environment repository.
 */
function installerSearchSetting(string $path, ?bool $serverValue = null): bool
{
    $adapter = ArrayAdapter::create()->get();

    if ($serverValue !== null) {
        $adapter->write('ELASTICSEARCH_ENABLED', json_encode($serverValue));
    }

    $repository = RepositoryBuilder::createWithNoAdapters()->addAdapter($adapter)->immutable()->make();
    Dotenv::create($repository, dirname($path), basename($path))->safeLoad();
    (new ReflectionProperty(Env::class, 'repository'))->setValue(null, $repository);

    return (require config_path('elasticsearch.php'))['enabled'];
}

it('locks externally managed search settings and rejects an override', function (?bool $serverValue, ?bool $fileValue, bool $writable = true): void {
    $path = $this->envPath;

    if ($fileValue === null) {
        unlink($path);
    } else {
        file_put_contents($path, 'ELASTICSEARCH_ENABLED='.json_encode($fileValue));
    }

    if (! $writable) {
        File::partialMock()->shouldReceive('isWritable')->with($path)->andReturnFalse();
    }

    $enabled = installerSearchSetting($path, $serverValue);
    expect($enabled)->toBe($serverValue ?? $fileValue ?? false);
    config(['elasticsearch.enabled' => $enabled]);
    $this->database->shouldReceive('isWebInstallerClosed', 'isInstalled')->andReturnFalse();
    $this->controller->shouldReceive('databaseConfigurationError')->andReturnNull();
    $this->controller->shouldNotReceive('installerStatePath', 'elasticsearchConnectionError');

    $html = $this->controller->index()->render();
    preg_match('/<input[^>]*id="enable_elasticsearch"[^>]*>/', $html, $input);
    expect($input[0])->toContain('disabled', 'aria-describedby="elasticsearch_help"')
        ->and($html)->not->toContain(trans('installer::app.installer.index.environment-configuration.search-env-note'))
        ->and($html)->toContain('ELASTICSEARCH_ENABLED', 'enableElasticsearch: '.json_encode($enabled));

    $request = PrepareInstallRequest::create('/install/api/prepare', 'POST', ['enable_elasticsearch' => ! $enabled]);
    $response = $this->controller->prepareInstall($request);

    expect($response->getStatusCode())->toBe(422)
        ->and($response->getData()->step)->toBe('envConfiguration')
        ->and(installerSearchSetting($path, $serverValue))->toBe($enabled);
})->with([
    'server on'       => [true, false],
    'server off'      => [false, true],
    'matching values' => [true, true],
    'missing file'    => [null, null],
    'read-only file'  => [null, true, false],
]);

it('uses the Elasticsearch setting as an editable checkbox default', function (bool $enabled): void {
    config(['elasticsearch.enabled' => $enabled]);
    $this->database->shouldReceive('isWebInstallerClosed', 'isInstalled')->andReturnFalse();

    $html = $this->controller->index()->render();

    preg_match('/<input[^>]*id="enable_elasticsearch"[^>]*>/', $html, $input);

    expect($input[0] ?? '')->toContain('type="checkbox"', 'class="sr-only peer"', 'aria-labelledby="enable_elasticsearch_label"')
        ->and($html)->toContain('id="enable_elasticsearch_label"', 'for="enable_elasticsearch"')
        ->and($input[0])->not->toContain('disabled')
        ->and($html)->toContain('enableElasticsearch: '.json_encode($enabled));
})->with([true, false]);

it('checks connectivity and stores the selected Elasticsearch setting during preparation', function (bool $configured, array $input, bool $enabled): void {
    config(['elasticsearch.enabled' => $configured]);
    $statePath = tempnam(sys_get_temp_dir(), 'installer-');

    $this->database->shouldReceive('isWebInstallerClosed', 'isInstalled')->andReturnFalse();
    $this->controller->shouldReceive('databaseConfigurationError')->andReturnNull();
    $this->controller->shouldReceive('installerStatePath')->andReturn($statePath);
    $this->controller->shouldReceive('elasticsearchConnectionError')->times($enabled ? 1 : 0)->andReturnNull();

    try {
        $request = PrepareInstallRequest::create('/install/api/prepare', 'POST', $input);
        $this->controller->prepareInstall($request);

        expect(json_decode(file_get_contents($statePath), true)['enable_elasticsearch'])->toBe($enabled);
    } finally {
        unlink($statePath);
    }
})->with([
    'opt out'          => [true, ['enable_elasticsearch' => false], false],
    'opt in'           => [false, ['enable_elasticsearch' => true], true],
    'omitted enabled'  => [true, [], true],
    'omitted disabled' => [false, [], false],
]);

it('rejects invalid Elasticsearch choices', function (): void {
    $validator = Validator::make(['enable_elasticsearch' => 'invalid'], (new PrepareInstallRequest)->rules());

    expect($validator->errors()->has('enable_elasticsearch'))->toBeTrue();
});

it('runs the category and product indexers after demo seeding only when enabled', function (bool $enabled): void {
    config(['elasticsearch.enabled' => ! $enabled]);
    $statePath = tempnam(sys_get_temp_dir(), 'installer-');
    $envPath = $this->envPath;
    file_put_contents($envPath, 'ELASTICSEARCH_ENABLED='.json_encode(! $enabled).PHP_EOL);

    $this->database->shouldReceive('isWebInstallerClosed', 'isInstalled')->andReturnFalse();
    $this->database->shouldReceive('canStartMigration')->andReturnTrue();
    $this->database->shouldReceive('createDatabaseIfNotExists', 'dropCurrentPrefixTables')->once();
    $this->database->shouldReceive('seeder')->once()->globally()->ordered()->andReturnNull();

    $this->controller->shouldReceive('installerStatePath')->andReturn($statePath);
    $this->controller->shouldReceive('prepareStreamOutput', 'createAdminFromSession')->once();

    $installer = new class extends DemoDataInstaller
    {
        public int $calls = 0;

        public function seed(?Closure $reporter = null, bool $force = false, bool $large = false): array
        {
            $this->calls++;

            return ['success' => true];
        }
    };
    app()->instance(DemoDataInstaller::class, $installer);

    Artisan::shouldReceive('call')->with('migrate', ['--force' => true])->once()->andReturn(0);
    Artisan::shouldReceive('output')->andReturn('');
    Artisan::shouldReceive('registerCommand')->times($enabled ? 2 : 0);

    foreach (['unopim:category:index', 'unopim:product:index'] as $command) {
        Artisan::shouldReceive('call')->with($command)->times($enabled ? 1 : 0)->globally()->ordered()->andReturnUsing(function () use ($installer): int {
            expect($installer->calls)->toBe(1);

            return 0;
        });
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
        installerSearchSetting($envPath);
        $this->controller->processInstall()->sendContent();

        expect($installer->calls)->toBe(1)
            ->and(config('elasticsearch.enabled'))->toBe($enabled)
            ->and(installerSearchSetting($envPath))->toBe($enabled)
            ->and(trim(file_get_contents($envPath)))->toBe('ELASTICSEARCH_ENABLED='.json_encode($enabled));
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
