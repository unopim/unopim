<?php

namespace Webkul\Installer\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Database\SQLiteDatabaseDoesNotExistException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;
use Webkul\Core\ElasticSearch;
use Webkul\HistoryControl\Services\BaselineHistory;
use Webkul\Installer\Console\Commands\Installer;
use Webkul\Installer\Helpers\DatabaseManager;
use Webkul\Installer\Helpers\DemoDataInstaller;
use Webkul\Installer\Helpers\EnvironmentManager;
use Webkul\Installer\Helpers\ServerRequirements;
use Webkul\Installer\Http\Requests\AdminConfigSetupRequest;
use Webkul\Installer\Http\Requests\PrepareInstallRequest;
use Webkul\User\Models\AdminProxy;

class InstallerController extends Controller
{
    /**
     * Const Variable For Min PHP Version
     *
     * @var string
     */
    const MIN_PHP_VERSION = '8.4.1';

    /**
     * Const Variable for Static Customer Id
     *
     * @var int
     */
    const USER_ID = 1;

    /**
     * Max age (seconds) of the seeded default admin (id 1) for adminConfigSetup
     * to still promote it — distinguishes an in-progress install from an
     * established live admin whose install seals were lost.
     *
     * @var int
     */
    const ADMIN_SEED_PROMOTION_WINDOW = 86400;

    /**
     * Cloud hosting promo URL shown in the installer top bar.
     *
     * @var string
     */
    const CLOUD_HOSTING_URL = 'https://unopim.com/cloud-hosting/';

    /**
     * Optional add-on packages on offer, keyed by the whitelisted key the
     * client may send, or an empty list while the feature is switched off in
     * `installer.optional_packages`.
     *
     * Display labels live in the `installer::app.installer.index.add-ons.packages.*`
     * lang files and are rendered client-side; only machine values are read here.
     *
     * @return array<string, array{composer: string, install: string}>
     */
    protected function optionalPackages(): array
    {
        if (! config('installer.optional_packages.enabled', false)) {
            return [];
        }

        return config('installer.optional_packages.packages', []);
    }

    /**
     * Create a new controller instance
     */
    public function __construct(
        protected ServerRequirements $serverRequirements,
        protected EnvironmentManager $environmentManager,
        protected DatabaseManager $databaseManager
    ) {}

    /**
     * Abort with 403 once the application is fully installed.
     *
     * Defence in depth for the unauthenticated installer api endpoints: even
     * if the `CanInstall` middleware were bypassed (e.g. a crafted header or
     * a future routing change), the state-changing setup steps must never run
     * again on a live instance. The `storage/installed` marker is written only
     * at the end of the install flow (after admin creation, and after demo data
     * when opted in), so this never blocks a genuine install.
     */
    protected function abortIfInstalled(): void
    {
        abort_if($this->databaseManager->isWebInstallerClosed(), 403);
    }

    /**
     * Abort with 403 when the database is already populated. Guards the
     * destructive pre-admin steps (migration/seed/env) against being replayed
     * on an installed instance whose storage marker was lost.
     */
    protected function abortIfDatabasePopulated(): void
    {
        abort_if($this->databaseManager->isInstalled(), 403);
    }

    /**
     * Allow the admin-promotion step to overwrite only the seeder's freshly
     * created default admin (id 1), never an established live admin.
     *
     * abortIfDatabasePopulated() cannot be used here (the base seeder populates
     * id 1 before this step) and the persistent flag is insufficient for a DB
     * restored between the backfill migration and the flag write. created_at
     * age is the reliable distinguisher; any error or stale timestamp fails
     * closed.
     */
    protected function abortUnlessAdminIsFreshlySeeded(): void
    {
        try {
            $existing = DB::table('admins')->where('id', self::USER_ID)->first();
        } catch (\Throwable $e) {
            report($e);

            abort(403);
        }

        abort_if($existing === null, 403);

        $createdAt = isset($existing->created_at)
            ? strtotime((string) $existing->created_at)
            : false;

        abort_if(
            $createdAt === false
                || (time() - $createdAt) > self::ADMIN_SEED_PROMOTION_WINDOW,
            403
        );
    }

