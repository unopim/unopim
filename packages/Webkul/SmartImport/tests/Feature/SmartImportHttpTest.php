<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Js;
use Illuminate\Testing\TestResponse;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Attribute\Models\AttributeGroup;
use Webkul\Attribute\Models\AttributeOption;
use Webkul\DataTransfer\Models\JobInstances;
use Webkul\DataTransfer\Models\JobTrack;
use Webkul\Product\Models\Product;
use Webkul\SmartImport\Enums\RowStatus;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Jobs\AnalyseRun;
use Webkul\SmartImport\Jobs\CheckRun;
use Webkul\SmartImport\Jobs\PublishRun;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Publishing\Publisher;
use Webkul\SmartImport\Services\CategoryCreator;
use Webkul\SmartImport\Services\DefinitionBuilder;
use Webkul\SmartImport\Services\FamilyCreator;
use Webkul\SmartImport\Services\RunPresenter;
use Webkul\User\Contracts\Admin;

const SMART_IMPORT_VIEW = ['dashboard', 'data_transfer', 'data_transfer.smart_imports'];

function smartImportRun(Admin $owner, array $attributes = []): SmartImportRun
{
    Storage::disk('private')->put($path = 'smart-imports/'.uniqid().'.csv', "sku,name\nA-1,Shirt\n");

    return SmartImportRun::query()->forceCreate([
        'admin_id'    => $owner->id,
        'file_name'   => 'products.csv',
        'fingerprint' => sha1('sku'),
        'file_path'   => $path,
        'state'       => RunState::Ready,
        'definition'  => ['targets' => [['from' => 'sku', 'to' => 'sku']], 'defaults' => ['family' => 'default', 'channel' => 'default', 'locale' => 'en_US']],
        'analysis'    => ['columns' => [['column' => 'sku', 'filled' => 1, 'distinct' => 1, 'samples' => ['A-1']]], 'sheets' => ['csv']],
        'totals'      => ['rows' => 1, 'ready' => 1, 'problems' => []],
        ...$attributes,
    ]);
}

beforeEach(function (): void {
    Storage::fake('private');
});

it('sends a guest to the login page', function (): void {
    $this->get(route('admin.smart_imports.index'))->assertRedirect(route('admin.session.create'));
});

it('lists runs only for an admin allowed to see them', function (): void {
    $this->loginWithPermissions(permissions: ['dashboard']);
    $this->get(route('admin.smart_imports.index'))->assertForbidden();

    $this->loginWithPermissions(permissions: SMART_IMPORT_VIEW);
    $this->get(route('admin.smart_imports.index'))->assertOk();
});

it('refuses an upload without the create permission', function (): void {
    Bus::fake();
    $admin = $this->loginWithPermissions(permissions: SMART_IMPORT_VIEW);

    $this->post(route('admin.smart_imports.store'), ['file' => UploadedFile::fake()->createWithContent('a.csv', "sku\nA-1\n")])
        ->assertForbidden();

    Bus::assertNotDispatched(AnalyseRun::class);
    expect(SmartImportRun::query()->where('admin_id', $admin->id)->count())->toBe(0);
});

it('stores an upload privately under a generated name and reads it in the background', function (): void {
    Bus::fake();
    $admin = $this->loginWithPermissions(permissions: [...SMART_IMPORT_VIEW, 'data_transfer.smart_imports.create']);

    $response = $this->postJson(route('admin.smart_imports.store'), [
        'file' => UploadedFile::fake()->createWithContent('../../evil name.csv', "sku,name\nA-1,Shirt\n"),
    ])->assertOk();

    $run = SmartImportRun::query()->where('admin_id', $admin->id)->sole();

    expect($response->json('redirect_url'))->toBe(route('admin.smart_imports.show', $run->id))
        ->and($run->admin_id)->toBe($admin->id)
        ->and($run->state)->toBe(RunState::Uploaded)
        ->and($run->file_path)->toMatch('#^smart-imports/[0-9a-f-]{36}\.csv$#');

    $this->get(route('admin.smart_imports.show', $run->id))
        ->assertOk()
        ->assertSee('this.$navigate("'.route('admin.smart_imports.show', $run->id).'")', false);

    Storage::disk('private')->assertExists($run->file_path);
    Bus::assertDispatched(AnalyseRun::class);
});

it('refuses files that are not spreadsheets or archives', function (string $name): void {
    Bus::fake();
    $admin = $this->loginWithPermissions(permissions: [...SMART_IMPORT_VIEW, 'data_transfer.smart_imports.create']);

    $this->postJson(route('admin.smart_imports.store'), ['file' => UploadedFile::fake()->createWithContent($name, '<?php echo 1;')])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');

    expect(SmartImportRun::query()->where('admin_id', $admin->id)->count())->toBe(0);
})->with(['shell.php', 'page.html', 'logo.svg', 'data.csv.php', 'macro.xlsm', 'no-extension']);

