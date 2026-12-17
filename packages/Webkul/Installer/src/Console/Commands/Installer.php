<?php

namespace Webkul\Installer\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;
use Webkul\Core\ElasticSearch;
use Webkul\HistoryControl\Services\BaselineHistory;
use Webkul\Installer\Console\Prompts\PreselectedSearchValue;
use Webkul\Installer\Database\Seeders\DatabaseSeeder as UnoPimDatabaseSeeder;
use Webkul\Installer\Events\ComposerEvents;
use Webkul\Installer\Helpers\DatabaseManager;
use Webkul\Installer\Helpers\DemoDataInstaller;
use Webkul\Installer\Helpers\PlatformModules;
use Webkul\Installer\Http\Requests\AdminCredentialsRequest;
use Webkul\User\Models\AdminProxy;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\multisearch;
use function Laravel\Prompts\multiselect;
use function Laravel\Prompts\password;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

#[Description('UnoPim installer.')]
#[Signature('unopim:install
        { --skip-env-check : Skip env check. }
        { --skip-admin-creation : Skip admin creation. }
        { --with-demo-data : Seed sample products and demo data. }
        { --modules= : Comma-separated platform modules to enable, e.g. pim. }
        { --with-packages= : Comma-separated optional packages to install (dam). }
        { --force : Drop the existing tables without asking, also when the table prefix is empty. }')]
class Installer extends Command
{
    /**
     * Server-based drivers the wizard can configure. Kept in step with the
     * connections in `config/database.php` — a driver missing here is a driver
     * nobody can install onto.
     */
    public const DATABASE_DRIVERS = ['mysql', 'mariadb', 'pgsql', 'sqlsrv'];

    /**
     * Locales list.
     *
     * @var array
     */
    protected $locales = [
        'ar_AE' => 'Arabic (United Arab Emirates)',
        'ca_ES' => 'Catalan (Spain)',
        'da_DK' => 'Danish (Denmark)',
        'de_DE' => 'German (Germany)',
        'en_AU' => 'English (Australia)',
        'en_CA' => 'English (Canada)',
        'en_GB' => 'English (United Kingdom)',
        'en_NZ' => 'English (New Zealand)',
        'en_US' => 'English (United States)',
        'es_ES' => 'Spanish (Spain)',
        'es_VE' => 'Spanish (Venezuela)',
        'fi_FI' => 'Finnish (Finland)',
        'fr_CA' => 'French (Canada)',
        'fr_FR' => 'French (France)',
        'hi_IN' => 'Hindi (India)',
        'hr_HR' => 'Croatian (Croatia)',
        'it_IT' => 'Italian (Italy)',
        'ja_JP' => 'Japanese (Japan)',
        'ko_KR' => 'Korean (South Korea)',
        'nl_NL' => 'Dutch (Netherlands)',
        'no_NO' => 'Norwegian (Norway)',
        'pl_PL' => 'Polish (Poland)',
        'pt_BR' => 'Portuguese (Brazil)',
        'pt_PT' => 'Portuguese (Portugal)',
        'ro_RO' => 'Romanian (Romania)',
        'ru_RU' => 'Russian (Russia)',
        'sv_SE' => 'Swedish (Sweden)',
        'tl_PH' => 'Tagalog (Philippines)',
        'tr_TR' => 'Turkish (Turkey)',
        'uk_UA' => 'Ukrainian (Ukraine)',
        'vi_VN' => 'Vietnamese (Vietnam)',
        'zh_CN' => 'Chinese (China)',
        'zh_TW' => 'Chinese (Taiwan)',
    ];

    /**
     * Currencies list.
     *
     * @var array
     */
    protected $currencies = [
        'CAD' => 'Canadian Dollar',
        'CNY' => 'Chinese Yuan',
        'AED' => 'Dirham',
        'EUR' => 'Euro',
        'INR' => 'Indian Rupee',
        'IRR' => 'Iranian Rial',
        'AFN' => 'Israeli Shekel',
        'JPY' => 'Japanese Yen',
        'GBP' => 'Pound Sterling',
        'RUB' => 'Russian Ruble',
        'SAR' => 'Saudi Riyal',
        'TRY' => 'Turkish Lira',
        'USD' => 'US Dollar',
        'UAH' => 'Ukrainian Hryvnia',
    ];

    /**
     * Optional add-on packages on offer, or an empty list while the feature is
     * switched off in `installer.optional_packages`.
     *
     * @return array<string, array{composer: string, label: string, install: string}>
     */
    protected function optionalPackages(): array
    {
        if (! config('installer.optional_packages.enabled', false)) {
            return [];
        }

        return config('installer.optional_packages.packages', []);
    }