    /**
     * Apply the database credentials from the operator's .env to the live
     * runtime config.
     *
     * The serving process may have booted before the operator authored the
     * .env (persistent `php artisan serve` workers, php-fpm, Octane, etc.),
     * so it would otherwise migrate the wrong database. Re-reading the .env and
     * purging the connection makes the install work on any server, mirroring
     * the CLI installer's loadEnvConfigAtRuntime().
     *
     * Inert under the test runner: DB::purge() would silently discard the
     * suite's DatabaseTransactions rollback and reconnect every subsequent
     * write to the workspace's real .env database — installer tests once wiped
     * a live admin exactly this way.
     */
    protected function reloadDatabaseConfigFromEnv(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        $env = $this->readEnvFile();

        if ($env === []) {
            return;
        }

        $connection = $env['DB_CONNECTION'] ?? config('database.default');

        config(['database.default' => $connection]);

        foreach (['host', 'port', 'database', 'username', 'password', 'prefix'] as $field) {
            $key = 'DB_'.strtoupper($field);

            if (array_key_exists($key, $env)) {
                config(["database.connections.{$connection}.{$field}" => $env[$key]]);
            }
        }

        DB::purge($connection);
    }

    /**
     * Parse the .env file into a key => value map.
     *
     * @return array<string, string>
     */
    protected function readEnvFile(): array
    {
        $path = base_path('.env');

        if (! file_exists($path)) {
            return [];
        }

        $vars = [];

        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (str_starts_with($line, '#')) {
                continue;
            }
            if (! str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);

            $vars[trim($key)] = trim(trim($value), "\"'");
        }

