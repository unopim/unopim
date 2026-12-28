<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Attribute\Models\AttributeFamilyGroupMapping;
use Webkul\Attribute\Models\AttributeFamilyProxy;
use Webkul\Attribute\Models\AttributeGroup;
use Webkul\Attribute\Models\AttributeGroupProxy;
use Webkul\Category\Models\Category;
use Webkul\Core\Helpers\Database\DatabaseSequenceHelper;
use Webkul\Core\Models\Channel;
use Webkul\Core\Models\Currency;
use Webkul\Core\Models\Locale;
use Webkul\HistoryControl\Services\BaselineHistory;
use Webkul\Installer\Database\Seeders\DatabaseSeeder as InstallerSeeder;
use Webkul\Measurement\Models\MeasurementFamily;
use Webkul\Measurement\Models\MeasurementFamilyProxy;
use Webkul\Measurement\Models\MeasurementFamilyTranslation;
use Webkul\Measurement\Models\MeasurementUnit;
use Webkul\Product\Models\Product;
use Webkul\Product\Models\ProductProxy;
use Webkul\Publication\Models\Publication;
use Webkul\Publication\Models\PublicationProxy;
use Webkul\User\Models\Admin;
use Webkul\User\Models\AdminProxy;
use Webkul\User\Models\Role;
use Webkul\User\Models\RoleProxy;
use Webkul\Webhook\Models\Webhook;

beforeEach(function (): void {
    DatabaseSequenceHelper::fixSequences(['admins', 'attributes', 'categories', 'products']);
});

/**
 * The seeded record of each history entity checked by these tests, as [history tag, id].
 *
 * @return array<string, array{0: string, 1: int}>
 */
function seededHistoryEntities(): array
{
    return [
        'attribute group'  => ['attributeGroup', AttributeGroup::query()->where('code', 'general')->value('id')],
        'attribute'        => ['attribute', DB::table('attributes')->where('code', 'sku')->value('id')],
        'attribute family' => ['attributeFamily', AttributeFamily::query()->where('code', 'default')->value('id')],
        'category'         => ['category', Category::query()->whereNull('parent_id')->orderBy('id')->value('id')],
        'channel'          => ['channel', Channel::query()->where('code', 'default')->value('id')],
        'currency'         => ['currency', Currency::query()->orderBy('id')->value('id')],
        'locale'           => ['locale', Locale::query()->where('code', 'en_US')->value('id')],
        'role'             => ['role', Role::query()->orderBy('id')->value('id')],
        'magic prompt'     => ['magicPrompt', DB::table('magic_ai_prompts')->orderBy('id')->value('id')],
        'system prompt'    => ['magicSystemPrompt', DB::table('magic_ai_system_prompts')->orderBy('id')->value('id')],
    ];
}

it('gives every seeded entity a version 1 history entry', function (): void {
    DB::table('audits')->delete();

    $this->seed(InstallerSeeder::class);

    foreach (seededHistoryEntities() as $label => [$tag, $id]) {
        $versions = DB::table('audits')
            ->where('tags', $tag)
            ->where('history_id', $id)
            ->distinct()
            ->pluck('version_id')
            ->all();

        expect($versions)->toBe([1], "{$label} #{$id} should have exactly one baseline version");
    }
});

it('records the seeded translations in the same baseline version', function (): void {
    DB::table('audits')->delete();

    $this->seed(InstallerSeeder::class);

    $groupId = AttributeGroup::query()->where('code', 'general')->value('id');

    $audits = DB::table('audits')->where('tags', 'attributeGroup')->where('history_id', $groupId)->get();

    expect($audits->pluck('event')->unique()->all())->toBe(['created'])
        ->and($audits->pluck('auditable_type')->unique()->sort()->values()->all())->toContain(AttributeGroup::class)
        ->and($audits->pluck('version_id')->unique()->all())->toBe([1])
        ->and($audits->contains(fn (stdClass $audit): bool => str_contains((string) $audit->new_values, 'General')))->toBeTrue();
});