    /**
     * Install and configure UnoPIm.
     */
    public function handle(): void
    {
        $platformModules = resolve(PlatformModules::class);

        $option = $this->option('modules');

        $modules = is_string($option)
            ? $platformModules->parse($option)
            : $this->resolvePlatformModules($platformModules);

        $errors = $platformModules->errors($modules);

        if ($errors !== []) {
            $this->fail(trans('installer::app.installer.console.invalid-modules', [
                'modules' => implode(', ', $modules),
                'allowed' => implode(', ', $platformModules->options()),
            ]).' '.implode(' ', $errors));
        }

        $applicationDetails = $this->option('skip-env-check')
            ? []
            : $this->checkForEnvFile();

        $this->loadEnvConfigAtRuntime();

        $this->warn('Step: Generating key...');
        $this->call('key:generate');

        $this->warn('Step: Generating API signing keys...');
        $this->call('unopim:passport:keys');

        if (config('elasticsearch.enabled') == 'true') {
            $this->warn('Step: Testing ElasticSearch Connection...');
            if (! ElasticSearch::testConnection()) {
                $this->error('Verify that the correct credentials are provided to establish a connection with ElasticSearch.');

                return;
            }
            $this->info('Elasticsearch Connected successfully');
        }

        $this->warn('Step: Dropping existing tables for table prefix '.(DB::getTablePrefix() ?: '(none)').'...');

        $this->dropExistingTables();

        $this->warn('Step: Migrating all tables...');
        $this->call('migrate');

        $this->warn('Step: Seeding basic data for UnoPim kickstart...');
        resolve(UnoPimDatabaseSeeder::class)->run([
            'default_locale'     => $applicationDetails['default_locale'] ?? 'en_US',
            'allowed_locales'    => $applicationDetails['allowed_locales'] ?? ['en_US'],
            'default_currency'   => $applicationDetails['default_currency'] ?? 'USD',
            'allowed_currencies' => $applicationDetails['allowed_currencies'] ?? ['USD'],
        ]);

        $platformModules->store($modules);

        $this->warn('Step: Linking storage directory...');
        $this->call('storage:link', ['--relative' => true]);

        if (config('elasticsearch.enabled') == 'true') {
            $this->warn('Step: Clearing elasticsearch index...');
            $this->call('unopim:elastic:clear');

            $this->warn('Step: Indexing categories to Elasticsearch...');
            $this->call('unopim:category:index');

            $this->warn('Step: Indexing products to Elasticsearch...');
            $this->call('unopim:product:index');
        } else {
            $this->warn('Step: Rendering product template values...');
            $this->call('unopim:product:render-templates');
        }

        $this->warn('Step: Clearing cached bootstrap files...');
        $this->call('optimize:clear');

        /**
         * Resolve the optional-package selection up front, while the console is
         * still interactive. Demo-data seeding runs Artisan::call() internally,
         * which flips the input to non-interactive, so prompting afterwards
         * would silently skip the multiselect.
         */
        $selectedPackages = $this->resolveSelectedPackages();

        if (! $this->option('skip-admin-creation')) {
            $this->warn('Step: Create admin credentials...');
            $this->createAdminCredentials();
        }

        if ($this->option('with-demo-data')) {
            $this->seedSampleProducts();
        }

        $this->installOptionalPackages($selectedPackages);

        $this->markInstalled();

        ComposerEvents::postCreateProject();

        $this->renderCloudHostingBanner();
    }

    /**
     * Ask which platform modules to enable when more than one is installed, else default to `pim`.
     *
     * @return list<string>
     */
    protected function resolvePlatformModules(PlatformModules $platformModules): array
    {
        if (count($platformModules->options()) > 1 && $this->hasInteractiveTerminal()) {
            return array_values(multiselect(
                label: trans('installer::app.installer.console.select-modules'),
                options: $platformModules->options(),
                default: ['pim'],
                required: true,
            ));
        }

        return ['pim'];
    }

