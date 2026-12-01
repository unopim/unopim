<?php

use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Webkul\Admin\Tests\AdminTestCase;
use Webkul\AdminApi\Tests\ApiTestCase;
use Webkul\AiAgent\Chat\ChatContext;
use Webkul\Attribute\Tests\AttributeTestCase;
use Webkul\Category\Models\Category;
use Webkul\Category\Tests\CategoryTestCase;
use Webkul\Completeness\Tests\CompletenessTestCase;
use Webkul\Core\Models\Channel;
use Webkul\Core\Models\Currency;
use Webkul\Core\Models\Locale;
use Webkul\Core\Repositories\ChannelRepository;
use Webkul\Core\Tests\CoreTestCase;
use Webkul\DataGrid\Tests\DataGridTestCase;
use Webkul\Installer\Tests\UserCreateCommandTestCase;
use Webkul\MagicAI\Models\MagicAIPlatform;
use Webkul\Measurement\Tests\MeasurementTestCase;
use Webkul\Product\Models\Product;
use Webkul\Product\Tests\ProductTestCase;
use Webkul\ProductPassport\Tests\ProductPassportTestCase;
use Webkul\Publication\Tests\PublicationTestCase;
use Webkul\Resource\Tests\ResourceTestCase;
use Webkul\User\Models\Admin;
use Webkul\User\Models\Role;
use Webkul\User\Tests\UserTestCase;

ini_set('memory_limit', getenv('PEST_MEMORY_LIMIT') ?: '1024M');

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "uses()" function to bind a different classes or traits.
|
*/

uses(CoreTestCase::class)->in('../packages/Webkul/Core/tests');
uses(AdminTestCase::class)->in('../packages/Webkul/Admin/tests');
uses(ApiTestCase::class)->in('../packages/Webkul/AdminApi/tests');
uses(UserTestCase::class)->in('../packages/Webkul/User/tests');
uses(DataGridTestCase::class)->in('../packages/Webkul/DataGrid/tests');
uses(UserCreateCommandTestCase::class)->in('../packages/Webkul/Installer/tests');
uses(CoreTestCase::class)->in('../packages/Webkul/ElasticSearch/tests');
uses(AdminTestCase::class)->in('../packages/Webkul/DataTransfer/tests');
uses(CompletenessTestCase::class)->in('../packages/Webkul/Completeness/tests');
uses(ProductTestCase::class)->in('../packages/Webkul/Product/tests');
uses(AttributeTestCase::class)->in('../packages/Webkul/Attribute/tests');
uses(CategoryTestCase::class)->in('../packages/Webkul/Category/tests');
uses(MeasurementTestCase::class)->in('../packages/Webkul/Measurement/tests');
uses(CoreTestCase::class)->in('../packages/Webkul/AiAgent/tests');
uses(AdminTestCase::class)->in('../packages/Webkul/MagicAI/tests');
uses(CoreTestCase::class)->in('../packages/Webkul/Webhook/tests');
uses(AdminTestCase::class)->in('../packages/Webkul/AppUrlGuard/tests');
uses(AdminTestCase::class)->in('../packages/Webkul/SmartImport/tests');
uses(ResourceTestCase::class)->in('../packages/Webkul/Resource/tests/Feature');
uses(PublicationTestCase::class)->in('../packages/Webkul/Publication/tests');
uses(ProductPassportTestCase::class)->in('../packages/Webkul/ProductPassport/tests');

/*
|--------------------------------------------------------------------------
| Test Impact Analysis
|--------------------------------------------------------------------------
|
| Coverage edges only capture executed PHP, so assets that are compiled or read at runtime
| (Blade views, language files, JS) would otherwise look untouched to TIA. Map each package's
| non-PHP sources back to its own test directory, and treat schema changes as global.
|
*/

$packageTestPaths = array_map(
    fn (string $path): string => 'packages/Webkul/'.basename(dirname($path)).'/tests',
    glob(dirname(__DIR__).'/packages/Webkul/*/tests', GLOB_ONLYDIR) ?: [],
);

pest()->tia()->baselined();

foreach ($packageTestPaths as $testPath) {
    $package = dirname($testPath);

    pest()->tia()->watch([
        $package.'/src/Resources/views/**'  => $testPath,
        $package.'/src/Resources/lang/**'   => $testPath,
        $package.'/src/Resources/assets/**' => $testPath,
        $package.'/src/Config/**'           => $testPath,
    ]);

    // Only `database/migrations` is classified as schema by the engine itself, so package
    // migrations need the mapping; AiAgent keeps its own at the package root.
    pest()->tia()->watch([
        'packages/Webkul/*/src/Database/Migrations/**' => $testPath,
        'packages/Webkul/*/Database/Migration/**'      => $testPath,
        'database/seeders/**'                          => $testPath,
    ]);
}

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Create a factory product whose values reference the given catalog codes.
 *
 * @param  array<string, mixed>  $values
 */
