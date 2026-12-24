<?php

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\DataTransfer\Helpers\Importers\Product\Importer;
use Webkul\Product\Contracts\ProductValuesRenderer;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Models\Product;
use Webkul\Product\Models\VariantStructure;
use Webkul\Product\Models\VariantStructureAxis;
use Webkul\Product\Repositories\ProductRepository;
use Webkul\Product\Tests\Concerns\InteractsWithTemplates;
use Webkul\User\Tests\Concerns\UserAssertions;
use Webkul\Webhook\Jobs\SendBulkProductWebhook;
use Webkul\Webhook\Services\WebhookService;

uses(UserAssertions::class, InteractsWithTemplates::class);

beforeEach(function (): void {
    $this->withoutMiddleware(PreventRequestForgery::class);

    Http::fake(['*' => Http::response(['ok' => true], 200)]);

    DB::table('webhooks')->delete();
    DB::table('webhooks')->insert([
        'name'       => 'Variant Create Test',
        'url'        => 'https://1.1.1.1/hook',
        'is_active'  => 1,
        'events'     => json_encode([WebhookService::EVENT_PRODUCT_CREATED]),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->sizeCode = 'size_'.Str::random(8);

    $size = Attribute::factory()->create(['code' => $this->sizeCode, 'type' => 'select']);

    $this->sizeOption = $size->options->first()->code;

    $family = AttributeFamily::factory()->create(['code' => 'fam_'.Str::random(8)]);

    $structure = VariantStructure::create([
        'attribute_family_id' => $family->id,
        'code'                => 'bp_'.Str::random(8),
        'name'                => 'BP',
        'levels'              => 1,
    ]);

    VariantStructureAxis::insert([
        ['variant_structure_id' => $structure->id, 'attribute_id' => $size->id, 'level' => 'level_1', 'position' => 0],
    ]);

    $this->configurable = app(ProductRepository::class)->create([
        'type'                 => ProductType::Configurable->value,
        'attribute_family_id'  => $family->id,
        'sku'                  => 'TEE-'.Str::random(8),
        'variant_structure_id' => $structure->id,
        'super_attributes'     => [$this->sizeCode],
    ]);

    $this->configurable->values = [
        'common' => [
            'sku'      => $this->configurable->sku,
            'material' => 'stainless_steel',
        ],
        'channel_specific' => [
            'default' => ['cost' => ['EUR' => '12']],
        ],
        'channel_locale_specific' => [
            'default' => ['en_US' => ['name' => 'Parent name']],
        ],
    ];

    $this->configurable->save();
});

function createdWebhookAddedFor(string $sku): ?array
{
    $added = null;

    Http::assertSent(function (Request $request) use ($sku, &$added): bool {
        $data = $request->data();

        if (($data['event'] ?? null) !== WebhookService::EVENT_PRODUCT_CREATED || ($data['data'][0]['sku'] ?? null) !== $sku) {
            return false;
        }

        $added = $data['data'][0]['changes']['added'] ?? [];

        return true;
    });

    return $added;
}

it('sends the parent common values in the product.created webhook of a variant created from the sidebar', function (): void {
    $this->loginAsAdmin();

    $response = $this->postJson(route('admin.catalog.products.variant_node.create', $this->configurable->id), [
        'role'   => ProductType::Simple->value,
        'values' => [$this->sizeCode => $this->sizeOption],
    ])->assertOk();

    $variant = Product::findOrFail($response->json('data.id'));

    $added = createdWebhookAddedFor($variant->sku);

    expect($added['common'] ?? [])->toMatchArray([
        $this->sizeCode => $this->sizeOption,
        'sku'           => $variant->sku,
        'material'      => 'stainless_steel',
    ])
        ->and($added['channel_specific']['default']['cost']['EUR'] ?? null)->toBe('12')
        ->and($added['channel_locale_specific']['default']['en_US']['name'] ?? null)->toBe('Parent name')
        ->and($variant->fresh()->values['common'])->not->toHaveKey('material');
});

it('sends the parent common values in the product.created webhook of a variant added on the configurable edit page', function (): void {
    $this->loginAsAdmin();

    $variantSku = $this->configurable->sku.'-'.$this->sizeOption;

    $this->configurable->getTypeInstance()->update([
        'sku'      => $this->configurable->sku,
        'values'   => $this->configurable->values,
        'variants' => [
            'variant_0' => [
                'sku'    => $variantSku,
                'values' => ['common' => [$this->sizeCode => $this->sizeOption]],
            ],
        ],
    ], $this->configurable->id);

    $added = createdWebhookAddedFor($variantSku);

    expect($added['common'] ?? [])->toMatchArray([
        $this->sizeCode => $this->sizeOption,
        'sku'           => $variantSku,
        'material'      => 'stainless_steel',
    ])
        ->and($added['channel_locale_specific']['default']['en_US']['name'] ?? null)->toBe('Parent name');
});

it('captures each imported variant before a parent edit and delivers its original values without audits', function (): void {
    Queue::fake([SendBulkProductWebhook::class])->serializeAndRestore();

    $options = $this->configurable->super_attributes->sole()->options->take(2);
    $rows = [];

    foreach ($options as $option) {
        $sku = $this->configurable->sku.'-'.$option->code;
        $rows[$sku] = [
            'sku'                 => $sku,
            'type'                => ProductType::Simple->value,
            'parent_id'           => $this->configurable->id,
            'attribute_family_id' => $this->configurable->attribute_family_id,
            'values'              => ['common' => [$this->sizeCode => $option->code]],
        ];
    }

    resolve(Importer::class)->saveProducts(['insert' => $rows]);

    Queue::assertPushed(SendBulkProductWebhook::class, 1);
    Http::assertNothingSent();

    $values = $this->configurable->values;
    $values['common']['material'] = 'aluminium';
    $this->configurable->values = $values;
    $this->configurable->save();

    expect($this->configurable->fresh()->values['common']['material'])->toBe('aluminium');

    Queue::pushed(SendBulkProductWebhook::class)->sole()->handle(app(WebhookService::class));

    Http::assertSentCount(1);
    $payload = Http::recorded()->sole()[0]->data();
    $entries = collect($payload['data'])->keyBy('sku');

    expect($payload['event'])->toBe(WebhookService::EVENT_PRODUCT_CREATED)
        ->and($entries)->toHaveCount(2);

    expect(Product::whereIn('sku', array_keys($rows))->whereHas('audits')->exists())->toBeFalse();

    foreach ($rows as $sku => $row) {
        $entry = $entries->get($sku);
        $added = $entry['changes']['added'];

        expect($added['sku'])->toBe($sku)
            ->and($added['common'])->toMatchArray([
                'sku'           => $sku,
                $this->sizeCode => $row['values']['common'][$this->sizeCode],
                'material'      => 'stainless_steel',
            ])
            ->and($added['channel_locale_specific']['default']['en_US']['name'])->toBe('Parent name')
            ->and($entry['parent'])->toBe($this->configurable->sku)
            ->and($entry['variant_structure']['axis_order'])->toBe(['level_1' => [$this->sizeCode]])
            ->and($entry['variant_structure']['parent_sku'])->toBe($this->configurable->sku)
            ->and($entry['variant_structure']['axes']['level_1'][$this->sizeCode])->toBe([$row['values']['common'][$this->sizeCode]]);
    }
});

it('reports inherited categories as additions for both variant creation paths', function (bool $import): void {
    $categories = ['over_ear', 'headphones'];
    $this->configurable->values = ['categories' => $categories];
    $this->configurable->save();

    if ($import) {
        $sku = $this->configurable->sku.'-'.$this->sizeOption;
        resolve(Importer::class)->saveProducts(['insert' => [$sku => [
            'sku'                 => $sku,
            'type'                => ProductType::Simple->value,
            'parent_id'           => $this->configurable->id,
            'attribute_family_id' => $this->configurable->attribute_family_id,
            'values'              => ['common' => [$this->sizeCode => $this->sizeOption]],
        ]]]);
        $variant = Product::where('sku', $sku)->firstOrFail();
    } else {
        $this->loginAsAdmin();
        $response = $this->postJson(route('admin.catalog.products.variant_node.create', $this->configurable->id), [
            'role'   => ProductType::Simple->value,
            'values' => [$this->sizeCode => $this->sizeOption],
        ])->assertOk();
        $variant = Product::findOrFail($response->json('data.id'));
    }

    $entry = webhookEntryFor($variant->sku, WebhookService::EVENT_PRODUCT_CREATED);

    expect($entry['changes'])->toEqual([
        'added' => [
            'common'     => ['sku' => $variant->sku, $this->sizeCode => $this->sizeOption],
            'categories' => $categories,
            'sku'        => $variant->sku,
            'type'       => ProductType::Simple->value,
            'status'     => (bool) $variant->status,
        ],
        'removed' => [],
        'changed' => [],
    ]);
})->with(['admin' => false, 'import' => true]);

it('shares the rendering budget across created variants and leaves standalone products unchanged', function (): void {
    $this->variableAttribute('tpl_import_name');
    $this->templateAttribute('tpl_import_title');

    $this->configurable->values = ['common' => [
        'tpl_import_name'  => 'Lamp',
        'tpl_import_title' => '{{ tpl_import_name }} deal',
    ]];
    $this->configurable->save();

    $variants = Product::factory()->simple()->count(2)->create([
        'parent_id'           => $this->configurable->id,
        'attribute_family_id' => $this->configurable->attribute_family_id,
    ]);
    $simple = Product::factory()->simple()->create();

    app()->instance(ProductValuesRenderer::class, resolve(ProductValuesRenderer::class, ['maxBatchRenderedBytes' => 9]));

    resolve(WebhookService::class)->sendBatchCreatedByIds([...$variants->modelKeys(), $simple->id]);

    $entries = collect(Http::recorded()->sole()[0]->data()['data'])->keyBy('id');

    expect($entries->get($simple->id)['changes'])->toBe([])
        ->and($entries->only($variants->modelKeys())->pluck('changes.added.common.tpl_import_title')->all())
        ->toEqualCanonicalizing(['Lamp deal', '{{ tpl_import_name }} deal']);
});

it('keeps the product.created webhook of a product without a parent to its own values', function (): void {
    $this->loginAsAdmin();

    $data = Product::factory()->definition();
    $data['type'] = ProductType::Simple->value;

    $this->post(route('admin.catalog.products.store'), $data)->assertOk();

    $added = createdWebhookAddedFor($data['sku']);

    expect($added)->not->toHaveKey('channel_locale_specific')
        ->and($added['common'] ?? [])->not->toHaveKey('material');
});

function webhookEntryFor(string $sku, string $event): array
{
    $entry = collect(Http::recorded())
        ->map(fn (array $pair): array => $pair[0]->data())
        ->where('event', $event)
        ->flatMap(fn (array $payload): array => $payload['data'])
        ->firstWhere('sku', $sku);

    expect($entry)->not->toBeNull();

    return $entry;
}

function configureWebhookAxes(Product $root, int $levels, array $axes): void
{
    $structure = VariantStructure::create([
        'attribute_family_id' => $root->attribute_family_id,
        'code'                => 'bp_'.Str::random(8),
        'levels'              => $levels,
    ]);

    $root->update(['variant_structure_id' => $structure->id]);

    $codes = array_column($axes, 0);
    $attributeIds = Attribute::whereIn('code', $codes)->pluck('id', 'code')->all();
    $missingCodes = array_diff($codes, array_keys($attributeIds));

    if ($missingCodes !== []) {
        $created = Attribute::factory()->createMany(array_map(
            fn (string $code): array => ['code' => $code, 'type' => 'select'],
            $missingCodes
        ));

        $attributeIds += $created->pluck('id', 'code')->all();
    }

    $rows = [];

    foreach ($axes as [$code, $level, $position]) {
        $rows[] = [
            'variant_structure_id' => $structure->id,
            'attribute_id'         => $attributeIds[$code],
            'level'                => $level,
            'position'             => $position,
        ];
    }

    VariantStructureAxis::insert($rows);
    $root->super_attributes()->sync(array_column($rows, 'attribute_id'));
}

it('identifies the configurable product a variant belongs to in created, updated and batch webhooks', function (): void {
    DB::table('webhooks')->update(['events' => json_encode([
        WebhookService::EVENT_PRODUCT_CREATED,
        WebhookService::EVENT_PRODUCT_UPDATED,
    ])]);

    $this->loginAsAdmin();

    $id = $this->postJson(route('admin.catalog.products.variant_node.create', $this->configurable->id), [
        'role'   => ProductType::Simple->value,
        'values' => [$this->sizeCode => $this->sizeOption],
    ])->assertOk()->json('data.id');

    $variant = Product::findOrFail($id);

    app(WebhookService::class)->sendDataToWebhook($variant);

    Http::assertSentCount(2);

    app(WebhookService::class)->sendBatchByIds([$id]);

    Http::assertSentCount(3);

    $entries = [
        webhookEntryFor($variant->sku, WebhookService::EVENT_PRODUCT_CREATED),
        webhookEntryFor($variant->sku, WebhookService::EVENT_PRODUCT_UPDATED),
        Http::recorded()->last()[0]->data()['data'][0],
    ];

    foreach ($entries as $entry) {
        expect($entry['parent'])->toBe($this->configurable->sku)
            ->and($entry['variant_structure']['parent_sku'])->toBe($this->configurable->sku)
            ->and($entry['variant_structure']['axis_order'])->toBe(['level_1' => [$this->sizeCode]])
            ->and($entry)->not->toHaveKey('root_parent')
            ->not->toHaveKey('variant_axes');
    }
});

it('reports both the variant group and the configurable product of a variant in a two level structure', function (): void {
    configureWebhookAxes($this->configurable, 2, [
        ['size', 'level_2', 1],
        ['finish', 'level_1', 2],
    ]);

    $group = Product::factory()->create([
        'type'                => ProductType::VariantGroup->value,
        'parent_id'           => $this->configurable->id,
        'attribute_family_id' => $this->configurable->attribute_family_id,
    ]);

    $variant = Product::factory()->create([
        'type'                => ProductType::Simple->value,
        'parent_id'           => $group->id,
        'attribute_family_id' => $this->configurable->attribute_family_id,
    ]);

    app(WebhookService::class)->sendBatchCreatedByIds([$variant->id]);

    $entry = webhookEntryFor($variant->sku, WebhookService::EVENT_PRODUCT_CREATED);

    expect($entry['parent'])->toBe($group->sku)
        ->and($entry['variant_structure']['parent_sku'])->toBe($this->configurable->sku)
        ->and($entry)->not->toHaveKey('super_attributes')
        ->and($entry['variant_structure']['axis_order'])->toBe(['level_1' => ['finish'], 'level_2' => ['size']]);
});

it('orders axes within a level by configured position', function (): void {
    configureWebhookAxes($this->configurable, 1, [
        ['color', 'level_1', 2],
        ['size', 'level_1', 1],
    ]);

    app(WebhookService::class)->sendCreatedToWebhook($this->configurable->fresh());

    $entry = webhookEntryFor($this->configurable->sku, WebhookService::EVENT_PRODUCT_CREATED);

    expect($entry)->not->toHaveKey('super_attributes')
        ->and($entry['variant_structure']['axis_order'])->toBe(['level_1' => ['size', 'color']]);
});

it('uses the current structure when the caller has already loaded the previous axes', function (): void {
    $root = $this->configurable->fresh(['variantStructure.axes.attribute']);
    $previous = $root->variantStructure;

    configureWebhookAxes($root, 1, [['color', 'level_1', 1]]);

    app(WebhookService::class)->sendCreatedToWebhook($root);

    $entry = webhookEntryFor($root->sku, WebhookService::EVENT_PRODUCT_CREATED);

    expect($entry['variant_structure']['axis_order'])->toBe(['level_1' => ['color']])
        ->and($root->variantStructure)->toBe($previous);
});

it('preserves complete axis attributes for the caller after sending a webhook', function (): void {
    $root = $this->configurable->fresh();

    app(WebhookService::class)->sendCreatedToWebhook($root);

    $root->loadMissing('variantStructure.axes.attribute');

    expect($root->variantStructure->axes->sole()->attribute->type)->toBe('select');
});

it('sorts legacy axis codes alphabetically regardless of insertion order', function (): void {
    $color = Attribute::factory()->create(['code' => 'color_'.Str::random(8), 'type' => 'select']);
    $this->configurable->super_attributes()->attach($color->id);
    $this->configurable->update(['variant_structure_id' => null]);

    app(WebhookService::class)->sendBatchCreatedByIds([$this->configurable->id]);

    $entry = webhookEntryFor($this->configurable->sku, WebhookService::EVENT_PRODUCT_CREATED);

    expect($entry)->not->toHaveKey('super_attributes')
        ->and($entry['variant_structure']['axis_order'])->toBe(['level_1' => [$color->code, $this->sizeCode]]);
});

it('loads the axes of multiple configurable products in one batch query', function (): void {
    $other = Product::factory()->configurable()->create();
    configureWebhookAxes($other, 1, [['color', 'level_1', 1]]);

    $variant = Product::factory()->simple()->create([
        'parent_id'           => $other->id,
        'attribute_family_id' => $other->attribute_family_id,
    ]);

    DB::enableQueryLog();

    try {
        app(WebhookService::class)->sendBatchCreatedByIds([$this->configurable->id, $variant->id]);

        $axisQueries = collect(DB::getQueryLog())->filter(
            fn (array $query): bool => str_contains($query['query'], 'variant_structure_axes')
        );
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }

    $rootEntry = webhookEntryFor($this->configurable->sku, WebhookService::EVENT_PRODUCT_CREATED);
    $variantEntry = webhookEntryFor($variant->sku, WebhookService::EVENT_PRODUCT_CREATED);

    expect($axisQueries)->toHaveCount(1)
        ->and($rootEntry['variant_structure']['axis_order'])->toBe(['level_1' => [$this->sizeCode]])
        ->and($variantEntry['variant_structure']['axis_order'])->toBe(['level_1' => ['color']]);
});

it('sends a null parent for products that are not variants', function (): void {
    $simple = Product::factory()->create(['type' => ProductType::Simple->value]);

    app(WebhookService::class)->sendCreatedToWebhook($simple);
    app(WebhookService::class)->sendCreatedToWebhook($this->configurable);

    $simpleEntry = webhookEntryFor($simple->sku, WebhookService::EVENT_PRODUCT_CREATED);
    $configurableEntry = webhookEntryFor($this->configurable->sku, WebhookService::EVENT_PRODUCT_CREATED);

    expect($simpleEntry)->toHaveKey('parent', null)
        ->not->toHaveKey('root_parent')
        ->not->toHaveKey('variant_structure')
        ->not->toHaveKey('super_attributes')
        ->not->toHaveKey('variant_axes')
        ->and($configurableEntry)->toHaveKey('parent', null)
        ->not->toHaveKey('root_parent')
        ->not->toHaveKey('variant_axes')
        ->and($configurableEntry['variant_structure'])->not->toHaveKey('parent_sku')
        ->and($configurableEntry['variant_structure']['axis_order'])->toBe(['level_1' => [$this->sizeCode]]);
});