    /**
     * Resolve which optional packages to install.
     *
     * Priority: the `--with-packages` option (comma-separated) when provided,
     * otherwise an interactive multiselect prompt. With no option in a
     * non-interactive run nothing is installed — this keeps headless/CI
     * installs (e.g. `--skip-admin-creation`) from blocking on a prompt.
     *
     * @return array<int, string>
     */
    protected function resolveSelectedPackages(): array
    {
        $available = $this->optionalPackages();

        $option = $this->option('with-packages');

        if ($available === []) {
            if ($option !== null && $option !== '') {
                $this->warn('Optional add-on packages are disabled in this release; ignoring --with-packages.');
            }

            return [];
        }

        if ($option !== null && $option !== '') {
            $keys = array_filter(array_map(trim(...), explode(',', $option)));
        } elseif ($this->hasInteractiveTerminal()) {
            $keys = multiselect(
                label: 'Select optional packages to install',
                options: array_map(fn (array $package): string => $package['label'], $available),
                hint: 'Use the space bar to toggle, enter to confirm. Leave empty to skip.',
            );
        } else {
            $keys = [];
        }

        $selected = [];

        foreach ($keys as $key) {
            if (isset($available[$key])) {
                $selected[] = $key;
            } else {
                $this->warn("Skipping unknown package: {$key}");
            }
        }

        return array_values(array_unique($selected));
    }

    /**
     * Drop the tables of the current table prefix, failing the command when the drop is not confirmed.
     *
     * The database is created first: listing the tables queries it, and that runs before `migrate`
     * would get the chance to create a missing database itself.
     */
    protected function dropExistingTables(): void
    {
        $databaseManager = resolve(DatabaseManager::class);

        $databaseManager->createDatabaseIfNotExists();

        if (! $this->confirmDroppingTables($databaseManager->currentPrefixTables(), DB::getTablePrefix())) {
            $this->fail(trans('installer::app.installer.console.drop-aborted'));
        }

        $databaseManager->dropCurrentPrefixTables();
    }

    /**
     * Lists the tables the reinstall drops and lets an interactive user stop it. Without a table prefix
     * every table no other install claims is in the list, unrelated tables of the same database included,
     * so an unattended run then refuses unless --force is passed.
     *
     * @param  array<int, string>  $tables
     */
    protected function confirmDroppingTables(array $tables, string $tablePrefix): bool
    {
        if ($tables === []) {
            return true;
        }

        $this->line(trans('installer::app.installer.console.tables-to-drop', [
            'count'  => count($tables),
            'tables' => implode(', ', $tables),
        ]));

        if ($this->option('force')) {
            return true;
        }

        if ($this->hasInteractiveTerminal()) {
            return confirm(label: trans('installer::app.installer.console.confirm-drop'), default: true);
        }

        if ($tablePrefix === '') {
            $this->error(trans('installer::app.installer.console.force-required'));

            return false;
        }

        return true;
    }

    /**
     * Whether the command is attached to a real interactive terminal.
     *
     * `$this->input->isInteractive()` is unreliable on some CI runners (it can
     * report true with no STDIN attached), so a prompt shown on its basis
     * aborts when reading hits EOF. Checking STDIN for a TTY is order- and
     * runner-independent, so headless installs never block on the prompt.
     */
    protected function hasInteractiveTerminal(): bool
    {
        return $this->input->isInteractive()
            && defined('STDIN')
            && function_exists('stream_isatty')
            && @stream_isatty(STDIN);
    }

    /**
     * Install the selected optional packages.
     *
     * Each package is pulled in with `composer require` and then set up by its
     * own artisan installer, spawned as a fresh process so the newly required
     * service provider is discovered (a same-process call would not see it).
     * A failure for one package is reported with manual instructions and never
     * aborts the core install.
     *
     * @param  array<int, string>  $keys
     */
    protected function installOptionalPackages(array $keys): void
    {
        if ($keys === []) {
            return;
        }

        $artisan = [PHP_BINARY, base_path('artisan')];

        /**
         * The spawned artisan processes inherit this shell's environment, where
         * stray DB_* vars (e.g. a test runner's unopim_test creds) would shadow
         * the .env and break the package's migrations. Pin the child processes
         * to the database connection the installer already resolved.
         */
        $dbEnv = $this->resolvedDatabaseEnv();

        foreach ($keys as $key) {
            $package = $this->optionalPackages()[$key];

            $this->warn("Step: Installing optional package [{$package['label']}]...");

            try {
                $this->runProcess(['composer', 'require', $package['composer']], $dbEnv);

                /**
                 * Clear cached config/providers so the freshly required package
                 * is discovered before — and after its setup is registered —
                 * the install command runs in this fresh process.
                 */
                $this->runProcess([...$artisan, 'optimize:clear'], $dbEnv);

                $this->runProcess([...$artisan, $package['install'], '--no-interaction'], $dbEnv);

                $this->runProcess([...$artisan, 'optimize:clear'], $dbEnv);

                /**
                 * Signal running queue workers to restart so they boot with the
                 * newly installed package's code and jobs instead of the stale
                 * worker image that predates the package.
                 */
                $this->runProcess([...$artisan, 'queue:restart'], $dbEnv);

                $this->info("{$package['label']} installed successfully.");
            } catch (\Throwable $e) {
                $this->error("Failed to install {$package['label']}: {$e->getMessage()}");
                $this->warn('You can install it manually later by running:');
                $this->line("  composer require {$package['composer']}");
                $this->line("  php artisan {$package['install']}");
                $this->line('  php artisan optimize:clear');
                $this->line('  php artisan queue:restart');
            }
        }
    }

