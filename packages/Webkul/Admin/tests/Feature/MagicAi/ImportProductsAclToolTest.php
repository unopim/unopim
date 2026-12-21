<?php

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Tools\Request;
use Webkul\AiAgent\Chat\ChatContext;
use Webkul\AiAgent\Chat\Tools\ExportProducts;
use Webkul\AiAgent\Chat\Tools\ImportProducts;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Core\Models\Channel;
use Webkul\Core\Models\Currency;
use Webkul\DataTransfer\Jobs\Import\ImportTrackBatch;
use Webkul\DataTransfer\Models\JobTrack;
use Webkul\MagicAI\Models\MagicAIPlatform;
use Webkul\Product\Models\Product;

beforeEach(function () {
    $this->tempImportFiles = [];

    AttributeFamily::query()->first()
        ?? AttributeFamily::factory()->withMinimalAttributesForProductTypes()->create([
            'code' => 'default',
        ]);
});

afterEach(function () {
    foreach ($this->tempImportFiles as $file) {
        if (is_string($file) && file_exists($file)) {
            @unlink($file);
        }
    }
});

it('denies AI import when the user lacks import execute permission', function () {
    $admin = $this->loginWithPermissions('custom', ['catalog', 'catalog.products', 'catalog.products.create']);
    $context = buildAiImportChatContext($admin);

    $result = decodeToolResult(app(ImportProducts::class)->register($context)->handle(new Request([])));

    expect($result['error'])->toContain('data_transfer.imports.execute');
});

it('denies AI import when the user has import execute permission but no product create or edit access', function () {
    $admin = $this->loginWithPermissions('custom', ['data_transfer', 'data_transfer.imports.execute']);
    $context = buildAiImportChatContext($admin);

    $result = decodeToolResult(app(ImportProducts::class)->register($context)->handle(new Request([])));

    expect($result['error'])->toContain('catalog.products.create or catalog.products.edit');
});

it('queues eligible rows through the core import pipeline when the user has execute and create permission', function () {
    Bus::fake();

    $admin = $this->loginWithPermissions('custom', [
        'data_transfer',
        'data_transfer.imports.execute',
        'catalog',
        'catalog.products',
        'catalog.products.create',
    ]);

    $filePath = createTempImportFile($this, [
        ['sku', 'name'],
        ['AI-NEW-100', 'AI Imported Product'],
    ]);

    $context = buildAiImportChatContext($admin, $filePath);
    $result = decodeToolResult(app(ImportProducts::class)->register($context)->handle(new Request([])));

    expect(data_get($result, 'result.queued_rows'))->toBe(1)
        ->and(data_get($result, 'result.skipped'))->toBe(0)
        ->and(data_get($result, 'result.tracker_id'))->not->toBeNull();

    Bus::assertDispatched(ImportTrackBatch::class);
});

it('skips existing products a user cannot edit and queues only the eligible new rows', function () {
    Bus::fake();

    Product::factory()->simple()->withInitialValues()->create([
        'sku'    => 'AI-EXISTING-100',
        'status' => 0,
    ]);

    $admin = $this->loginWithPermissions('custom', [
        'data_transfer',
        'data_transfer.imports.execute',
        'catalog',
        'catalog.products',
        'catalog.products.create',
    ]);

    $filePath = createTempImportFile($this, [
        ['sku', 'status'],
        ['AI-EXISTING-100', 'active'],
        ['AI-NEW-101', 'active'],
    ]);

    $context = buildAiImportChatContext($admin, $filePath);
    $result = decodeToolResult(app(ImportProducts::class)->register($context)->handle(new Request([])));

    expect(data_get($result, 'result.queued_rows'))->toBe(1)
        ->and(data_get($result, 'result.skipped'))->toBe(1)
        ->and(data_get($result, 'result.errors.0'))->toContain('catalog.products.edit');

    Bus::assertDispatched(ImportTrackBatch::class);

    // The existing product is filtered out, not modified, and the eligible
    // new row is queued rather than created inline.
    expect((int) Product::query()->where('sku', 'AI-EXISTING-100')->value('status'))->toBe(0)
        ->and(Product::query()->where('sku', 'AI-NEW-101')->exists())->toBeFalse();
});

it('exports products to a file downloadable from the chat and the job tracker', function (): void {
    Storage::fake('private');

    Product::factory()->simple()->withInitialValues()->create(['sku' => 'AGENTIC-EXPORT-1']);

    $admin = $this->loginWithPermissions('custom', ['data_transfer', 'data_transfer.export', 'data_transfer.export.execute', 'data_transfer.job_tracker']);

    $result = decodeToolResult(app(ExportProducts::class)->register(buildAiImportChatContext($admin))
        ->handle(new Request(['skus' => 'AGENTIC-EXPORT-1', 'status' => 'active'])));

    $trackerId = data_get($result, 'result.tracker_id');

    expect($result)->not->toHaveKey('error')
        ->and(data_get($result, 'result.exported'))->toBe(1)
        ->and(JobTrack::find($trackerId)->state)->toBe('completed');

    foreach ([$result['download_url'], route('admin.settings.data_transfer.tracker.download', $trackerId)] as $url) {
        expect($this->get($url)->assertOk()->streamedContent())->toContain('AGENTIC-EXPORT-1');
    }
});