        return $vars;
    }

    /**
     * Write the completion marker that seals the installer.
     *
     * Once this file exists, `CanInstall` redirects every `/install` request
     * (including XHR) and {@see abortIfInstalled()} blocks the api endpoints.
     * It is written at the genuine end of the UI flow — after the admin is
     * created, and after demo data when the operator opts into it. Guarded so
     * the marker is written, and `unopim.installed` dispatched, exactly once
     * even if two end-of-flow requests race.
     */
    protected function markInstalled(): void
    {
        $this->databaseManager->markInstalled();

        if (file_exists(storage_path('installed'))) {
            return;
        }

        File::put(storage_path('installed'), 'Your UnoPim App is Successfully Installed');

        Event::dispatch('unopim.installed');
    }

    /**
     * Installer View Root Page
     *
     * @return View
     */
    public function index()
    {
        $this->guardFreshInstallation();

        $phpVersion = $this->serverRequirements->checkPHPversion(self::MIN_PHP_VERSION);

        $requirements = $this->serverRequirements->validate();

        if (request()->has('locale')) {
            return to_route('installer.index');
        }

        $optionalPackages = $this->optionalPackages();

        $cloudHostingUrl = self::CLOUD_HOSTING_URL;

        $connection = (string) config('database.default');

        $environmentSummary = [
            'credentials_complete' => $this->hasRequiredDatabaseSettings(),
            'app_url'              => (string) config('app.url'),
            'connection'           => $connection,
            'host'                 => (string) config("database.connections.{$connection}.host"),
            'port'                 => (string) config("database.connections.{$connection}.port"),
            'database'             => (string) config("database.connections.{$connection}.database"),
            'username'             => (string) config("database.connections.{$connection}.username"),
            'prefix'               => (string) config("database.connections.{$connection}.prefix"),
        ];

        $mode = config('elasticsearch.connection');
        $settings = config("elasticsearch.connections.{$mode}", []);
        $searchSummary = [
            'ELASTICSEARCH_CONNECTION'   => $mode,
            'ELASTICSEARCH_INDEX_PREFIX' => config('elasticsearch.prefix'),
        ];

        if ($mode === 'cloud') {
            $searchSummary['ELASTICSEARCH_CLOUD_ID'] = filled($settings['id'] ?? null);
        } else {
            $address = $settings['hosts'][0] ?? '';
            $host = parse_url(str_contains($address, '://') ? $address : '//'.$address);
            $searchSummary['ELASTICSEARCH_HOST'] = isset($host['host'])
                ? ($host['scheme'] ?? 'http').'://'.$host['host'].(isset($host['port']) ? ':'.$host['port'] : '')
                : '';
        }

        if ($mode !== 'api') {
            $searchSummary['ELASTICSEARCH_USER'] = $settings['user'] ?? '';
            $searchSummary['ELASTICSEARCH_PASS'] = filled($settings['pass'] ?? null);
        }

        if ($mode !== 'default') {
            $searchSummary['ELASTICSEARCH_API_KEY'] = filled($settings['key'] ?? $settings['api_key'] ?? null);
        }

        return view('installer::installer.index', [
            'requirements'         => $requirements,
            'phpVersion'           => $phpVersion,
            'optionalPackages'     => $optionalPackages,
            'cloudHostingUrl'      => $cloudHostingUrl,
            'environmentSummary'   => $environmentSummary,
            'searchSummary'        => $searchSummary,
            'canEditElasticsearch' => $this->canEditElasticsearch(),
        ]);
    }

    /**
     * Reload database settings and block installation on a marked or populated database.
     */
    protected function guardFreshInstallation(): void
    {
        $this->reloadDatabaseConfigFromEnv();
        $this->abortIfInstalled();
        $this->abortIfDatabasePopulated();
    }

    /**
     * Check whether the installer can persist the Elasticsearch setting.
     *
     * The immutable environment repository accepts the existing value only
     * for keys loaded from the file, even when a server value matches it.
     */
    protected function canEditElasticsearch(): bool
    {
        $path = app()->environmentFilePath();

        if (! is_file($path) || ! File::isReadable($path) || ! File::isWritable($path)) {
            return false;
        }

        $repository = Env::getRepository();
        $value = $repository->get('ELASTICSEARCH_ENABLED');

        return $value === null || $repository->set('ELASTICSEARCH_ENABLED', $value);
    }

    /**
     * Check whether the installer can reach the configured Elasticsearch cluster.
     */
    public function checkElasticsearch(): JsonResponse
    {
        $this->guardFreshInstallation();

        return $this->elasticsearchConnectionError() ?? response()->json(['success' => true]);
    }

    /**
     * Return an error response if the Elasticsearch connection check fails.
     */
    protected function elasticsearchConnectionError(): ?JsonResponse
    {
        $alreadyEnabled = config('elasticsearch.enabled');
        config(['elasticsearch.enabled' => true]);

        try {
            if (ElasticSearch::testConnection()) {
                return null;
            }

            return response()->json([
                'step'  => 'envConfiguration',
                'error' => trans('installer::app.installer.index.environment-configuration.search-failed'),
            ], 422);
        } finally {
            config(['elasticsearch.enabled' => $alreadyEnabled]);
        }
    }

    /**
     * Validate the configured database connection before installation.
     */
    public function checkDatabase(): JsonResponse
    {
        $this->guardFreshInstallation();

        return $this->databaseConfigurationError() ?? response()->json(['success' => true]);
    }

    /**
     * Check that the selected database driver has its required settings.
     */
    protected function hasRequiredDatabaseSettings(): bool
    {
        $settings = config('database.connections.'.config('database.default'), []);

        return filled($settings['database'] ?? null)
            && (($settings['driver'] ?? '') === 'sqlite'
                || (filled($settings['username'] ?? null) && filled($settings['password'] ?? null)));
    }

    /**
     * Return an error response for incomplete settings or a failed database connection.
     */
    protected function databaseConfigurationError(): ?JsonResponse
    {
        $message = 'installer::app.installer.index.environment-configuration.database-unavailable';

        if (! $this->hasRequiredDatabaseSettings()) {
            return response()->json(['error' => trans($message), 'step' => 'envDatabase'], 422);
        }

        try {
            DB::connection()->getPdo();
        } catch (SQLiteDatabaseDoesNotExistException) {
            return response()->json(['error' => trans($message), 'step' => 'envDatabase'], 422);
        } catch (\PDOException) {
            try {
                $this->databaseManager->createDatabaseIfNotExists();
                DB::connection()->getPdo();
            } catch (\Throwable) {
                return response()->json(['error' => trans($message), 'step' => 'envDatabase'], 422);
            }
        }

        return null;
    }

    /**
     * Confirm the operator-authored .env is present and keyed.
     *
     * The installer no longer writes the .env file from wizard input — an
     * unauthenticated endpoint that rewrites the runtime configuration is a
     * backdoor on any exposed pre-install instance. The environment step only
     * verifies the file exists and generates APP_KEY when it is still empty.
     */
    public function envFileSetup(): JsonResponse
    {
        $this->guardFreshInstallation();

        $result = $this->environmentManager->generateEnv([]);

        if ($result instanceof \Exception) {
            return response()->json(['error' => $result->getMessage()], 422);
        }

        return new JsonResponse(['data' => true]);
    }

    /**
     * Run Migration
     */
    public function runMigration()
    {
        $this->guardFreshInstallation();

        try {
            $this->databaseManager->createDatabaseIfNotExists();

            DB::connection()->getPdo();
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], 500);
        }

        abort_unless($this->databaseManager->canStartMigration(), 403);

        return $this->databaseManager->migration();
    }

    /**
     * Run Seeder
     */
    public function runSeeder(): ?string
    {
        $this->guardFreshInstallation();

        abort_unless($this->databaseManager->canStartMigration(), 403);

        $selectedParameters = request()->selectedParameters;
        $allParameters = request()->allParameters;

        $appLocale = $allParameters['app_locale'] ?? null;
        $appCurrency = $allParameters['app_currency'] ?? null;

        $allowedLocales = array_unique(array_merge(
            [($appLocale ?? 'en_US')],
            $selectedParameters['allowed_locales']
        ));

        $allowedCurrencies = array_unique(array_merge(
            [($appCurrency ?? 'USD')],
            $selectedParameters['allowed_currencies']
        ));

        $parameter = [
            'parameter' => [
                'default_locales'    => $appLocale,
                'default_currency'   => $appCurrency,
                'allowed_locales'    => $allowedLocales,
                'allowed_currencies' => $allowedCurrencies,
            ],
        ];

        return $this->databaseManager->seeder($parameter);
    }

    /**
     * Admin Configuration Setup.
     *
     * @return void
     */
    public function adminConfigSetup(AdminConfigSetupRequest $request)
    {
        $this->abortIfInstalled();

        // Fail closed if the install state cannot be positively confirmed.
        abort_unless($this->databaseManager->canConfirmNotInstalled(), 403);

        // Only ever promote the seeder's freshly-created default admin.
        $this->abortUnlessAdminIsFreshlySeeded();

        $this->reloadDatabaseConfigFromEnv();

        $password = password_hash((string) $request->input('password'), PASSWORD_BCRYPT, ['cost' => 10]);
        $uiLocaleId = DB::table('locales')->where('code', $request->input('locale'))->where('status', 1)->first()?->id ?? 58;

        try {
            DB::table('admins')->updateOrInsert(
                [
                    'id' => self::USER_ID,
                ], [
                    'name'         => $request->input('admin'),
                    'email'        => $request->input('email'),
                    'timezone'     => $request->input('timezone'),
                    'ui_locale_id' => $uiLocaleId,
                    'password'     => $password,
                    'role_id'      => 1,
                    'status'       => 1,
                ]
            );

            resolve(BaselineHistory::class)->recordMissing([AdminProxy::class]);
        } catch (\Throwable $th) {
            report($th);

            return response()->json([
                'success' => false,
                'error'   => $th->getMessage(),
                'errors'  => ['admin' => [$th->getMessage()]],
            ], 500);
        }

        $this->markInstalled();
    }

    /**
     * Persist the install configuration server-side ahead of the streaming run.
     *
     * Stashes the admin credentials, sample-data flag, allowed
     * locales/currencies and the (whitelisted) optional-package keys in a temp
     * state file — never the .env, which the installer does not write. The
     * actual install is driven by {@see processInstall()} over a GET
     * EventSource, which cannot carry a body — so the admin password never
     * travels in a query string; it is read back from the state file inside
     * the SSE stream.
     */
    public function prepareInstall(PrepareInstallRequest $request): JsonResponse
    {
        $this->guardFreshInstallation();

        if (($error = $this->databaseConfigurationError()) instanceof JsonResponse) {
            return $error;
        }

        $enableElasticsearch = $request->boolean('enable_elasticsearch', config('elasticsearch.enabled'));

        if ($enableElasticsearch !== config('elasticsearch.enabled') && ! $this->canEditElasticsearch()) {
            return response()->json([
                'step'  => 'envConfiguration',
                'error' => trans('installer::app.installer.index.environment-configuration.search-locked'),
            ], 422);
        }

        if ($enableElasticsearch && ($error = $this->elasticsearchConnectionError())) {
            return $error;
        }

        $admin = $request->input('admin', []);

        $normalizeCode = fn (mixed $value): string => strip_tags((string) $value);
        $allowedLocales = (array) $request->input('allowed_locales', []);
        $allowedCurrencies = (array) $request->input('allowed_currencies', []);

        $requestedPackages = (array) $request->input('packages', []);

        // Whitelist package keys against the server-side map — never trust the
        // client with composer/artisan arguments. Unknown keys are dropped.
        $packages = array_values(array_filter(
            array_map(strval(...), $requestedPackages),
            fn (string $key): bool => isset($this->optionalPackages()[$key])
        ));

        // Persist to a temp state file rather than the session: the SSE stream is
        // a separate GET request and the session is unreliable across the install
        // (APP_KEY is regenerated during env-file-setup, the sessions table may
        // not exist yet, etc.). The file is consumed and deleted by processInstall.
        File::put(
            $this->installerStatePath(),
            json_encode([
                'admin' => [
                    'admin'    => strip_tags((string) ($admin['admin'] ?? '')),
                    'email'    => strip_tags((string) ($admin['email'] ?? '')),
                    'password' => (string) ($admin['password'] ?? ''),
                    'timezone' => strip_tags((string) ($admin['timezone'] ?? 'UTC')),
                    'locale'   => strip_tags((string) ($admin['locale'] ?? 'en_US')),
                ],
                'enable_elasticsearch' => $enableElasticsearch,
                'sample'               => $request->boolean('sample'),
                'packages'             => $packages,
                'app_locale'           => strip_tags((string) $request->input('app_locale', 'en_US')),
                'app_currency'         => strip_tags((string) $request->input('app_currency', 'USD')),
                'allowed_locales'      => array_map($normalizeCode, $allowedLocales),
                'allowed_currencies'   => array_map($normalizeCode, $allowedCurrencies),
            ])
        );

        // The state file holds the admin password until processInstall consumes it,
        // so restrict it to the owner only (never group/world readable).
        @chmod($this->installerStatePath(), 0600);

        return new JsonResponse(['success' => true]);
    }

    /**
     * Delete the transient installer state file (it holds the admin password
     * in plaintext). Idempotent; a failed delete is reported rather than hidden.
     *
     * @return bool True when the file is gone, false when it could not be deleted.
     */
    protected function deleteInstallerState(string $path): bool
    {
        if (! file_exists($path)) {
            return true;
        }

        if (! @unlink($path) && file_exists($path)) {
            report(new \RuntimeException("Could not delete installer state file [{$path}]; remove it manually, it contains the admin password."));

            return false;
        }

        return true;
    }

    /**
     * Path of the transient installer state file written by prepareInstall and
     * consumed (then deleted) by processInstall.
     */
    protected function installerStatePath(): string
    {
        return storage_path('app/installer-state.json');
    }

    /**
     * Prepare the process for a long-running, live-streamed response.
     */
    protected function prepareStreamOutput(): void
    {
        @set_time_limit(0);
        @ignore_user_abort(true);

        @ini_set('zlib.output_compression', '0');
        @ini_set('output_buffering', '0');
        while (ob_get_level() > 0) {
            @ob_end_flush();
        }
        @ob_implicit_flush(true);
    }

    /**
     * Run the entire installation server-side and stream it to the browser.
     *
     * Returns a Server-Sent Events stream (consumed by an EventSource in the
     * wizard's terminal panel). Each step emits its log lines live; a failing
     * add-on never aborts the run. The flow mirrors the CLI installer:
     * database → migrate → seed → admin → optional sample data → optional
     * add-on packages → seal. Admin credentials and selections are read from the
     * session populated by {@see prepareInstall()}, so nothing sensitive rides
     * in the GET query string.
     */
    public function processInstall(): StreamedResponse
    {
        $this->guardFreshInstallation();

        $statePath = $this->installerStatePath();
        $state = file_exists($statePath) ? (json_decode(File::get($statePath), true) ?: []) : [];

        $enableElasticsearch = $state['enable_elasticsearch'] ?? config('elasticsearch.enabled');
        $admin = (array) ($state['admin'] ?? []);
        $sample = (bool) ($state['sample'] ?? false);
        $packages = (array) ($state['packages'] ?? []);
        $appLocale = $state['app_locale'] ?? 'en_US';
        $appCurrency = $state['app_currency'] ?? 'USD';
        $allowedLocales = (array) ($state['allowed_locales'] ?? []);
        $allowedCurrencies = (array) ($state['allowed_currencies'] ?? []);

        $response = new StreamedResponse(function () use (
            $statePath,
            $enableElasticsearch,
            $admin,
            $sample,
            $packages,
            $appLocale,
            $appCurrency,
            $allowedLocales,
            $allowedCurrencies
        ): void {
            $emit = function (string $text): void {
                echo 'data: '.json_encode(['line' => $text]).PHP_EOL.PHP_EOL;

                @ob_flush();
                @flush();
            };

            $emitLines = function (string $output) use ($emit): void {
                foreach (preg_split('/\r\n|\r|\n/', rtrim($output)) as $line) {
                    if (trim($line) !== '') {
                        $emit($line);
                    }
                }
            };

            $this->prepareStreamOutput();

            // Once the admin is committed, a later failure must still seal the
            // installer so the half-completed install cannot be re-driven.
            $administratorCreated = false;

            try {
                if ($enableElasticsearch !== config('elasticsearch.enabled')) {
                    throw_unless($this->canEditElasticsearch(), \RuntimeException::class, trans('installer::app.installer.index.environment-configuration.search-locked'));

                    Env::writeVariable('ELASTICSEARCH_ENABLED', $enableElasticsearch ? 'true' : 'false', app()->environmentFilePath(), true);

                    if (app()->configurationIsCached()) {
                        Artisan::call('config:clear');
                    }

                    config(['elasticsearch.enabled' => $enableElasticsearch]);
                }

                // a. Database
                $emit(trans('installer::app.installer.index.terminal.preparing-database'));

                try {
                    $this->databaseManager->createDatabaseIfNotExists();
                } catch (\Throwable $e) {
                    // Shared hosting commonly forbids CREATE DATABASE (the DB is
                    // created via cPanel). Note it and continue; the connection
                    // check below surfaces a clear error if it truly is missing.
                    $emit('  ('.$e->getMessage().')');
                }

                DB::connection()->getPdo();
                $emit(trans('installer::app.installer.index.terminal.database-ready'));

                // b. Migrate
                $emit(trans('installer::app.installer.index.terminal.migrating'));
                abort_unless($this->databaseManager->canStartMigration(), 403);
                $this->databaseManager->dropCurrentPrefixTables();
                Artisan::call('migrate', ['--force' => true]);
                $emitLines(Artisan::output());
                $emit(trans('installer::app.installer.index.terminal.migrated'));

                // c. Seed base data
                $emit(trans('installer::app.installer.index.terminal.seeding'));

                $locales = array_values(array_unique(array_merge([$appLocale], $allowedLocales)));
                $currencies = array_values(array_unique(array_merge([$appCurrency], $allowedCurrencies)));

                $this->databaseManager->seeder([
                    'parameter' => [
                        'default_locales'    => $appLocale,
                        'default_locale'     => $appLocale,
                        'default_currency'   => $appCurrency,
                        'allowed_locales'    => $locales,
                        'allowed_currencies' => $currencies,
                    ],
                ]);
                $emit(trans('installer::app.installer.index.terminal.seeded'));

                // d. Administrator
                $emit(trans('installer::app.installer.index.terminal.creating-admin'));
                $this->createAdminFromSession($admin);
                $administratorCreated = true;

                if (! $this->deleteInstallerState($statePath)) {
                    $emit(trans('installer::app.installer.index.terminal.state-file-not-deleted', ['path' => $statePath]));
                }

                $emit(trans('installer::app.installer.index.terminal.admin-created'));

                // e. Sample data (optional)
                if ($sample) {
                    $emit(trans('installer::app.installer.index.terminal.installing-sample'));

                    $result = resolve(DemoDataInstaller::class)->seedCatalog(deferSearchIndex: true);

                    if (! ($result['success'] ?? false)) {
                        $emit(trans('installer::app.installer.index.terminal.sample-failed', [
                            'message' => $result['error'] ?? '',
                        ]));
                    } else {
                        $emit(trans('installer::app.installer.index.terminal.sample-done'));
                    }
                }

                // f. Optional add-on packages
                foreach ($packages as $key) {
                    if (! isset($this->optionalPackages()[$key])) {
                        continue;
                    }

                    $package = $this->optionalPackages()[$key];

                    $this->installPackageStreamed($package, $emit, $emitLines);
                }

                if ($enableElasticsearch) {
                    resolve(DemoDataInstaller::class)->indexElasticsearch($emit);
                }

                // g. Seal the installation.
                $this->markInstalled();

                echo 'event: done'.PHP_EOL;
                echo 'data: '.json_encode(['redirect' => '/admin']).PHP_EOL.PHP_EOL;

                @ob_flush();
                @flush();
            } catch (\Throwable $e) {
                report($e);

                // Seal if the admin was already created, so the reachable
                // endpoints cannot be replayed to overwrite it.
                if ($administratorCreated) {
                    $this->markInstalled();
                }

                echo 'event: install-error'.PHP_EOL;
                echo 'data: '.json_encode(['message' => $e->getMessage()]).PHP_EOL.PHP_EOL;

                @ob_flush();
                @flush();
            } finally {
                $this->deleteInstallerState($statePath);
            }
        });

        $response->headers->set('Content-Type', 'text/event-stream');
        $response->headers->set('Cache-Control', 'no-cache');
        $response->headers->set('X-Accel-Buffering', 'no');
        $response->headers->set('Connection', 'keep-alive');

        return $response;
    }

    /**
     * Insert the administrator record from the session-stored credentials.
     *
     * Mirrors {@see adminConfigSetup()} but reads from the session (populated by
     * {@see prepareInstall()}) so the password is never carried in the SSE GET
     * request.
     *
     * @param  array<string, string>  $admin
     */
    protected function createAdminFromSession(array $admin): void
    {
        $password = password_hash((string) ($admin['password'] ?? ''), PASSWORD_BCRYPT, ['cost' => 10]);

        $uiLocaleId = DB::table('locales')
            ->where('code', $admin['locale'] ?? 'en_US')
            ->where('status', 1)
            ->first()?->id ?? 58;

        DB::table('admins')->updateOrInsert(
            ['id' => self::USER_ID],
            [
                'name'         => $admin['admin'] ?? 'Admin',
                'email'        => $admin['email'] ?? 'admin@example.com',
                'timezone'     => $admin['timezone'] ?? 'UTC',
                'ui_locale_id' => $uiLocaleId,
                'password'     => $password,
                'role_id'      => 1,
                'status'       => 1,
            ]
        );

        resolve(BaselineHistory::class)->recordMissing([AdminProxy::class]);
    }

    /**
     * Install one optional package, streaming Composer and artisan output live.
     *
     * Mirrors the CLI installer (`composer require` then the package's own
     * artisan install command, both spawned as fresh processes). A failure for
     * one package is reported with the manual fallback commands and never aborts
     * the overall install.
     *
     * @param  array{composer: string, label: string, install: string}  $package
     */
    protected function installPackageStreamed(array $package, callable $emit, callable $emitLines): void
    {
        $emit(trans('installer::app.installer.index.terminal.installing-package', [
            'label'    => $package['label'],
            'composer' => $package['composer'],
        ]));

        // Shared/FTP-only hosting has no shell access (proc_open disabled, no
        // composer binary), so do not attempt to run anything — show the manual
        // commands to run from a machine that does have shell access instead.
        if (! $this->canRunProcesses()) {
            $emit(trans('installer::app.installer.index.terminal.package-manual', [
                'label' => $package['label'],
            ]));

            $emit('  composer require '.$package['composer'].' && php artisan '.$package['install']);

            return;
        }

        $stream = function ($type, $buffer) use ($emitLines): void {
            $emitLines($buffer);
        };

        // Composer needs a writable HOME/COMPOSER_HOME and the binary on PATH —
        // a web process often has neither, so set them explicitly.
        $composerHome = storage_path('app/installer-composer');

        if (! is_dir($composerHome)) {
            @mkdir($composerHome, 0775, true);
        }

        $env = [
            'COMPOSER_HOME'           => $composerHome,
            'HOME'                    => $composerHome,
            'COMPOSER_NO_INTERACTION' => '1',
            'PATH'                    => getenv('PATH').PATH_SEPARATOR.'/usr/local/bin'.PATH_SEPARATOR.'/usr/bin',
        ];

        $composerBin = $this->resolveComposerBinary();

        try {
            $composer = new Process([...$composerBin, 'require', $package['composer']], base_path(), $env, null, null);
            $composer->run($stream);

            if (! $composer->isSuccessful()) {
                throw new \RuntimeException($composer->getErrorOutput() ?: 'composer require failed');
            }

            $artisan = new Process(
                [$this->resolvePhpBinary(), base_path('artisan'), $package['install'], '--no-interaction'],
                base_path(),
                $this->resolvedDatabaseEnv() + $env,
                null,
                null
            );
            $artisan->run($stream);

            if (! $artisan->isSuccessful()) {
                throw new \RuntimeException($artisan->getErrorOutput() ?: 'package install command failed');
            }

            $emit(trans('installer::app.installer.index.terminal.package-installed', [
                'label' => $package['label'],
            ]));
        } catch (\Throwable $e) {
            $emit(trans('installer::app.installer.index.terminal.package-failed', [
                'label'   => $package['label'],
                'message' => $e->getMessage(),
            ]));

            $emit('  composer require '.$package['composer'].' && php artisan '.$package['install']);
        }
    }

    /**
     * Whether the host can spawn external processes (composer / artisan).
     *
     * FTP-only shared hosting disables proc_open (and ships no composer binary),
     * so the add-on auto-install must degrade to printing the manual commands.
     */
    protected function canRunProcesses(): bool
    {
        if (! function_exists('proc_open')) {
            return false;
        }

        $disabled = array_map(trim(...), explode(',', strtolower((string) ini_get('disable_functions'))));

        return ! in_array('proc_open', $disabled, true);
    }

    /**
     * Locations probed for a composer executable, in priority order.
     *
     * @return array<int, string>
     */
    protected function composerProbePaths(): array
    {
        return [
            '/usr/local/bin/composer',
            '/usr/bin/composer',
            base_path('composer.phar'),
            base_path('bin/composer/composer.phar'),
        ];
    }

    /**
     * Resolve the PHP executable used to spawn child processes.
     *
     * `PHP_BINARY` is empty on some web SAPIs, which spawns a command whose
     * first argument is an empty string — the shell reports "Permission
     * denied" and exit 127, and the install fails with nothing to act on.
     */
    protected function resolvePhpBinary(): string
    {
        if (PHP_BINARY !== '' && is_executable(PHP_BINARY) && ! str_contains(basename(PHP_BINARY), 'fpm')) {
            return PHP_BINARY;
        }

        return (new PhpExecutableFinder)->find(false) ?: 'php';
    }

    /**
     * Resolve the composer executable as a process-argument prefix.
     *
     * A web process PATH may not include composer, so probe common locations
     * and the project-local / bundled composer.phar files before falling
     * back to bare "composer".
     *
     * @return array<int, string>
     */
    protected function resolveComposerBinary(): array
    {
        foreach ($this->composerProbePaths() as $path) {
            if (is_file($path)) {
                return str_ends_with($path, '.phar') ? [$this->resolvePhpBinary(), $path] : [$path];
            }
        }

        return ['composer'];
    }

    /**
     * Database environment derived from the resolved connection, passed to the
     * spawned package-install process so it talks to the same database.
     *
     * @return array<string, string>
     */
    protected function resolvedDatabaseEnv(): array
    {
        $connection = config('database.default');

        return [
            'DB_CONNECTION' => (string) $connection,
            'DB_HOST'       => (string) config("database.connections.{$connection}.host"),
            'DB_PORT'       => (string) config("database.connections.{$connection}.port"),
            'DB_DATABASE'   => (string) config("database.connections.{$connection}.database"),
            'DB_USERNAME'   => (string) config("database.connections.{$connection}.username"),
            'DB_PASSWORD'   => (string) config("database.connections.{$connection}.password"),
            'DB_PREFIX'     => (string) config("database.connections.{$connection}.prefix"),
        ];
    }
}