    /**
     * Build the database environment the spawned processes must use, taken from
     * the connection the installer already resolved (config), so they never
     * fall back to stray DB_* vars present in the parent shell.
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

    /**
     * Run a shell command from the project root and stream its output.
     *
     * @param  array<int, string>  $command
     * @param  array<string, string>  $env  Environment overrides merged onto the inherited shell env.
     *
     * @throws ProcessFailedException
     */
    protected function runProcess(array $command, array $env = []): void
    {
        $process = new Process($command, base_path(), $env ?: null);

        $process->setTimeout(null);

        $process->run(function ($type, string|iterable $buffer): void {
            $this->output->write($buffer);
        });

        throw_unless($process->isSuccessful(), ProcessFailedException::class, $process);
    }

    /**
     * Print the UnoPim cloud hosting promotional banner.
     */
    protected function renderCloudHostingBanner(): void
    {
        $url = 'https://unopim.com/cloud-hosting/';

        $width = 72;

        /**
         * Render one full-width line as a solid colored block so the banner
         * stands out from the surrounding monochrome install log. Padding is
         * measured with mb_strlen so multibyte glyphs stay aligned.
         */
        $row = function (string $text, string $style) use ($width): void {
            $body = '  '.$text.str_repeat(' ', max(1, $width - 2 - mb_strlen($text)));

            $this->line('  <'.$style.'>'.$body.'</>');
        };

        $base = 'bg=blue;fg=white';

        $this->newLine();
        $row('', $base);
        $row('★  UNOPIM CLOUD HOSTING', 'bg=blue;fg=bright-yellow;options=bold');
        $row('', $base);
        $row('Skip the server setup — run UnoPim on fast, secure,', $base);
        $row('cost-effective managed hosting that scales on demand.', $base);
        $row('Launch in minutes, without the infrastructure overhead.', $base);
        $row('', $base);
        $row('→  '.$url, 'bg=blue;fg=bright-cyan;options=bold');
        $row('', $base);
        $this->newLine();
    }

    /**
     * Write the completion marker that seals the installer.
     *
     * Once `storage/installed` exists, the `CanInstall` middleware redirects
     * every `/install` request and the installer controller's guard blocks the
     * api endpoints. Guarded so the marker is written — and `unopim.installed`
     * dispatched — exactly once, no matter which install steps ran.
     */
    protected function markInstalled(): void
    {
        resolve(DatabaseManager::class)->markInstalled();

        if (file_exists(storage_path('installed'))) {
            return;
        }

        File::put(storage_path('installed'), 'UnoPim installation completed successfully');

        Event::dispatch('unopim.installed');
    }

    /**
     *  Checking .env file and if not found then create .env file.
     */
    protected function checkForEnvFile(): ?array
    {
        if (! file_exists(base_path('.env'))) {
            $this->info('Creating the environment configuration file.');

            File::copy('.env.example', '.env');
        } else {
            $this->info('Great! your environment configuration file already exists.');
        }

        return $this->createEnvFile();
    }

    /**
     * Create a new .env file. Afterwards, request environment configuration details and set them
     * in the .env file to facilitate the migration to our database.
     */
    protected function createEnvFile(): ?array
    {
        try {
            $applicationDetails = $this->askForApplicationDetails();

            $this->askForDatabaseDetails();

            $this->askForElasticSearchDetails();

            return $applicationDetails;
        } catch (\Exception) {
            $this->error('Error in creating .env file, please create it manually and then run `php artisan migrate` again.');
        }

        return null;
    }