it('imports products from an uploaded csv into the catalog', function (array $rows, array $prices): void {
    Storage::fake('private');

    $channel = Channel::query()->where('code', 'default')->firstOrFail();
    $euro = Currency::query()->firstOrCreate(['code' => 'EUR']);
    $euro->forceFill(['status' => 1])->save();
    $channel->currencies()->syncWithoutDetaching([$euro->id]);

    Currency::query()->firstOrCreate(['code' => 'XTS'])->forceFill(['status' => 1])->save();

    $admin = $this->loginWithPermissions('custom', [
        'data_transfer',
        'data_transfer.imports.execute',
        'catalog',
        'catalog.products',
        'catalog.products.create',
        'catalog.products.edit',
    ]);

    $filePath = createTempImportFile($this, $rows);

    $result = decodeToolResult(app(ImportProducts::class)->register(buildAiImportChatContext($admin, $filePath))->handle(new Request([])));

    expect($result)->not->toHaveKey('error')
        ->and(data_get($result, 'result.queued_rows'))->toBe(1)
        ->and(data_get($result, 'result.ignored_columns'))->toBe(['unknown_column'])
        ->and(JobTrack::find(data_get($result, 'result.tracker_id'))->state)->toBe('completed');

    $product = Product::query()->where('sku', 'AGENTIC-IMPORT-1')->first();

    expect($product)->not->toBeNull()
        ->and(data_get($product->values, 'channel_locale_specific.default.en_US.price'))->toMatchArray($prices);
})->with([
    'plain columns' => [
        [
            ['sku', 'name', 'description', 'short_description', 'price', 'unknown_column', 'status'],
            ['AGENTIC-IMPORT-1', 'Agentic', 'Desc', 'Short', '12.5', 'x', 'active'],
        ],
        ['USD' => '12.5', 'EUR' => '12.5'],
    ],
    'core price columns' => [
        [
            ['sku', 'type', 'channel', 'locale', 'status', 'name', 'description', 'short_description', 'price (USD)', 'price (EUR)', 'unknown_column'],
            ['AGENTIC-IMPORT-1', 'simple', 'default', 'en_US', 'true', 'Agentic', 'Desc', 'Short', '12.5', '11', 'x'],
        ],
        ['USD' => '12.5', 'EUR' => '11'],
    ],
]);

it('imports prices when another channel uses a different currency', function (array $rows, array $prices): void {
    Storage::fake('private');

    $euro = Currency::query()->firstOrCreate(['code' => 'EUR']);
    $euro->forceFill(['status' => 1])->save();

    $channel = Channel::query()->where('code', 'default')->firstOrFail();
    $channel->currencies()->detach($euro->id);

    $euroChannel = Channel::factory()->create(['code' => 'euro_store']);
    $euroChannel->locales()->sync($channel->locales()->pluck('locales.id')->all());
    $euroChannel->currencies()->sync([$euro->id]);

    Currency::query()->firstOrCreate(['code' => 'XTS'])->forceFill(['status' => 1])->save();

    $admin = $this->loginWithPermissions('custom', [
        'data_transfer',
        'data_transfer.imports.execute',
        'catalog',
        'catalog.products',
        'catalog.products.create',
        'catalog.products.edit',
    ]);

    $filePath = createTempImportFile($this, $rows);

    $result = decodeToolResult(app(ImportProducts::class)->register(buildAiImportChatContext($admin, $filePath))->handle(new Request([])));

    expect($result)->not->toHaveKey('error')
        ->and(data_get($result, 'result.queued_rows'))->toBe(1)
        ->and(JobTrack::find(data_get($result, 'result.tracker_id'))->state)->toBe('completed');

    $product = Product::query()->where('sku', 'AGENTIC-MULTI-CURRENCY-1')->first();

    expect($product)->not->toBeNull()
        ->and(data_get($product->values, 'channel_locale_specific.default.en_US.price'))->toMatchArray($prices);
})->with([
    'plain price column' => [
        [
            ['sku', 'name', 'description', 'short_description', 'price', 'status'],
            ['AGENTIC-MULTI-CURRENCY-1', 'Agentic', 'Desc', 'Short', '12.5', 'active'],
        ],
        ['USD' => '12.5'],
    ],
    'core price columns' => [
        [
            ['sku', 'type', 'channel', 'locale', 'status', 'name', 'description', 'short_description', 'price (USD)', 'price (EUR)'],
            ['AGENTIC-MULTI-CURRENCY-1', 'simple', 'default', 'en_US', 'true', 'Agentic', 'Desc', 'Short', '12.5', '11'],
        ],
        ['USD' => '12.5'],
    ],
]);

/**
 * Build a chat context for direct AI import tool tests.
 */
function buildAiImportChatContext($admin, ?string $filePath = null): ChatContext
{
    return new ChatContext(
        message: 'Import products from file',
        history: [],
        productId: null,
        productSku: null,
        productName: null,
        locale: 'en_US',
        channel: 'default',
        platform: new MagicAIPlatform([
            'provider' => 'openai',
            'models'   => 'gpt-4o',
        ]),
        model: 'gpt-4o',
        uploadedImagePaths: [],
        uploadedFilePaths: $filePath ? [$filePath] : [],
        currentPage: null,
        user: $admin,
    );
}

/**
 * Create a temporary CSV import file for AI tool tests.
 *
 * @param  array<int, array<int, string>>  $rows
 */
function createTempImportFile($testCase, array $rows): string
{
    $filePath = tempnam(sys_get_temp_dir(), 'ai-import-');

    if ($filePath === false) {
        throw new RuntimeException('Unable to create temporary import file.');
    }

    $csvPath = $filePath.'.csv';

    rename($filePath, $csvPath);

    $handle = fopen($csvPath, 'w');

    foreach ($rows as $row) {
        fputcsv($handle, $row, escape: '\\');
    }

    fclose($handle);

    $testCase->tempImportFiles[] = $csvPath;

    return $csvPath;
}

/**
 * Decode a Prism tool JSON string response into an array.
 */
function decodeToolResult(string $result): array
{
    return json_decode($result, true, 512, JSON_THROW_ON_ERROR);
}