it('refuses a file over the size limit', function (): void {
    config(['smart_import.limits.file_kilobytes' => 1]);
    $this->loginWithPermissions(permissions: [...SMART_IMPORT_VIEW, 'data_transfer.smart_imports.create']);

    $this->postJson(route('admin.smart_imports.store'), ['file' => UploadedFile::fake()->create('big.csv', 5)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');
});

it('hides a run from another admin on every route', function (string $method, string $route, array $data): void {
    Bus::fake();
    $owner = $this->createAdminWithPermissions(permissions: [...SMART_IMPORT_VIEW, 'data_transfer.smart_imports.create']);
    $run = smartImportRun($owner);

    $this->loginWithPermissions(permissions: [
        ...SMART_IMPORT_VIEW,
        'data_transfer.smart_imports.create',
        'data_transfer.smart_imports.execute',
        'data_transfer.smart_imports.delete',
        'settings.channels.edit',
    ]);

    $this->json($method, route($route, $run->id), $data)->assertNotFound();

    expect($run->fresh()->state)->toBe(RunState::Ready);
    Bus::assertNothingDispatched();
})->with([
    'show'    => ['GET', 'admin.smart_imports.show', []],
    'status'  => ['GET', 'admin.smart_imports.status', []],
    'rows'    => ['GET', 'admin.smart_imports.rows', []],
    'report'  => ['GET', 'admin.smart_imports.report', []],
    'file'    => ['GET', 'admin.smart_imports.file', []],
    'mapping' => ['PUT', 'admin.smart_imports.mapping', ['columns' => ['sku'], 'matched' => ['family' => 'default'], 'family' => 'default', 'channel' => 'default', 'locale' => 'en_US', 'complete' => 1]],
    'scope'   => ['PUT', 'admin.smart_imports.scope', ['kind' => 'locale', 'code' => 'fr_FR']],
    'fixes'   => ['PUT', 'admin.smart_imports.fixes', []],
    'import'  => ['POST', 'admin.smart_imports.import', []],
    'delete'  => ['DELETE', 'admin.smart_imports.delete', []],
]);

it('lets an admin with full access open any run', function (): void {
    $owner = $this->createAdminWithPermissions(permissions: SMART_IMPORT_VIEW);
    $run = smartImportRun($owner);

    $this->loginWithPermissions('all', []);

    $this->getJson(route('admin.smart_imports.status', $run->id))->assertOk()->assertJsonPath('busy', false);
});

it('needs the matching permission for each change', function (string $method, string $route, array $data, array $granted): void {
    Bus::fake();
    $admin = $this->loginWithPermissions(permissions: [...SMART_IMPORT_VIEW, ...$granted]);
    $run = smartImportRun($admin);

    $this->json($method, route($route, $run->id), $data)->assertForbidden();

    expect($run->fresh()->state)->toBe(RunState::Ready);
    Bus::assertNothingDispatched();
})->with([
    'import without execute'          => ['POST', 'admin.smart_imports.import', [], ['data_transfer.smart_imports.create']],
    'delete without delete'           => ['DELETE', 'admin.smart_imports.delete', [], ['data_transfer.smart_imports.create']],
    'fixes without create'            => ['PUT', 'admin.smart_imports.fixes', [], []],
    'options without attribute edit'  => ['PUT', 'admin.smart_imports.fixes', ['create_options' => true], ['data_transfer.smart_imports.create']],
    'categories without create'       => ['PUT', 'admin.smart_imports.fixes', ['create_categories' => true], ['data_transfer.smart_imports.create']],
    'families without create'         => ['PUT', 'admin.smart_imports.fixes', ['create_families' => true], ['data_transfer.smart_imports.create']],
    'channel scope without settings'  => ['PUT', 'admin.smart_imports.scope', ['kind' => 'locale', 'code' => 'el_GR'], ['data_transfer.smart_imports.create']],
    'new attribute without attribute' => ['PUT', 'admin.smart_imports.mapping', ['columns' => ['+'], 'create_attributes' => true], ['data_transfer.smart_imports.create']],
]);

it('leaves making categories and families to the check job instead of the request', function (): void {
    Bus::fake();
    $admin = $this->loginWithPermissions(permissions: [...SMART_IMPORT_VIEW, 'data_transfer.smart_imports.create', 'catalog.categories.create', 'catalog.families.create']);
    $run = smartImportRun($admin);
    $categories = DB::table('categories')->count();

    $run->rows()->create([
        'number'   => 2,
        'sku'      => 'A-1',
        'status'   => RowStatus::Held->value,
        'fields'   => [],
        'problems' => [['code' => 'unknown_category', 'column' => 'categories', 'value' => 'Zq Garden > Zq Tools']],
    ]);

    $this->putJson(route('admin.smart_imports.fixes', $run->id), ['create_categories' => true, 'create_families' => true])->assertOk();

    expect(DB::table('categories')->count())->toBe($categories)
        ->and($run->fresh()->state)->toBe(RunState::Checking);

    Bus::assertDispatched(CheckRun::class, fn (CheckRun $job): bool => $job->creators === [CategoryCreator::class, FamilyCreator::class] && $job->from === null);
});

it('starts one import however often it is asked', function (): void {
    Bus::fake();
    $admin = $this->loginWithPermissions(permissions: [...SMART_IMPORT_VIEW, 'data_transfer.smart_imports.execute']);
    $run = smartImportRun($admin);

    $this->postJson(route('admin.smart_imports.import', $run->id))->assertOk();
    $this->postJson(route('admin.smart_imports.import', $run->id))
        ->assertStatus(409)
        ->assertExactJson(['message' => trans('smart-import::app.errors.busy')]);

    expect($run->fresh()->state)->toBe(RunState::Importing);
    Bus::assertDispatchedTimes(PublishRun::class, 1);
});

it('refuses to import a run with nothing ready', function (): void {
    Bus::fake();
    $admin = $this->loginWithPermissions(permissions: [...SMART_IMPORT_VIEW, 'data_transfer.smart_imports.execute']);
    $run = smartImportRun($admin, ['totals' => ['rows' => 1, 'ready' => 0, 'problems' => []]]);

    $this->postJson(route('admin.smart_imports.import', $run->id))
        ->assertUnprocessable()
        ->assertExactJson(['message' => trans('smart-import::app.errors.nothing-to-import')]);

    Bus::assertNotDispatched(PublishRun::class);
});

it('leaves the channel alone when the run can no longer change', function (): void {
    Bus::fake();
    $admin = $this->loginWithPermissions(permissions: [...SMART_IMPORT_VIEW, 'data_transfer.smart_imports.create', 'settings.channels.edit']);
    $channel = core()->getDefaultChannel();
    $before = $channel->locales()->pluck('code')->all();
    $run = smartImportRun($admin, ['state' => RunState::Importing, 'analysis' => ['detected' => ['locale' => 'el_GR'], 'sheets' => ['csv']]]);

    $this->putJson(route('admin.smart_imports.scope', $run->id), ['kind' => 'locale', 'code' => 'el_GR'])
        ->assertStatus(409)
        ->assertExactJson(['message' => trans('smart-import::app.errors.busy')]);

    expect($channel->fresh()->locales()->pluck('code')->all())->toBe($before);
    Bus::assertNothingDispatched();
});

it('takes only a currency a channel has', function (): void {
    $admin = $this->loginWithPermissions(permissions: [...SMART_IMPORT_VIEW, 'data_transfer.smart_imports.create']);
    $run = smartImportRun($admin, ['state' => RunState::NeedsReview]);

    $this->putJson(route('admin.smart_imports.mapping', $run->id), [
        'columns'  => ['sku'],
        'matched'  => ['family' => 'default'],
        'family'   => 'default',
        'channel'  => 'default',
        'locale'   => 'en_US',
        'currency' => 'ZZZ',
    ])->assertJsonValidationErrors(['currency']);
});

it('renders the requested mapping target for focus after navigation', function (): void {
    $admin = $this->loginWithPermissions(permissions: [...SMART_IMPORT_VIEW, 'data_transfer.smart_imports.create']);
    $run = smartImportRun($admin);

    $this->get(route('admin.smart_imports.show', ['id' => $run->id, 'columns' => 1, 'focus' => 'sku']))
        ->assertOk()
        ->assertSee('v-smart-import-focus', false)
        ->assertSee('data-focus="sku"', false);
});

it('sends a missing variant axis to the file when no column can tell variants apart', function (): void {
    $admin = $this->loginWithPermissions('all', []);
    $axis = app(DefinitionBuilder::class)->axes('default')[0] ?? null;
    $problem = ['code' => 'axis_missing', 'rows' => 2, 'level' => 'hold', 'column' => null, 'examples' => ['P-1']];
    $unmapped = smartImportRun($admin, ['totals' => ['rows' => 2, 'ready' => 0, 'problems' => [$problem]]]);

    expect(app(RunPresenter::class)->problems($unmapped)[0])->toMatchArray(['advice' => 'file', 'focus' => 'axes']);

    if ($axis !== null) {
        $mapped = smartImportRun($admin, [
            'totals'     => ['rows' => 2, 'ready' => 0, 'problems' => [$problem]],
            'definition' => ['targets' => [['from' => 'sku', 'to' => 'sku'], ['from' => 'Size', 'to' => $axis]], 'defaults' => ['family' => 'default', 'channel' => 'default', 'locale' => 'en_US']],
        ]);

        expect(app(RunPresenter::class)->problems($mapped)[0]['advice'])->toBe('mapping');

        $this->get(route('admin.smart_imports.show', $mapped->id).'?problems')
            ->assertOk()
            ->assertSee(route('admin.smart_imports.show', ['id' => $mapped->id, 'columns' => 1, 'focus' => 'axes']));
    }
});

it('refuses a variant axis no column is mapped to instead of dropping it', function (): void {
    Bus::fake();
    $admin = $this->loginWithPermissions(permissions: [...SMART_IMPORT_VIEW, 'data_transfer.smart_imports.create']);
    $run = smartImportRun($admin, ['state' => RunState::NeedsReview]);

    $this->putJson(route('admin.smart_imports.mapping', $run->id), [
        'columns'  => ['sku'],
        'matched'  => ['family' => 'default'],
        'family'   => 'default',
        'channel'  => 'default',
        'locale'   => 'en_US',
        'axes'     => 'color',
        'complete' => '1',
    ])->assertJsonValidationErrors(['axes']);

    expect($run->fresh()->state)->toBe(RunState::NeedsReview);
    Bus::assertNotDispatched(CheckRun::class);
});

it('deletes a run with its file, but not while it imports', function (): void {
    $admin = $this->loginWithPermissions(permissions: [...SMART_IMPORT_VIEW, 'data_transfer.smart_imports.delete']);
    $busy = smartImportRun($admin, ['state' => RunState::Importing]);
    $done = smartImportRun($admin, ['state' => RunState::Completed]);

    $this->deleteJson(route('admin.smart_imports.delete', $busy->id))->assertStatus(409);
    $this->deleteJson(route('admin.smart_imports.delete', $done->id))->assertOk();

    expect(SmartImportRun::query()->whereKey([$busy->id, $done->id])->pluck('id')->all())->toBe([$busy->id]);
    Storage::disk('private')->assertExists($busy->file_path);
    Storage::disk('private')->assertMissing($done->file_path);
});

it('reports rows left out with spreadsheet formulas made harmless', function (): void {
    $admin = $this->loginWithPermissions(permissions: [...SMART_IMPORT_VIEW, 'data_transfer.smart_imports.execute']);
    $run = smartImportRun($admin, ['state' => RunState::Completed]);

    $run->rows()->create(['number' => 2, 'sku' => '=HYPERLINK("http://evil.test","x")', 'status' => RowStatus::Held->value, 'fields' => [], 'problems' => [['code' => 'sku_missing', 'column' => null]]]);
    $run->rows()->create(['number' => 3, 'sku' => 'OK-1', 'status' => RowStatus::Ready->value, 'fields' => [], 'problems' => []]);

    $csv = $this->get(route('admin.smart_imports.report', $run->id))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=utf-8')
        ->streamedContent();

    expect($csv)->toContain("'=HYPERLINK")
        ->not->toContain('OK-1')
        ->not->toMatch('/^=/m');
});

it('imports a csv from upload to catalog', function (): void {
    $admin = $this->loginWithPermissions('all', []);
    $currencies = core()->getDefaultChannel()->currencies->pluck('code')->all();
    $header = ['SKU', 'Name', 'Short Description', 'Description', ...array_map(fn (string $code): string => "Price ({$code})", $currencies)];
    $line = fn (string $sku, string $name, string $price): string => implode(',', [$sku, $name, "{$name} short", "{$name} long", ...array_fill(0, count($currencies), $price)]);

    $this->postJson(route('admin.smart_imports.store'), [
        'file' => UploadedFile::fake()->createWithContent('shirts.csv', implode("\n", [implode(',', $header), $line('SI-FT-1', 'Linen Shirt', '19.90'), $line('SI-FT-2', 'Cotton Shirt', '24.50')])."\n"),
    ])->assertOk();

    $run = SmartImportRun::query()->where('admin_id', $admin->id)->sole();
    $targets = array_column($run->definition['targets'], 'to', 'from');

    expect($run->state)->toBe(RunState::NeedsReview)
        ->and($targets)->toMatchArray(['SKU' => 'sku', 'Name' => 'name', 'Short Description' => 'short_description', 'Description' => 'description']);

    $this->putJson(route('admin.smart_imports.mapping', $run->id), [
        'columns'  => array_map(fn (string $column): string => $targets[$column] ?? '-', $header),
        'matched'  => ['family' => 'default'],
        'family'   => 'default',
        'channel'  => $run->definition['defaults']['channel'],
        'locale'   => $run->definition['defaults']['locale'],
        'currency' => $run->definition['defaults']['currency'] ?? null,
        'complete' => 1,
    ])->assertOk();

    expect($run->fresh()->state)->toBe(RunState::Ready)
        ->and($run->fresh()->totals['ready'])->toBe(2);

    $this->postJson(route('admin.smart_imports.import', $run->id))->assertOk();

    $product = Product::query()->where('sku', 'SI-FT-1')->first();
    [$channel, $locale] = [$run->definition['defaults']['channel'], $run->definition['defaults']['locale']];

    expect($run->fresh()->state)->toBeIn([RunState::Completed, RunState::CompletedWithWarnings])
        ->and(Product::query()->whereIn('sku', ['SI-FT-1', 'SI-FT-2'])->count())->toBe(2)
        ->and(data_get($product->values, 'common.price') ?? data_get($product->values, "channel_locale_specific.{$channel}.{$locale}.price") ?? data_get($product->values, "locale_specific.{$locale}.price") ?? data_get($product->values, "channel_specific.{$channel}.price"))
        ->toEqualCanonicalizing(array_fill_keys($currencies, '19.90'))
        ->and($run->fresh()->admin_id)->toBe($admin->id);
});

it('creates the family a file names and then imports its rows', function (): void {
    $admin = $this->loginWithPermissions('all', []);
    $currencies = core()->getDefaultChannel()->currencies->pluck('code')->all();
    $header = ['SKU', 'Name', 'Short Description', 'Description', ...array_map(fn (string $code): string => "Price ({$code})", $currencies), 'Family'];
    $line = fn (string $sku, string $name): string => implode(',', [$sku, $name, "{$name} short", "{$name} long", ...array_fill(0, count($currencies), '19.90'), 'zq_gear']);

    $this->postJson(route('admin.smart_imports.store'), [
        'file' => UploadedFile::fake()->createWithContent('gear.csv', implode("\n", [implode(',', $header), $line('SI-FM-1', 'Trail Pack'), $line('SI-FM-2', 'Day Pack')])."\n"),
    ])->assertOk();

    $run = SmartImportRun::query()->where('admin_id', $admin->id)->sole();
    $targets = [...array_column($run->definition['targets'], 'to', 'from'), 'Family' => 'attribute_family'];

    $this->putJson(route('admin.smart_imports.mapping', $run->id), [
        'columns'  => array_map(fn (string $column): string => $targets[$column] ?? '-', $header),
        'matched'  => ['family' => 'default'],
        'family'   => 'default',
        'channel'  => $run->definition['defaults']['channel'],
        'locale'   => $run->definition['defaults']['locale'],
        'currency' => $run->definition['defaults']['currency'] ?? null,
        'complete' => 1,
    ])->assertOk();

    $problems = $run->fresh()->totals['problems'];

    expect($run->fresh()->totals['ready'])->toBe(0)
        ->and(array_column($run->rows()->first()->problems, 'value', 'code'))->toMatchArray(['family_unknown' => 'zq_gear'])
        ->and(array_column($problems, 'code'))->toBe(['family_unknown'])
        ->and($problems[0]['value'])->toBe('zq_gear');

    $this->get(route('admin.smart_imports.show', $run->id).'?problems')
        ->assertOk()
        ->assertSee(trans('smart-import::app.problems.family_unknown', ['value' => 'zq_gear']))
        ->assertSee(trans('smart-import::app.review.advice.catalog'))
        ->assertDontSee(trans('smart-import::app.review.advice.mapping'));

    $this->putJson(route('admin.smart_imports.fixes', $run->id), ['create_families' => true])->assertOk();

    expect($run->fresh()->totals['ready'])->toBe(2);

    $this->postJson(route('admin.smart_imports.import', $run->id))->assertOk();

    expect(Product::query()->whereIn('sku', ['SI-FM-1', 'SI-FM-2'])->get()->map(fn (Product $product): string => $product->attribute_family->code)->all())->toBe(['zq_gear', 'zq_gear']);
});

it('links a related product that is already in the catalog', function (): void {
    $admin = $this->loginWithPermissions('all', []);
    $currencies = core()->getDefaultChannel()->currencies->pluck('code')->all();
    $header = ['SKU', 'Name', 'Short Description', 'Description', ...array_map(fn (string $code): string => "Price ({$code})", $currencies), 'Related'];
    $line = fn (string $sku, string $related): string => implode(',', [$sku, "{$sku} name", "{$sku} short", "{$sku} long", ...array_fill(0, count($currencies), '19.90'), $related]);

    $import = function (string $file, string $content) use ($admin, $header): void {
        $this->postJson(route('admin.smart_imports.store'), ['file' => UploadedFile::fake()->createWithContent($file, implode(',', $header)."\n{$content}\n")])->assertOk();

        $run = SmartImportRun::query()->where('admin_id', $admin->id)->latest('id')->first();
        $targets = [...array_column($run->definition['targets'], 'to', 'from'), 'Related' => 'related_products'];

        $this->putJson(route('admin.smart_imports.mapping', $run->id), [
            'columns'  => array_map(fn (string $column): string => $targets[$column] ?? '-', $header),
            'matched'  => ['family' => 'default'],
            'family'   => 'default',
            'channel'  => $run->definition['defaults']['channel'],
            'locale'   => $run->definition['defaults']['locale'],
            'currency' => $run->definition['defaults']['currency'] ?? null,
            'complete' => 1,
        ])->assertOk();

        $this->putJson(route('admin.smart_imports.fixes', $run->id), ['include_warnings' => true])->assertOk();
        $this->postJson(route('admin.smart_imports.import', $run->id))->assertOk();
    };

    $import('first.csv', $line('SI-RL-1', 'SI-RL-GONE~False~0|SI-RL-NONE~False~0'));
    $import('second.csv', $line('SI-RL-2', 'SI-RL-1~False~0|SI-RL-GONE~False~0'));

    expect(data_get(Product::query()->where('sku', 'SI-RL-2')->first()->values, 'associations.related_products'))->toBe(['SI-RL-1']);

    $run = SmartImportRun::query()->where('admin_id', $admin->id)->latest('id')->firstOrFail();
    $row = $run->rows()->where('sku', 'SI-RL-2')->sole();
    $batch = $run->jobTrack->batches()->sole();

    expect($batch->summary['source_lines'])->toBe([$row->first_line])
        ->and($batch->summary['link_issues'][0]['line'])->toBe($row->first_line)
        ->and($row->status)->toBe(RowStatus::Imported);

});

it('leaves images out when importing images is switched off', function (): void {
    $admin = $this->loginWithPermissions('all', []);

    $this->postJson(route('admin.smart_imports.store'), [
        'file' => UploadedFile::fake()->createWithContent('pictures.csv', "SKU,Name,Image\nSI-MD-1,Lamp,https://93.184.216.34/lamp.jpg\n"),
    ])->assertOk();

    $run = SmartImportRun::query()->where('admin_id', $admin->id)->sole();

    $save = fn (int $media): TestResponse => $this->putJson(route('admin.smart_imports.mapping', $run->id), [
        'columns'      => ['sku', 'name', 'image'],
        'matched'      => ['family' => 'default'],
        'family'       => 'default',
        'channel'      => $run->definition['defaults']['channel'],
        'locale'       => $run->definition['defaults']['locale'],
        'currency'     => $run->definition['defaults']['currency'] ?? null,
        'import_media' => $media,
        'complete'     => 1,
    ])->assertOk();

    $save(1);

    expect(array_column($run->rows()->sole()->fields, 'to'))->toContain('image');

    $save(0);

    expect(array_column($run->rows()->sole()->fields, 'to'))->not->toContain('image')
        ->and($run->fresh()->definition['options']['media'])->toBeFalse();
});

it('keeps the import a run publishes from other admins in data transfer', function (string $method, string $route): void {
    $permissions = ['dashboard', 'data_transfer', 'data_transfer.imports', 'data_transfer.imports.edit', 'data_transfer.imports.execute', 'data_transfer.imports.delete', 'data_transfer.job_tracker'];
    $owner = $this->loginWithPermissions(permissions: $permissions);

    Storage::disk('private')->put($path = Publisher::FILE_PREFIX.'7-'.uniqid().'.csv', "sku\nA-1\n");

    $profile = JobInstances::query()->create(['code' => 'smart-import-'.uniqid(), 'entity_type' => 'products', 'type' => 'import', 'action' => 'append', 'validation_strategy' => 'skip-errors', 'allowed_errors' => 0, 'field_separator' => ';', 'file_path' => $path]);
    $profile->forceFill(['file_uploaded_by' => $owner->id])->saveQuietly();

    $track = JobTrack::query()->create(['state' => 'completed', 'type' => 'import', 'action' => 'append', 'validation_strategy' => 'skip-errors', 'allowed_errors' => 0, 'meta' => $profile->toArray(), 'job_instances_id' => $profile->id, 'user_id' => $owner->id]);

    $id = str_contains($route, 'tracker') ? $track->id : $profile->id;

    $this->loginWithPermissions(permissions: $permissions);

    $this->json($method, route($route, $id))->assertNotFound();

    expect(JobInstances::query()->whereKey($profile->id)->exists())->toBeTrue();

    $this->actingAs($owner, 'admin');

    expect($this->json($method, route($route, $id))->getStatusCode())->not->toBe(404);
})->with([
    'download' => ['GET', 'admin.settings.data_transfer.imports.download'],
    'edit'     => ['GET', 'admin.settings.data_transfer.imports.edit'],
    'update'   => ['PUT', 'admin.settings.data_transfer.imports.update'],
    'tracker'  => ['GET', 'admin.settings.data_transfer.tracker.view'],
    'delete'   => ['DELETE', 'admin.settings.data_transfer.imports.delete'],
]);

it('gives the owner the uploaded file back under its own name', function (): void {
    $admin = $this->loginWithPermissions(permissions: [...SMART_IMPORT_VIEW, 'data_transfer.smart_imports.execute']);
    $run = smartImportRun($admin);

    $response = $this->get(route('admin.smart_imports.file', $run->id))->assertOk();

    expect($response->streamedContent())->toBe("sku,name\nA-1,Shirt\n")
        ->and($response->headers->get('content-disposition'))->toContain('products.csv');

    Storage::disk('private')->delete($run->file_path);

    $this->get(route('admin.smart_imports.file', $run->id))->assertNotFound();
});

it('offers the problems download for imported rows that carry warnings', function (): void {
    $admin = $this->loginWithPermissions(permissions: [...SMART_IMPORT_VIEW, 'data_transfer.smart_imports.execute']);
    $problems = [['code' => 'price_zero', 'rows' => 1, 'level' => 'warn', 'column' => 'price']];
    $run = smartImportRun($admin, ['state' => RunState::Completed, 'totals' => ['rows' => 1, 'ready' => 0, 'imported' => 1, 'problems' => $problems]]);

    $this->get(route('admin.smart_imports.show', $run->id))->assertOk()
        ->assertSee(route('admin.smart_imports.report', $run->id))
        ->assertSee(route('admin.smart_imports.file', $run->id));
});

it('keeps the images imported products use when their run is deleted', function (): void {
    Storage::fake('public');
    $admin = $this->loginWithPermissions(permissions: [...SMART_IMPORT_VIEW, 'data_transfer.smart_imports.delete']);

    $imported = smartImportRun($admin, ['state' => RunState::Completed, 'media_path' => 'import-images/smart-import-a']);
    $imported->rows()->create(['number' => 2, 'sku' => 'A-1', 'status' => RowStatus::Imported->value, 'fields' => [], 'problems' => []]);
    $abandoned = smartImportRun($admin, ['state' => RunState::NeedsReview, 'media_path' => 'import-images/smart-import-b']);

    Storage::disk('public')->put('import-images/smart-import-a/1/shirt.jpg', 'a');
    Storage::disk('public')->put('import-images/smart-import-b/1/hat.jpg', 'b');

    $this->deleteJson(route('admin.smart_imports.delete', $imported->id))->assertOk();
    $this->deleteJson(route('admin.smart_imports.delete', $abandoned->id))->assertOk();

    Storage::disk('public')->assertExists('import-images/smart-import-a/1/shirt.jpg');
    Storage::disk('public')->assertMissing('import-images/smart-import-b/1/hat.jpg');
});

it('reports imported rows whose images could not be fetched', function (): void {
    $admin = $this->loginWithPermissions(permissions: [...SMART_IMPORT_VIEW, 'data_transfer.smart_imports.execute']);
    $run = smartImportRun($admin, ['state' => RunState::CompletedWithWarnings]);

    $run->rows()->create(['number' => 2, 'sku' => 'IMG-1', 'status' => RowStatus::Imported->value, 'fields' => [], 'problems' => [['code' => 'media_failed', 'column' => 'image', 'value' => 'https://example.test/a.jpg']]]);
    $run->rows()->create(['number' => 3, 'sku' => 'IMG-2', 'status' => RowStatus::Imported->value, 'fields' => [], 'problems' => []]);

    $csv = $this->get(route('admin.smart_imports.report', $run->id))->assertOk()->streamedContent();

    expect($csv)->toContain('IMG-1')->not->toContain('IMG-2');
});

it('leaves changes to existing products out of the problems report', function (): void {
    $admin = $this->loginWithPermissions(permissions: [...SMART_IMPORT_VIEW, 'data_transfer.smart_imports.execute']);
    $run = smartImportRun($admin, ['state' => RunState::Completed]);
    $change = ['code' => 'value_changes', 'column' => 'name', 'level' => 'note', 'value' => 'Curated shirt', 'new' => 'Fresh shirt'];
    $more = ['code' => 'value_changes_more', 'level' => 'note', 'count' => '3'];

    $run->rows()->create(['number' => 2, 'sku' => 'CH-1', 'status' => RowStatus::Imported->value, 'fields' => [], 'problems' => [$change, $more]]);
    $run->rows()->create(['number' => 3, 'sku' => 'CH-2', 'status' => RowStatus::Held->value, 'fields' => [], 'problems' => [['code' => 'sku_missing', 'column' => null], $change]]);

    $csv = $this->get(route('admin.smart_imports.report', $run->id))->assertOk()->streamedContent();

    expect($csv)->not->toContain('CH-1')
        ->toContain('CH-2')
        ->not->toContain('Curated shirt')
        ->not->toContain('Fresh shirt');
});

it('counts a product once per changed column, and in words that fit the number', function (): void {
    $admin = $this->loginWithPermissions(permissions: SMART_IMPORT_VIEW);
    $note = ['level' => 'note', 'value' => null, 'examples' => ['A-1']];

    $run = smartImportRun($admin, ['totals' => ['rows' => 1, 'ready' => 1, 'update' => 1, 'problems' => [
        ['code' => 'value_changes', 'column' => 'price (USD)', ...$note, 'rows' => 1],
        ['code' => 'value_changes', 'column' => 'price (EUR)', ...$note, 'rows' => 1],
        ['code' => 'value_changes_more', 'column' => null, ...$note, 'rows' => 1],
    ]]]);

    $changes = app(RunPresenter::class)->changes($run);

    expect(array_map(fn (array $change): array => [$change['column'], $change['count']], $changes))->toBe([['price (USD)', 1], ['price (EUR)', 1], ['value_changes_more', 1]])
        ->and(array_column($changes, 'label'))->toContain(trans('smart-import::app.changes.more'));

    $this->get(route('admin.smart_imports.show', $run->id))->assertOk()
        ->assertSee(trans_choice('smart-import::app.changes.count', 1))
        ->assertDontSee('1 products')
        ->assertSee(trans('smart-import::app.tabs.problems', ['count' => 0]));
});

it('offers the import on the problems tab to admins who may import', function (bool $mayImport): void {
    $admin = $this->loginWithPermissions(permissions: [...SMART_IMPORT_VIEW, ...($mayImport ? ['data_transfer.smart_imports.execute'] : [])]);
    $run = smartImportRun($admin);

    $response = $this->get(route('admin.smart_imports.show', $run->id).'?problems')->assertOk();

    $note = trans_choice('smart-import::app.review.ready-note', 1, ['total' => 1]);

    $mayImport
        ? $response->assertSee($note)->assertSee('v-smart-import-actions', false)
        : $response->assertDontSee($note);
})->with(['may import' => true, 'may not import' => false]);

it('lists the rows of a run with option labels and only to its owner', function (): void {
    $admin = $this->loginWithPermissions(permissions: SMART_IMPORT_VIEW);
    $brand = Attribute::factory()->create(['type' => 'select']);

    AttributeOption::query()->create(['attribute_id' => $brand->id, 'code' => 'zq_acme', 'en_US' => ['label' => 'Acme Tools']]);

    $family = AttributeFamily::factory()->create();
    $family->familyGroups()->attach(AttributeGroup::factory()->create());
    $family->attributeFamilyGroupMappings()->first()->customAttributes()->attach($brand, ['position' => 1]);

    $run = smartImportRun($admin, ['definition' => [
        'targets'  => [['from' => 'sku', 'to' => 'sku'], ['from' => 'brand', 'to' => $brand->code]],
        'defaults' => ['family' => $family->code, 'channel' => 'default', 'locale' => 'en_US'],
    ]]);
    $run->rows()->create(['number' => 2, 'sku' => 'ROW-1', 'status' => RowStatus::Ready->value, 'problems' => [], 'fields' => [['to' => 'sku', 'value' => 'ROW-1'], ['to' => $brand->code, 'value' => 'zq_acme']]]);
    $run->rows()->create(['number' => 3, 'sku' => 'ROW-2', 'status' => RowStatus::Held->value, 'problems' => [['code' => 'gtin_invalid', 'column' => 'EAN', 'value' => '123']], 'fields' => [['to' => 'sku', 'value' => 'ROW-2']]]);

    $records = collect($this->getJson(route('admin.smart_imports.rows', $run->id))->assertOk()->json('records'));

    expect($records->pluck('sku')->all())->toBe(['ROW-1', 'ROW-2'])
        ->and(json_encode($records->first()))->toContain('Acme Tools')->not->toContain('zq_acme');

    $this->loginWithPermissions(permissions: SMART_IMPORT_VIEW);

    $this->getJson(route('admin.smart_imports.rows', $run->id))->assertNotFound();
});

it('shows a sheet name from the file as text, never as markup or an attribute of its own', function (): void {
    $admin = $this->loginWithPermissions(permissions: [...SMART_IMPORT_VIEW, 'data_transfer.smart_imports.create']);
    $sheet = 'a" :value="alert(1)" <b>';

    $run = smartImportRun($admin, [
        'state'      => RunState::NeedsReview,
        'definition' => ['source' => ['sheet' => $sheet], 'targets' => [['from' => 'sku', 'to' => 'sku']], 'defaults' => ['family' => 'default', 'channel' => 'default', 'locale' => 'en_US']],
        'analysis'   => ['columns' => [['column' => 'sku', 'filled' => 1, 'distinct' => 1, 'samples' => ['A-1']]], 'sheets' => [$sheet, 'Prices']],
    ]);

    $this->get(route('admin.smart_imports.show', $run->id).'?columns')->assertOk()
        ->assertSee('value="a&quot; :value=&quot;alert(1)&quot; &lt;b&gt;"', false)
        ->assertDontSee($sheet, false);
});

it('drops the match reason of a column the user remapped', function (): void {
    $admin = $this->loginWithPermissions('all', []);

    $this->postJson(route('admin.smart_imports.store'), [
        'file' => UploadedFile::fake()->createWithContent('feed.csv', "Item Code,Product Title,Description\nSI-RM-1,Drill,Strong drill\n"),
    ])->assertOk();

    $run = SmartImportRun::query()->where('admin_id', $admin->id)->sole();

    expect($run->analysis['matches'])->toMatchArray(['Item Code' => 'synonym', 'Product Title' => 'synonym', 'Description' => 'name']);

    $this->putJson(route('admin.smart_imports.mapping', $run->id), [
        'columns'  => ['sku', 'short_description', 'description'],
        'matched'  => ['family' => 'default'],
        'family'   => 'default',
        'channel'  => $run->definition['defaults']['channel'],
        'locale'   => $run->definition['defaults']['locale'],
        'currency' => $run->definition['defaults']['currency'] ?? null,
        'complete' => 1,
    ])->assertOk();

    expect($run->fresh()->analysis['matches'])->toEqual(['Item Code' => 'synonym', 'Description' => 'name']);
});

it('shows what a run changes on existing products apart from its problems', function (): void {
    $admin = $this->loginWithPermissions(permissions: [...SMART_IMPORT_VIEW, 'data_transfer.smart_imports.execute']);
    $change = ['code' => 'value_changes', 'column' => 'name', 'level' => 'note'];

    $run = smartImportRun($admin, ['totals' => ['rows' => 2, 'ready' => 2, 'update' => 2, 'problems' => [[...$change, 'value' => null, 'rows' => 2, 'examples' => ['A-1', 'A-2']]]]]);
    $run->rows()->create(['number' => 2, 'sku' => 'A-1', 'is_update' => true, 'status' => RowStatus::Ready->value, 'fields' => [['to' => 'name', 'value' => 'Fresh shirt']], 'problems' => [[...$change, 'value' => 'Curated shirt', 'new' => 'Fresh shirt']]]);

    $this->get(route('admin.smart_imports.show', $run->id))->assertOk()
        ->assertSee(trans('smart-import::app.changes.title'))
        ->assertSee(trans_choice('smart-import::app.changes.count', 2))
        ->assertDontSee(trans('smart-import::app.review.warn-title'))
        ->assertDontSee(route('admin.smart_imports.report', $run->id))
        ->assertSee(trans('smart-import::app.tabs.problems', ['count' => 0]));

    expect(json_encode($this->getJson(route('admin.smart_imports.rows', $run->id))->assertOk()->json('records.0.reasons')))
        ->toContain('Curated shirt')
        ->toContain('Fresh shirt');
});

it('passes translations with apostrophes to the mapping scripts as encoded values', function (): void {
    config(['app.locale' => 'fr_FR']);

    $admin = $this->loginWithPermissions(permissions: [...SMART_IMPORT_VIEW, 'data_transfer.smart_imports.create']);
    $admin->forceFill(['ui_locale_id' => null])->save();

    $run = smartImportRun($admin, ['analysis' => ['columns' => [
        ['column' => 'sku', 'filled' => 1, 'distinct' => 1, 'samples' => ['A-1']],
        ['column' => 'Brand', 'filled' => 1, 'distinct' => 1, 'samples' => ['Acme']],
    ], 'sheets' => ['csv']]]);

    $newOnSave = trans('smart-import::app.mapping.new-on-save', [], 'fr_FR');

    expect($newOnSave)->toContain("'");

    $response = $this->get(route('admin.smart_imports.show', ['id' => $run->id, 'columns' => 1]))->assertOk();

    $response->assertSee('newOnSave: '.Js::from($newOnSave)->toHtml(), false)
        ->assertDontSee("'".$newOnSave."'", false)
        ->assertDontSee($newOnSave."'.replace", false);
});

it('renders the singular form of a counted message for a single item', function (): void {
    config(['app.locale' => 'fr_FR']);

    $admin = $this->loginWithPermissions(permissions: [...SMART_IMPORT_VIEW, 'data_transfer.smart_imports.create']);
    $admin->forceFill(['ui_locale_id' => null])->save();

    $run = smartImportRun($admin, ['analysis' => ['columns' => [
        ['column' => 'sku', 'filled' => 1, 'distinct' => 1, 'samples' => ['A-1']],
        ['column' => 'Brand', 'filled' => 1, 'distinct' => 1, 'samples' => ['Acme']],
    ], 'sheets' => ['csv']]]);

    $one = trans_choice('smart-import::app.mapping.constant', 1, [], 'fr_FR');

    expect($one)->toEndWith('1 colonne');

    $this->get(route('admin.smart_imports.show', ['id' => $run->id, 'columns' => 1]))->assertOk()
        ->assertSee($one);
});

it('leaves the mapping editable when its check or worksheet cannot be queued', function (bool $changeSheet): void {
    $run = smartImportRun($this->loginWithPermissions('all'));
    $url = route('admin.smart_imports.mapping', $run->id);
    $input = [
        'columns' => ['sku'], 'family' => 'default', 'channel' => 'default', 'locale' => 'en_US',
        'matched' => ['family' => 'default'], 'complete' => 1,
        ...($changeSheet ? ['sheet' => 'csv'] : []),
    ];
    Bus::shouldReceive('dispatch')->once()->andThrow(new RuntimeException('unavailable'));

    $this->putJson($url, $input)->assertServerError();

    expect($run->refresh()->state)->toBe(RunState::NeedsReview)
        ->and($run->isEditable())->toBeTrue();
    Bus::fake();
    $this->putJson($url, $input)->assertOk();
    Bus::assertDispatched($changeSheet ? AnalyseRun::class : CheckRun::class);
})->with([false, true]);

it('retains the uploaded file and releases the busy state when analysis cannot be queued', function (): void {
    $admin = $this->loginWithPermissions('all');
    Bus::shouldReceive('dispatch')->once()->andThrow(new RuntimeException('unavailable'));

    $this->postJson(route('admin.smart_imports.store'), [
        'file' => UploadedFile::fake()->createWithContent('queue.csv', "sku,name\nA-1,Shirt\n"),
    ])->assertServerError();

    $run = SmartImportRun::query()->where('admin_id', $admin->id)->sole();
    expect($run->state)->toBe(RunState::Failed);
    Storage::disk('private')->assertExists($run->file_path);
});

it('preserves a review already claimed by a worker when the queue acknowledgement fails', function (): void {
    $run = smartImportRun($this->loginWithPermissions('all'));
    Bus::shouldReceive('dispatch')->once()->andReturnUsing(function (CheckRun $job): never {
        $job->run->increment('chain');

        throw new RuntimeException('unavailable');
    });

    $this->putJson(route('admin.smart_imports.mapping', $run->id), [
        'columns' => ['sku'], 'family' => 'default', 'channel' => 'default', 'locale' => 'en_US',
        'matched' => ['family' => 'default'], 'complete' => 1,
    ])->assertServerError();

    expect($run->refresh()->state)->toBe(RunState::Checking);
});