    /**
     * Ask for application details.
     */
    protected function askForApplicationDetails(): array
    {
        $this->updateEnvVariable(
            'APP_NAME',
            'Please provide the name of the application',
            static::envDefault('APP_NAME', 'UnoPim')
        );

        $this->updateEnvVariable(
            'APP_URL',
            'Please provide the application URL',
            static::envDefault('APP_URL', 'http://localhost:8000')
        );

        $this->envUpdate(
            'APP_TIMEZONE',
            date_default_timezone_get()
        );

        $this->info('Your Default Timezone is '.date_default_timezone_get());

        $defaultLocale = $this->updateEnvChoice(
            'APP_LOCALE',
            'Please select the default application locale',
            $this->locales
        );

        $defaultCurrency = $this->updateEnvChoice(
            'APP_CURRENCY',
            'Please select the default currency',
            $this->currencies
        );

        $allowedLocales = $this->allowedChoice(
            'Please choose the allowed locales for your channels',
            $this->locales
        );

        $allowedCurrencies = $this->allowedChoice(
            'Please choose the allowed currencies for your channels',
            $this->currencies
        );

        $allowedLocales = array_values(array_unique(array_merge(
            [$defaultLocale],
            array_keys($allowedLocales)
        )));

        $allowedCurrencies = array_values(array_unique(array_merge(
            [$defaultCurrency ?? 'USD'],
            array_keys($allowedCurrencies)
        )));

        return [
            'default_locale'     => $defaultLocale,
            'allowed_locales'    => $allowedLocales,
            'default_currency'   => $defaultCurrency,
            'allowed_currencies' => $allowedCurrencies,
        ];
    }

    /**
     * Add the database credentials to the .env file.
     */
    protected function askForDatabaseDetails(): void
    {
        $databaseDetails = [
            'DB_CONNECTION' => select(
                'Please select the database connection',
                static::DATABASE_DRIVERS,
                default: in_array(static::envDefault('DB_CONNECTION'), static::DATABASE_DRIVERS, true)
                    ? static::envDefault('DB_CONNECTION')
                    : 'mysql'
            ),

            'DB_HOST'       => text(
                label: 'Please enter the database host',
                default: static::envDefault('DB_HOST', '127.0.0.1'),
                required: true,
                validate: fn (string $value): ?string => preg_match('/\s/', trim($value))
                    ? 'The database host cannot contain whitespace.'
                    : null,
                transform: trim(...),
            ),

            'DB_PORT'       => text(
                label: 'Please enter the database port',
                default: static::envDefault('DB_PORT', '3306'),
                required: true,
                validate: fn (string $value): ?string => ctype_digit(trim($value))
                    ? null
                    : 'The database port must be numeric.',
                transform: trim(...),
            ),

            'DB_DATABASE' => text(
                label: 'Please enter the database name',
                default: static::envDefault('DB_DATABASE'),
                required: true,
                validate: function (string $value): ?string {
                    $trimmed = trim($value);

                    return match (true) {
                        $trimmed === ''                                 => 'The database name is required.',
                        (bool) preg_match('/[^A-Za-z0-9_]/', $trimmed)  => 'The database name can only contain letters, numbers, and underscores. Characters like dots, dashes, and spaces are not allowed because they break SQL identifier quoting.',
                        default                                         => null,
                    };
                },
                transform: trim(...),
            ),

            'DB_PREFIX' => text(
                label: 'Please enter the database prefix',
                default: static::envDefault('DB_PREFIX'),
                validate: function (string $value): ?string {
                    $trimmed = trim($value);

                    return match (true) {
                        (bool) preg_match('/\s/', $trimmed)             => 'The database prefix cannot contain spaces.',
                        strlen($trimmed) > 4                            => 'The database prefix should not exceed 4 characters.',
                        (bool) preg_match('/[^a-zA-Z0-9_]/', $trimmed)  => 'The database prefix can only contain letters, numbers, and underscores.',
                        default                                         => null,
                    };
                },
                hint: 'or press enter to continue (leave empty to clear)',
                transform: trim(...)
            ),

            'DB_USERNAME' => text(
                label: 'Please enter your database username',
                default: static::envDefault('DB_USERNAME'),
                required: true,
                validate: fn (string $value): ?string => preg_match('/\s/', trim($value))
                    ? 'The database username cannot contain whitespace.'
                    : null,
                transform: trim(...),
            ),

            'DB_PASSWORD' => password(
                label: 'Please enter your database password',
                required: true
            ),
        ];

        foreach (['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_PREFIX', 'DB_USERNAME'] as $trimKey) {
            $databaseDetails[$trimKey] = trim($databaseDetails[$trimKey] ?? '');
        }

        if (
            $databaseDetails['DB_DATABASE'] === ''
            || $databaseDetails['DB_USERNAME'] === ''
            || $databaseDetails['DB_PASSWORD'] === ''
        ) {
            $this->error('Please enter the database credentials.');

            return;
        }

        foreach ($databaseDetails as $key => $value) {
            if ($value || $key === 'DB_PREFIX') {
                $this->envUpdate($key, $value);
            }
        }
    }