function productReferencingCatalogValues(array $values): Product
{
    $product = Product::factory()->create();

    $values['common']['sku'] = $product->sku;

    $product->values = $values;
    DB::table($product->getTable())
        ->where('id', $product->id)
        ->update(['values' => json_encode($values, JSON_THROW_ON_ERROR)]);

    return $product;
}

/**
 * Seed the family's required attribute values on a factory product.
 *
 * A save is checked against every required attribute of the family, not only the ones the request
 * carried, so a bare factory product cannot be updated with a partial payload until these exist.
 */
function seedRequiredProductValues(Product $product): Product
{
    $scoped = Channel::with(['locales', 'currencies'])->get()->mapWithKeys(fn ($channel) => [
        $channel->code => $channel->locales->pluck('code')->mapWithKeys(fn ($locale) => [
            $locale => [
                'name'              => 'Test Product '.$product->sku,
                'short_description' => 'Short description',
                'description'       => 'Description',
                'price'             => $channel->currencies->pluck('code')
                    ->mapWithKeys(fn ($code) => [$code => '100'])
                    ->all(),
            ],
        ])->all(),
    ])->all();

    $product->values = array_replace_recursive([
        'common' => [
            'sku'     => $product->sku,
            'url_key' => Str::slug($product->sku),
            'weight'  => '1',
        ],
        'channel_locale_specific' => $scoped,
    ], $product->values ?? []);

    $product->save();

    return $product;
}

/**
 * Create a channel through the repository, carrying the given number of
 * locales. Goes through `ChannelRepository` rather than `Channel::factory()`
 * so the repository-level cache `core()->getAllChannels()` reads from is
 * actually busted, the way it would be for a channel created in production.
 */
function channelWithLocales(string $code, int $localeCount = 1): Channel
{
    $locales = Locale::query()->orderBy('id')->limit($localeCount)->get();

    $channel = app(ChannelRepository::class)->create([
        'code'             => $code,
        'root_category_id' => Category::whereIsRoot()->first()->id,
        'locales'          => $locales->pluck('id')->all(),
        'currencies'       => Currency::where('status', 1)->limit(1)->pluck('id')->all(),
    ]);

    return $channel->load('locales');
}

function submitMultipartForm(string $uri, string $method, array $parameters, array $files = [])
{
    if ($method !== 'POST') {
        $parameters += ['_method' => $method];
    }

    $symfonyRequest = SymfonyRequest::create($uri, 'POST', $parameters, [], $files);

    $kernel = app(HttpKernel::class);

    $request = Request::createFromBase($symfonyRequest);

    $response = $kernel->handle($request);

    $kernel->terminate($request, $response);

    return $response;
}

/**
 * Build an AI agent chat context for an admin whose custom role holds only the given permissions.
 *
 * @param  array<int, string>  $permissions
 */
function aiAgentToolContext(array $permissions): ChatContext
{
    $role = Role::factory()->create([
        'permission_type' => 'custom',
        'permissions'     => $permissions,
    ]);

    return new ChatContext(
        message: 'Run the tool',
        history: [],
        productId: null,
        productSku: null,
        productName: null,
        locale: 'en_US',
        channel: 'default',
        platform: new MagicAIPlatform(['provider' => 'openai', 'models' => 'gpt-4o']),
        model: 'gpt-4o',
        uploadedImagePaths: [],
        uploadedFilePaths: [],
        currentPage: null,
        user: Admin::factory()->create(['role_id' => $role->id]),
    );
}

/**
 * Keep pull request runs reproducible without changing the process-wide RNG.
 *
 * @return array{int, Randomizer}
 */
function fuzzGenerator(): array
{
    $seed = (int) (getenv('FUZZ_SEED') ?: 1096);

    return [$seed, new Randomizer(new Mt19937($seed))];
}

/**
 * Copy an AI agent chat context into one admin message of a conversation, keeping its admin.
 */
function aiAgentToolTurn(ChatContext $context, string $message, ?string $requestId, string $conversationId = 'tool-turn-conversation'): ChatContext
{
    return new ChatContext(
        message: $message,
        history: $context->history,
        productId: $context->productId,
        productSku: $context->productSku,
        productName: $context->productName,
        locale: $context->locale,
        channel: $context->channel,
        platform: $context->platform,
        model: $context->model,
        currentPage: $context->currentPage,
        user: $context->user,
        conversationId: $conversationId,
        requestId: $requestId,
    );
}
