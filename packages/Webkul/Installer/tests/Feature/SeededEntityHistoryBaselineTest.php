<?php

use Illuminate\Support\Facades\DB;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Attribute\Models\AttributeGroup;
use Webkul\Category\Models\Category;
use Webkul\Core\Helpers\Database\DatabaseSequenceHelper;
use Webkul\Core\Models\Channel;
use Webkul\Core\Models\Currency;
use Webkul\Core\Models\Locale;
use Webkul\Installer\Database\Seeders\DatabaseSeeder as InstallerSeeder;
use Webkul\User\Models\Role;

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
        ->and($audits->contains(fn ($audit): bool => str_contains((string) $audit->new_values, 'General')))->toBeTrue();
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
});

it('keeps credentials out of the baseline history of seeded administrators', function (): void {
    DB::table('audits')->delete();

    $this->seed(InstallerSeeder::class);

    $adminAudits = DB::table('audits')->where('tags', 'admin')->pluck('new_values');

    expect($adminAudits)->not->toBeEmpty();

    foreach ($adminAudits as $values) {
        foreach (['password', 'api_token', 'remember_token', 'sso_identifier'] as $field) {
            expect((string) $values)->not->toContain('"'.$field.'"');
        }
    }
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