    /**
     * Add the Elasticsearch credentials to the .env file.
     */
    protected function askForElasticSearchDetails()
    {
        $isElasticEnabled = select(
            label: 'Do you want to enable Elasticsearch?',
            options: ['yes', 'no'],
            default: static::envDefault('ELASTICSEARCH_ENABLED', 'false')
        ) === 'yes';

        if (! $isElasticEnabled) {
            $this->envUpdate('ELASTICSEARCH_ENABLED', 'false');

            return;
        }

        $this->envUpdate('ELASTICSEARCH_ENABLED', 'true');

        $connectionType = select(
            label: 'Please select the Elasticsearch connection',
            options: ['default', 'api', 'cloud'],
            default: static::envDefault('ELASTICSEARCH_CONNECTION', 'default')
        );

        $this->envUpdate('ELASTICSEARCH_CONNECTION', $connectionType);

        if ($connectionType === 'cloud') {
            $cloudId = text(
                label: 'Please enter your Elasticsearch Cloud ID',
                default: static::envDefault('ELASTICSEARCH_CLOUD_ID'),
                transform: trim(...),
            );
            $this->envUpdate('ELASTICSEARCH_CLOUD_ID', $cloudId);
        } else {
            $host = text(
                label: 'Please enter the Elasticsearch host',
                default: static::envDefault('ELASTICSEARCH_HOST', '127.0.0.1:9200'),
                transform: trim(...),
            );
            $this->envUpdate('ELASTICSEARCH_HOST', $host);

            $user = text(
                label: 'Please enter the Elasticsearch user',
                default: static::envDefault('ELASTICSEARCH_USER'),
                transform: trim(...),
            );
            $this->envUpdate('ELASTICSEARCH_USER', $user);

            $password = password(
                label: 'Please enter the Elasticsearch password'
            );
            $this->envUpdate('ELASTICSEARCH_PASS', $password);

            if ($connectionType === 'api') {
                $apiKey = text(
                    label: 'Please enter the Elasticsearch API key',
                    default: static::envDefault('ELASTICSEARCH_API_KEY'),
                    transform: trim(...),
                );
                $this->envUpdate('ELASTICSEARCH_API_KEY', $apiKey);
            }
        }

        $indexPrefix = text(
            label: 'Please enter your Elasticsearch Index Prefix',
            default: static::envDefault('ELASTICSEARCH_INDEX_PREFIX'),
            transform: trim(...),
        );

        $this->envUpdate('ELASTICSEARCH_INDEX_PREFIX', $indexPrefix);
    }

    /**
     * Run a value through the installer's shared admin credential rules and
     * return the first error message, or null when the value is valid.
     *
     * @param  array<int, mixed>  $rules
     */
    protected function firstCredentialError(string $field, string $value, array $rules): ?string
    {
        $validator = Validator::make([$field => $value], [$field => $rules]);

        return $validator->fails() ? $validator->errors()->first() : null;
    }

    /**
     * Create a admin credentials.
     *
     * @return mixed
     */
    protected function createAdminCredentials()
    {
        $adminName = text(
            label: 'Set the Name for Administrator',
            default  : 'Example',
            required: true,
            validate: fn (string $value): ?string => $this->firstCredentialError('admin', trim($value), AdminCredentialsRequest::nameRules()),
            transform: trim(...),
        );

        $adminEmail = text(
            label: 'Provide Email of Administrator',
            default  : 'admin@example.com',
            validate: fn (string $value): ?string => $this->firstCredentialError('email', trim($value), AdminCredentialsRequest::emailRules()),
            transform: trim(...),
        );

        $adminPassword = password(
            label: 'Input a Password for Administrator',
            required: true,
            validate: fn (string $value): ?string => $this->firstCredentialError('password', $value, AdminCredentialsRequest::passwordRules()),
            hint: 'Minimum '.AdminCredentialsRequest::passwordMin().' characters',
        );

        $password = password_hash($adminPassword, PASSWORD_BCRYPT, ['cost' => 10]);

        try {
            DB::table('admins')->updateOrInsert(
                ['id' => 1],
                [
                    'name'     => $adminName,
                    'email'    => $adminEmail,
                    'password' => $password,
                    'role_id'  => 1,
                    'status'   => 1,
                    'timezone' => config('app.timezone') ?: 'UTC',
                ]
            );

            resolve(BaselineHistory::class)->recordMissing([AdminProxy::class]);

            /**
             * Skip the prompt when --with-demo-data was passed (handle() seeds
             * once) or when running non-interactively, so a scripted install
             * never blocks here or double-seeds.
             */
            if (
                ! $this->option('with-demo-data')
                && $this->hasInteractiveTerminal()
                && select(
                    label: 'Do you want sample products?',
                    options: ['yes', 'no'],
                    default: 'no'
                ) === 'yes'
            ) {
                $this->seedSampleProducts();
            }

            $filePath = storage_path('installed');

            File::put($filePath, 'UnoPim installation completed successfully');

            $this->info('-----------------------------');
            $this->info('Great job, you\'ve done it!');
            $this->info('Congratulations! The installation has successfully completed and UnoPim is ready for use.');
            $this->info('Please navigate to: '.static::envDefault('APP_URL').'/admin'.' and use the following credentials for authentication:');
            $this->info('Email: '.$adminEmail);
            $this->info('Password was securely set for the admin user.');
            $this->info('Cheers!');

            Event::dispatch('unopim.installed');
        } catch (\Exception $e) {
            $this->error($e->getMessage());
        }
    }