it('does not add history to entities that already have it or when the seeder runs again', function (): void {
    DB::table('audits')->delete();

    $this->seed(InstallerSeeder::class);

    $group = AttributeGroup::query()->where('code', 'general')->firstOrFail();

    $this->travel(1)->minute();

    $group->translate('en_US')->update(['name' => 'General Information']);

    $before = DB::table('audits')->count();

    $this->seed(InstallerSeeder::class);

    expect(DB::table('audits')->count())->toBe($before)
        ->and(DB::table('audits')->where('tags', 'attributeGroup')->where('history_id', $group->id)->max('version_id'))->toBe(2);
});

it('lists the baseline version on the history page of a default attribute group', function (): void {
    DB::table('audits')->delete();

    $this->seed(InstallerSeeder::class);

    $this->loginAsAdmin();

    $groupId = AttributeGroup::query()->where('code', 'general')->value('id');

    $this->getJson(route('admin.history.index', ['attributeGroup', $groupId]), ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('records.0.version_id', 1);

    $history = $this->getJson(route('admin.history.version.view', ['attributeGroup', $groupId, 1]))
        ->assertOk()
        ->json('versionHistory');

    expect($history)->toHaveKey('Name (en_US)')
        ->and(array_filter(array_keys($history), fn (string $key): bool => str_ends_with($key, ': id') || str_ends_with($key, ': attribute_group_id') || str_ends_with($key, ': locale')))->toBe([]);
});

it('leaves administrators to the installer step that names them', function (): void {
    DB::table('audits')->delete();

    $this->seed(InstallerSeeder::class);

    expect(DB::table('audits')->where('tags', 'admin')->exists())->toBeFalse();
});

it('records the administrator named in the installer, without credentials', function (): void {
    $marker = storage_path('installed');
    $markerContents = file_exists($marker) ? file_get_contents($marker) : null;

    try {
        config(['app.url' => 'http://localhost']);
        URL::forceRootUrl('http://localhost');

        if ($markerContents !== null) {
            unlink($marker);
        }

        DB::table('core_config')->where('code', 'installer.installed')->delete();
        DB::table('audits')->delete();

        $this->seed(InstallerSeeder::class);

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
    } finally {
        if ($markerContents !== null) {
            file_put_contents($marker, $markerContents);
        }
    }

    $audits = DB::table('audits')->where('tags', 'admin')->where('history_id', 1)->get();

    expect($audits)->toHaveCount(1)
        ->and($audits->first()->version_id)->toBe(1)
        ->and((string) $audits->first()->new_values)->toContain('Real Admin')->toContain('realadmin@example.com');

    foreach (['password', 'api_token', 'remember_token', 'sso_identifier'] as $field) {
        expect((string) $audits->first()->new_values)->not->toContain('"'.$field.'"');
    }
});

it('records the first history version of a user created from the console', function (): void {
    $this->artisan('unopim:user:create', [
        '--name'      => 'Console User',
        '--email'     => 'console.user@example.com',
        '--password'  => 'securepassword',
        '--ui_locale' => 'en_US',
        '--timezone'  => 'UTC',
        '--admin'     => true,
    ])->assertExitCode(0);

    $userId = Admin::query()->where('email', 'console.user@example.com')->value('id');

    expect(DB::table('audits')->where('tags', 'admin')->where('history_id', $userId)->pluck('version_id')->all())->toBe([1]);
});

it('records the group mappings of the default family in its baseline version', function (): void {
    DB::table('audits')->delete();

    $this->seed(InstallerSeeder::class);

    $family = AttributeFamily::query()->where('code', 'default')->firstOrFail();

    $mappingIds = DB::table('attribute_family_group_mappings')->where('attribute_family_id', $family->id)->pluck('id');

    $audits = DB::table('audits')->where('tags', 'attributeFamily')->where('history_id', $family->id)->get();

    expect($mappingIds)->not->toBeEmpty()
        ->and($audits->pluck('version_id')->unique()->all())->toBe([1])
        ->and($audits->where('auditable_type', AttributeFamilyGroupMapping::class)->pluck('auditable_id')->sort()->values()->all())
        ->toBe($mappingIds->sort()->values()->all());
});

it('identifies repeated family fields by locale and group code in the first history version', function (): void {
    $family = AttributeFamily::query()->where('code', 'default')->firstOrFail();

    DB::table('attribute_family_translations')->updateOrInsert(
        ['attribute_family_id' => $family->id, 'locale' => 'fr_FR'],
        ['name' => 'Par défaut'],
    );

    DB::table('audits')->where('tags', 'attributeFamily')->where('history_id', $family->id)->delete();
    app(BaselineHistory::class)->recordMissing([AttributeFamilyProxy::class]);

    $this->loginAsAdmin();
    $history = $this->getJson(route('admin.history.version.view', ['attributeFamily', $family->id, 1]))
        ->assertOk()->json('versionHistory');

    expect($history['Name (en_US)']['new'])->toBe(trans('installer::app.seeders.attribute.attribute-families.default', [], 'en_US'))
        ->and($history['Name (fr_FR)']['new'])->toBe('Par défaut')
        ->and($history)->not->toHaveKeys([
            'default (en_US): id',
            'default (en_US): attribute_family_id',
            'default (en_US): locale',
            'default (fr_FR): id',
            'default (fr_FR): attribute_family_id',
            'default (fr_FR): locale',
        ])
        ->and($history['general: position']['name'])->toBe('general: position')
        ->and(array_column($history, 'key'))->toHaveCount(count($history))
        ->and(array_unique(array_column($history, 'key')))->toHaveCount(count($history));
});

it('distinguishes conversion steps even when two have the same operation and value', function (): void {
    $unit = MeasurementUnit::query()->where('code', 'FAHRENHEIT')->firstOrFail();
    $unit->conversions()->create(['operator' => 'add', 'value' => '32', 'position' => 3]);

    DB::table('audits')->where('tags', 'Measurement')->where('history_id', $unit->measurement_family_id)->delete();
    app(BaselineHistory::class)->recordMissing([MeasurementFamilyProxy::class]);

    $this->loginAsAdmin();
    $history = $this->getJson(route('admin.history.version.view', ['Measurement', $unit->measurement_family_id, 1]))
        ->assertOk()->json('versionHistory');

    expect($history['FAHRENHEIT (Multiply 1.8): operator']['new'])->toBe('mul')
        ->and($history['FAHRENHEIT (Add 32): value']['name'])->toBe('FAHRENHEIT (Add 32): value')
        ->and($history['FAHRENHEIT (Add 32) (2): value']['key'])->not->toBe($history['FAHRENHEIT (Add 32): value']['key']);
});

it('records the labels and units of a measurement family in its baseline version', function (): void {
    DB::table('audits')->delete();

    app(BaselineHistory::class)->recordMissing([MeasurementFamilyProxy::class]);

    $family = MeasurementFamily::query()->whereHas('units')->whereHas('translations')->orderBy('id')->firstOrFail();

    $audits = DB::table('audits')->where('tags', 'Measurement')->where('history_id', $family->id)->get();

    expect($audits->pluck('version_id')->unique()->all())->toBe([1])
        ->and($audits->pluck('auditable_type')->unique()->all())->toContain(
            MeasurementFamily::class,
            MeasurementFamilyTranslation::class,
            MeasurementUnit::class,
        )
        ->and($audits->where('auditable_type', MeasurementUnit::class)->count())->toBe($family->units()->count());
});

it('shows every unit of a measurement family in its baseline version view', function (): void {
    DB::table('audits')->delete();

    app(BaselineHistory::class)->recordMissing([MeasurementFamilyProxy::class]);

    $family = MeasurementFamily::query()->has('units', '>', 1)->orderBy('id')->firstOrFail();

    $this->loginAsAdmin();

    $history = $this->getJson(route('admin.history.version.view', ['Measurement', $family->id, 1]))
        ->assertOk()
        ->json('versionHistory');

    foreach ($family->units()->with('translations')->get() as $unit) {
        expect($history)->toHaveKey("{$unit->code}: code")
            ->and($history["{$unit->code}: code"]['new'])->toBe($unit->code)
            ->and($history["{$unit->code}: symbol"]['new'])->toBe($unit->symbol);

        foreach ($unit->translations->filter(fn ($translation): bool => filled($translation->label)) as $translation) {
            expect($history["{$unit->code}: Unit Label ({$translation->locale})"]['new'])->toBe($translation->label);
        }
    }
});

it('dates the baseline version from the last update of the record', function (): void {
    DB::table('audits')->delete();

    $roleId = Role::query()->orderBy('id')->value('id');

    DB::table('roles')->where('id', $roleId)->update([
        'created_at' => '2020-01-01 00:00:00',
        'updated_at' => '2024-06-15 10:30:00',
    ]);

    app(BaselineHistory::class)->recordMissing([RoleProxy::class]);

    $dates = DB::table('audits')->where('tags', 'role')->where('history_id', $roleId)->pluck('created_at');

    expect($dates)->not->toBeEmpty()
        ->and($dates->map(fn (string $date): string => substr($date, 0, 19))->unique()->all())->toBe(['2024-06-15 10:30:00']);
});

it('lets every package append its models to a plain configuration list', function (): void {
    expect(config('history.baseline_models'))->toBeList()
        ->toContain(AttributeGroupProxy::class, MeasurementFamilyProxy::class, AdminProxy::class, Webhook::class, ProductProxy::class, PublicationProxy::class);
});

it('backfills products and publications on an existing install through the console command', function (): void {
    $publication = Publication::factory()->create();

    DB::table('audits')->whereIn('tags', ['product', 'publication'])->delete();

    $this->artisan('unopim:history:baseline')->assertSuccessful();

    expect(DB::table('audits')->where('tags', 'product')->where('history_id', $publication->product_id)->value('version_id'))->toBe(1)
        ->and(DB::table('audits')->where('tags', 'publication')->where('history_id', $publication->id)->value('version_id'))->toBe(1);
});

it('still knows every package model when the configuration was cached without them', function (): void {
    config()->set('history', []);

    DB::table('audits')->delete();

    $baselineHistory = app(BaselineHistory::class);

    $groupId = AttributeGroup::query()->where('code', 'general')->value('id');

    expect($baselineHistory->models())->toContain(AttributeGroupProxy::class, MeasurementFamilyProxy::class)
        ->and($baselineHistory->recordMissing())->toBeGreaterThan(0)
        ->and(DB::table('audits')->where('tags', 'attributeGroup')->where('history_id', $groupId)->exists())->toBeTrue();
});

it('records a readable first version of a product and a publication written straight to the database', function (): void {
    $publication = Publication::factory()->create();
    $product = Product::query()->findOrFail($publication->product_id);

    DB::table('audits')->whereIn('tags', ['product', 'publication'])->delete();

    app(BaselineHistory::class)->recordMissing([ProductProxy::class, PublicationProxy::class]);

    $productAudit = DB::table('audits')->where('tags', 'product')->where('history_id', $product->id)->sole();
    $publicationAudit = DB::table('audits')->where('tags', 'publication')->where('history_id', $publication->id)->sole();

    expect($productAudit->event)->toBe('created')
        ->and($productAudit->version_id)->toBe(1)
        ->and((string) $productAudit->new_values)->toContain($product->sku)
        ->and($publicationAudit->version_id)->toBe(1)
        ->and((string) $publicationAudit->new_values)->toContain($publication->uuid);

    $this->loginAsAdmin();

    $this->getJson(route('admin.history.index', ['product', $product->id]), ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('records.0.version_id', 1);
});

it('backfills the baseline on an existing install through the console command', function (): void {
    DB::table('audits')->delete();

    $this->artisan('unopim:history:baseline')->assertSuccessful();

    $groupId = AttributeGroup::query()->where('code', 'general')->value('id');

    expect(DB::table('audits')->where('tags', 'attributeGroup')->where('history_id', $groupId)->exists())->toBeTrue();

    $before = DB::table('audits')->count();

    $this->artisan('unopim:history:baseline')
        ->expectsOutput(trans('installer::app.history-baseline.recorded', ['count' => 0]))
        ->assertSuccessful();

    expect(DB::table('audits')->count())->toBe($before);
});