    protected function seedSampleProducts(): void
    {
        $result = resolve(DemoDataInstaller::class)
            ->seed(fn (string $message) => $this->warn('Step: '.$message));

        if ($result['success']) {
            $this->info('Sample products seeded successfully.');
        } else {
            $this->error("Failed to seed sample products: {$result['error']}");
        }
    }

    /**
     * Loaded Env variables for config files.
     */
    protected function loadEnvConfigAtRuntime(): void
    {
        $this->warn('Loading configs...');

        /**
         * Setting application environment.
         */
        app()['env'] = static::getEnvAtRuntime('APP_ENV');

        /**
         * Setting application configuration.
         */
        config([
            'app.env'      => static::getEnvAtRuntime('APP_ENV'),
            'app.name'     => static::getEnvAtRuntime('APP_NAME'),
            'app.url'      => static::getEnvAtRuntime('APP_URL'),
            'app.timezone' => static::getEnvAtRuntime('APP_TIMEZONE'),
            'app.locale'   => static::getEnvAtRuntime('APP_LOCALE'),
            'app.currency' => static::getEnvAtRuntime('APP_CURRENCY'),
        ]);

        /**
         * Setting database configurations.
         */
        $databaseConnection = static::getEnvAtRuntime('DB_CONNECTION');

        $previousDefault = config('database.default');

        config([
            'database.default'                                    => $databaseConnection,
            "database.connections.{$databaseConnection}.host"     => static::getEnvAtRuntime('DB_HOST'),
            "database.connections.{$databaseConnection}.port"     => static::getEnvAtRuntime('DB_PORT'),
            "database.connections.{$databaseConnection}.database" => static::getEnvAtRuntime('DB_DATABASE'),
            "database.connections.{$databaseConnection}.username" => static::getEnvAtRuntime('DB_USERNAME'),
            "database.connections.{$databaseConnection}.password" => static::getEnvAtRuntime('DB_PASSWORD'),
            "database.connections.{$databaseConnection}.prefix"   => static::getEnvAtRuntime('DB_PREFIX'),
        ]);

        DB::setDefaultConnection($databaseConnection);

        if ($previousDefault && $previousDefault !== $databaseConnection) {
            DB::purge($previousDefault);
        }

        DB::purge($databaseConnection);

        /**
         * Setting elasticsearch configurations.
         */
        $elasticsearchPrefix = preg_replace('/\s+/', '', (string) (static::getEnvAtRuntime('ELASTICSEARCH_INDEX_PREFIX') ?: static::getEnvAtRuntime('APP_NAME')));

        config([
            'elasticsearch.connection'                => static::getEnvAtRuntime('ELASTICSEARCH_CONNECTION'),
            'elasticsearch.enabled'                   => static::getEnvAtRuntime('ELASTICSEARCH_ENABLED'),
            'elasticsearch.prefix'                    => $elasticsearchPrefix,
            'elasticsearch.connections.default.hosts' => [static::getEnvAtRuntime('ELASTICSEARCH_HOST')],
            'elasticsearch.connections.default.user'  => static::getEnvAtRuntime('ELASTICSEARCH_USER'),
            'elasticsearch.connections.default.pass'  => static::getEnvAtRuntime('ELASTICSEARCH_PASS'),
            'elasticsearch.connections.api.hosts'     => [static::getEnvAtRuntime('ELASTICSEARCH_HOST')],
            'elasticsearch.connections.api.key'       => static::getEnvAtRuntime('ELASTICSEARCH_API_KEY'),
            'elasticsearch.connections.cloud.api_key' => static::getEnvAtRuntime('ELASTICSEARCH_API_KEY'),
            'elasticsearch.connections.cloud.id'      => static::getEnvAtRuntime('ELASTICSEARCH_CLOUD_ID'),
            'elasticsearch.connections.cloud.user'    => static::getEnvAtRuntime('ELASTICSEARCH_USER'),
            'elasticsearch.connections.cloud.pass'    => static::getEnvAtRuntime('ELASTICSEARCH_PASS'),
        ]);

        $this->info('Configuration loaded...');
    }

    /**
     * Method for asking the details of .env files
     */
    protected function updateEnvVariable(string $key, string $question, string $defaultValue): void
    {
        $input = text(
            label: $question,
            default: $defaultValue,
            required: true,
            transform: trim(...),
        );

        $this->envUpdate($key, $input === '' ? $defaultValue : $input);
    }

    /**
     * Method for asking choice based on the list of options.
     *
     * @return string
     */
    protected function updateEnvChoice(string $key, string $question, array $choices)
    {
        $default = $this->getEnvChoiceDefault($key, $choices);

        $choice = new PreselectedSearchValue(
            label: $question,
            options: fn (string $value): array => $this->filterChoices($choices, $value),
            placeholder: 'Type to search...',
            scroll: 10,
            hint: $default !== null
                ? 'Press Enter to keep the current value, or Backspace to clear it and search.'
                : '',
            defaultValue: $default,
        )->prompt();

        $this->envUpdate($key, $choice);

        return $choice;
    }

    /**
     * Get the current `.env` value to pre-select, or null when it is missing or
     * no longer one of the available options.
     */
    protected function getEnvChoiceDefault(string $key, array $choices): ?string
    {
        $current = static::getEnvAtRuntime($key);

        if (! is_string($current) || $current === '') {
            return null;
        }

        $current = trim($current, "\"'");

        return array_key_exists($current, $choices) ? $current : null;
    }

    /**
     * Function for getting allowed choices based on the list of options.
     *
     * @return mixed[]
     */
    protected function allowedChoice(string $question, array $choices): array
    {
        $selectedKeys = multisearch(
            label: $question,
            options: fn (string $value): array => $this->filterChoices($choices, $value),
            placeholder: 'Type to search...',
            scroll: 10,
            hint: 'Use the space bar to select options.',
        );

        $selectedChoices = [];

        foreach ($selectedKeys as $selectedKey) {
            if (isset($choices[$selectedKey])) {
                $selectedChoices[$selectedKey] = $choices[$selectedKey];
            }
        }

        return $selectedChoices;
    }

    /**
     * Filter the given choices by the user's search query.
     *
     * Matches against both the option key (e.g. "en_US", "USD") and the
     * human-readable label (e.g. "English (United States)", "US Dollar").
     */
    protected function filterChoices(array $choices, string $value): array
    {
        $value = strtolower(trim($value));

        if ($value === '') {
            return $choices;
        }

        return array_filter(
            $choices,
            fn (string $label, string $key): bool => str_contains(strtolower($label), $value)
                || str_contains(strtolower($key), $value),
            ARRAY_FILTER_USE_BOTH
        );
    }

    /**
     * Update the .env values.
     */
    protected function envUpdate(string $key, string $value): void
    {
        $data = file_get_contents(base_path('.env'));

        // Check if $value contains spaces, and if so, add double quotes
        if (preg_match('/\s/', $value)) {
            $value = '"'.$value.'"';
        }

        $data = preg_replace("/{$key}=(.*)/", "{$key}={$value}", $data);

        file_put_contents(base_path('.env'), $data);
    }

    /**
     * Prompt default read from the `.env` file on disk, so values written
     * earlier in the run (or shipped in the skeleton .env) pre-fill prompts.
     */
    protected static function envDefault(string $key, string $fallback = ''): string
    {
        $value = static::getEnvAtRuntime($key);

        return $value === false || $value === '' ? $fallback : $value;
    }

    /**
     * Check key in `.env` file because it will help to find values at runtime.
     */
    protected static function getEnvAtRuntime(string $key): string|bool
    {
        if ($data = file(base_path('.env'))) {
            return static::parseEnvValue($data, $key);
        }

        return false;
    }

    /**
     * Resolve a key from raw `.env` lines, unquoting values and keeping inner spaces.
     *
     * @param  array<int, string>  $lines
     */
    protected static function parseEnvValue(array $lines, string $key): string|bool
    {
        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#') || ! str_contains($line, '=')) {
                continue;
            }

            [$name, $value] = explode('=', $line, 2);

            if (trim($name) !== $key) {
                continue;
            }

            $value = trim($value);

            if (preg_match('/^(["\'])(.*?)\1\s*(?:#.*)?$/', $value, $matches)) {
                return $matches[2];
            }

            return trim((string) preg_replace('/\s+#.*$/', '', $value));
        }

        return false;
    }
}
