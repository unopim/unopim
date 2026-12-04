<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Attribute\Models\AttributeGroup;
use Webkul\Completeness\Jobs\BulkProductCompletenessJob;
use Webkul\Completeness\Repositories\CompletenessSettingsRepository;
use Webkul\Core\Models\Channel;

beforeEach(function () {
    $this->loginAsAdmin();
});

it('should return completeness datagrid json for a family', function () {
    $family = AttributeFamily::factory()->create();

    $response = $this->getJson(route('admin.catalog.families.completeness.edit', $family->id));

    $response->assertOk()
        ->assertJsonStructure([
            'records',
            'columns',
        ]);
});

it('should insert and delete completeness settings on update', function (): void {
    Queue::fake();

    [$family, [$attributeId]] = familyWithAttributes('upd_', 1);
    $attribute = Attribute::find($attributeId);

    $channel1 = Channel::factory()->create(['code' => 'ch1']);
    $channel2 = Channel::factory()->create(['code' => 'ch2']);

    app(CompletenessSettingsRepository::class)->create([
        'family_id'    => $family->id,
        'attribute_id' => $attribute->id,
        'channel_id'   => $channel2->id,
    ]);

    $payload = [
        'familyId'            => $family->id,
        'attributeId'         => $attribute->id,
        'channel_requirements'=> 'ch1',
    ];

    $this->postJson(route('admin.catalog.families.completeness.update'), $payload)
        ->assertOk()
        ->assertJsonFragment([
            'success' => true,
            'message' => trans('completeness::app.catalog.families.edit.completeness.update-success'),
        ]);

    $this->assertDatabaseHas('completeness_settings', [
        'family_id'    => $family->id,
        'attribute_id' => $attribute->id,
        'channel_id'   => $channel1->id,
    ]);

    $this->assertDatabaseMissing('completeness_settings', [
        'family_id'    => $family->id,
        'attribute_id' => $attribute->id,
        'channel_id'   => $channel2->id,
    ]);

    Queue::assertPushed(BulkProductCompletenessJob::class, function (BulkProductCompletenessJob $job) use ($family): bool {
        return $job->uniqueId() === 'completeness-job-'.$family->id;
    });
});

it('should apply channel requirements across multiple attributes on mass update', function (): void {
    Queue::fake();

    [$family, [$attribute1Id, $attribute2Id]] = familyWithAttributes('mass_', 2);
    $attribute1 = Attribute::find($attribute1Id);
    $attribute2 = Attribute::find($attribute2Id);

    $channel = Channel::factory()->create(['code' => 'mass_ch']);

    $payload = [
        'familyId'            => $family->id,
        'indices'             => [$attribute1->id, $attribute2->id],
        'channel_requirements'=> 'mass_ch',
    ];

    $this->postJson(route('admin.catalog.families.completeness.mass_update'), $payload)
        ->assertOk()
        ->assertJsonFragment([
            'success' => true,
            'message' => trans('completeness::app.catalog.families.edit.completeness.mass-update-success'),
        ]);

    foreach ([$attribute1->id, $attribute2->id] as $attrId) {
        $this->assertDatabaseHas('completeness_settings', [
            'family_id'    => $family->id,
            'attribute_id' => $attrId,
            'channel_id'   => $channel->id,
        ]);
    }

    Queue::assertPushed(BulkProductCompletenessJob::class, function (BulkProductCompletenessJob $job) use ($family): bool {
        return $job->uniqueId() === 'completeness-job-'.$family->id;
    });
});

it('should not dispatch job if mass update does not change any channel requirements', function (): void {
    Queue::fake();

    [$family, [$attribute1Id, $attribute2Id]] = familyWithAttributes('mass_', 2);
    $attribute1 = Attribute::find($attribute1Id);
    $attribute2 = Attribute::find($attribute2Id);

    $channel = Channel::factory()->create(['code' => 'unchanged_mass']);

    foreach ([$attribute1, $attribute2] as $attr) {
        app(CompletenessSettingsRepository::class)->create([
            'family_id'    => $family->id,
            'attribute_id' => $attr->id,
            'channel_id'   => $channel->id,
        ]);
    }

    $payload = [
        'familyId'            => $family->id,
        'indices'             => [$attribute1->id, $attribute2->id],
        'channel_requirements'=> 'unchanged_mass', // same as existing
    ];

    $this->postJson(route('admin.catalog.families.completeness.mass_update'), $payload)
        ->assertOk();

    Queue::assertNotPushed(BulkProductCompletenessJob::class);
});

it('should dispatch job when a completeness setting is deleted via update', function (): void {
    Queue::fake();

    [$family, [$attributeId]] = familyWithAttributes('keep_', 1);
    $attribute = Attribute::find($attributeId);

    $channel1 = Channel::factory()->create(['code' => 'keep']);
    $channel2 = Channel::factory()->create(['code' => 'delete_me']);

    $repo = app(CompletenessSettingsRepository::class);

    $repo->create([
        'family_id'    => $family->id,
        'attribute_id' => $attribute->id,
        'channel_id'   => $channel1->id,
    ]);

    $repo->create([
        'family_id'    => $family->id,
        'attribute_id' => $attribute->id,
        'channel_id'   => $channel2->id,
    ]);

    $payload = [
        'familyId'            => $family->id,
        'attributeId'         => $attribute->id,
        'channel_requirements'=> 'keep',
    ];

    $this->postJson(route('admin.catalog.families.completeness.update'), $payload)
        ->assertOk();

    Queue::assertPushed(BulkProductCompletenessJob::class, function (BulkProductCompletenessJob $job) use ($family): bool {
        return $job->uniqueId() === 'completeness-job-'.$family->id;
    });
});

it('should dispatch job when completeness settings are deleted via mass update', function (): void {
    Queue::fake();

    [$family, [$attribute1Id, $attribute2Id]] = familyWithAttributes('mass_', 2);
    $attribute1 = Attribute::find($attribute1Id);
    $attribute2 = Attribute::find($attribute2Id);

    $channelKeep = Channel::factory()->create(['code' => 'keep']);
    $channelDelete = Channel::factory()->create(['code' => 'delete_me']);

    $repo = app(CompletenessSettingsRepository::class);

    foreach ([$attribute1, $attribute2] as $attr) {
        $repo->create([
            'family_id'    => $family->id,
            'attribute_id' => $attr->id,
            'channel_id'   => $channelKeep->id,
        ]);
        $repo->create([
            'family_id'    => $family->id,
            'attribute_id' => $attr->id,
            'channel_id'   => $channelDelete->id,
        ]);
    }

    $payload = [
        'familyId'            => $family->id,
        'indices'             => [$attribute1->id, $attribute2->id],
        'channel_requirements'=> 'keep',
    ];

    $this->postJson(route('admin.catalog.families.completeness.mass_update'), $payload)
        ->assertOk();

    foreach ([$attribute1->id, $attribute2->id] as $attrId) {
        $this->assertDatabaseMissing('completeness_settings', [
            'family_id'    => $family->id,
            'attribute_id' => $attrId,
            'channel_id'   => $channelDelete->id,
        ]);
        $this->assertDatabaseHas('completeness_settings', [
            'family_id'    => $family->id,
            'attribute_id' => $attrId,
            'channel_id'   => $channelKeep->id,
        ]);
    }

    Queue::assertPushed(BulkProductCompletenessJob::class, function (BulkProductCompletenessJob $job) use ($family): bool {
        return $job->uniqueId() === 'completeness-job-'.$family->id;
    });
});

function familyWithAttributes(string $prefix, int $count): array
{
    $family = AttributeFamily::factory()->create();

    $mappingId = DB::table('attribute_family_group_mappings')->insertGetId([
        'attribute_family_id' => $family->id,
        'attribute_group_id'  => AttributeGroup::factory()->create()->id,
        'position'            => 1,
    ]);

    $attributeIds = collect(range(1, $count))->map(function (int $index) use ($prefix, $mappingId): int {
        $id = Attribute::factory()->create(['code' => $prefix.$index])->id;

        DB::table('attribute_group_mappings')->insert([
            'attribute_id'              => $id,
            'attribute_family_group_id' => $mappingId,
            'position'                  => $index,
        ]);

        return $id;
    })->all();

    return [$family, $attributeIds];
}

it('applies channel requirements to every attribute matching the filters when all matching are selected', function () {
    Queue::fake();

    [$family, $matching] = familyWithAttributes('selall_match_', 4);
    $unrelated = Attribute::factory()->create(['code' => 'selall_other_1'])->id;

    DB::table('attribute_group_mappings')->insert([
        'attribute_id'              => $unrelated,
        'attribute_family_group_id' => DB::table('attribute_family_group_mappings')->where('attribute_family_id', $family->id)->value('id'),
        'position'                  => 99,
    ]);

    $channel = Channel::factory()->create(['code' => 'selall_ch']);

    $this->postJson(route('admin.catalog.families.completeness.mass_update'), [
        'familyId'             => $family->id,
        'select_all'           => 1,
        'filters'              => ['code' => ['selall_match_']],
        'channel_requirements' => 'selall_ch',
    ])->assertOk()->assertJsonFragment(['success' => true]);

    expect(DB::table('completeness_settings')->where('family_id', $family->id)->where('channel_id', $channel->id)->whereIn('attribute_id', $matching)->count())->toBe(4)
        ->and(DB::table('completeness_settings')->where('family_id', $family->id)->where('attribute_id', $unrelated)->count())->toBe(0);
});

it('still requires an id list on completeness mass update when all matching are not selected', function () {
    $family = AttributeFamily::factory()->create();

    $this->postJson(route('admin.catalog.families.completeness.mass_update'), [
        'familyId'             => $family->id,
        'channel_requirements' => 'x',
    ])->assertUnprocessable()->assertJsonValidationErrors('indices');
});

it('rejects a mass update that includes an attribute from another family', function (): void {
    Queue::fake();

    [$familyA, [$ownAttribute]] = familyWithAttributes('own_', 1);
    [, [$foreignAttribute]] = familyWithAttributes('foreign_', 1);

    $channel = Channel::factory()->create(['code' => 'cross_family']);

    $this->postJson(route('admin.catalog.families.completeness.mass_update'), [
        'familyId'             => $familyA->id,
        'indices'              => [$ownAttribute, $foreignAttribute],
        'channel_requirements' => 'cross_family',
    ])->assertUnprocessable()->assertJsonValidationErrors('indices');

    foreach ([$ownAttribute, $foreignAttribute] as $attributeId) {
        $this->assertDatabaseMissing('completeness_settings', [
            'family_id'    => $familyA->id,
            'attribute_id' => $attributeId,
            'channel_id'   => $channel->id,
        ]);
    }

    Queue::assertNotPushed(BulkProductCompletenessJob::class);
});

it('rejects a single update for an attribute that is not in the family', function (): void {
    Queue::fake();

    [$family] = familyWithAttributes('single_own_', 1);
    [, [$foreignAttribute]] = familyWithAttributes('single_foreign_', 1);

    $channel = Channel::factory()->create(['code' => 'cross_single']);

    $this->postJson(route('admin.catalog.families.completeness.update'), [
        'familyId'             => $family->id,
        'attributeId'          => $foreignAttribute,
        'channel_requirements' => 'cross_single',
    ])->assertUnprocessable()->assertJsonValidationErrors('attributeId');

    $this->assertDatabaseMissing('completeness_settings', [
        'family_id'    => $family->id,
        'attribute_id' => $foreignAttribute,
        'channel_id'   => $channel->id,
    ]);

    Queue::assertNotPushed(BulkProductCompletenessJob::class);
});

it('answers 422 instead of a server error for nested ids on a mass update', function (): void {
    Queue::fake();

    [$family] = familyWithAttributes('nested_mass_', 1);

    Channel::factory()->create(['code' => 'nested_mass_ch']);

    $this->postJson(route('admin.catalog.families.completeness.mass_update'), [
        'familyId'             => $family->id,
        'indices'              => [[1]],
        'channel_requirements' => 'nested_mass_ch',
    ])->assertUnprocessable();

    Queue::assertNotPushed(BulkProductCompletenessJob::class);
});

it('answers 422 instead of a server error for a nested attribute id on a single update', function (): void {
    Queue::fake();

    [$family] = familyWithAttributes('nested_single_', 1);

    Channel::factory()->create(['code' => 'nested_single_ch']);

    $this->postJson(route('admin.catalog.families.completeness.update'), [
        'familyId'             => $family->id,
        'attributeId'          => [[1]],
        'channel_requirements' => 'nested_single_ch',
    ])->assertUnprocessable();

    Queue::assertNotPushed(BulkProductCompletenessJob::class);
});

it('rejects a boolean attribute id that the integer rule would save as 1', function (): void {
    Queue::fake();

    [$family] = familyWithAttributes('bool_id_', 1);

    $channel = Channel::factory()->create(['code' => 'bool_id_ch']);

    $this->postJson(route('admin.catalog.families.completeness.mass_update'), [
        'familyId'             => $family->id,
        'indices'              => [true],
        'channel_requirements' => 'bool_id_ch',
    ])->assertUnprocessable();

    $this->postJson(route('admin.catalog.families.completeness.update'), [
        'familyId'             => $family->id,
        'attributeId'          => true,
        'channel_requirements' => 'bool_id_ch',
    ])->assertUnprocessable();

    $this->assertDatabaseMissing('completeness_settings', ['family_id' => $family->id, 'channel_id' => $channel->id]);
});

it('drops the completeness settings of attributes whose whole group is removed from the family', function (): void {
    Queue::fake();

    [$family, [$attributeId]] = familyWithAttributes('grp_removed_', 1);

    $channel = Channel::factory()->create(['code' => 'grp_removed_ch']);

    app(CompletenessSettingsRepository::class)->create([
        'family_id'    => $family->id,
        'attribute_id' => $attributeId,
        'channel_id'   => $channel->id,
    ]);

    $this->put(route('admin.catalog.families.update', $family->id), [
        'code'             => $family->code,
        'attribute_groups' => [],
    ])->assertRedirect();

    $this->assertDatabaseMissing('completeness_settings', [
        'family_id'    => $family->id,
        'attribute_id' => $attributeId,
    ]);
});

it('keeps the completeness settings of an attribute in a removed group that a kept group still holds', function (): void {
    Queue::fake();

    [$family, [$attributeId]] = familyWithAttributes('grp_kept_', 1);

    $keptMappingId = DB::table('attribute_family_group_mappings')->insertGetId([
        'attribute_family_id' => $family->id,
        'attribute_group_id'  => AttributeGroup::factory()->create()->id,
        'position'            => 2,
    ]);

    DB::table('attribute_group_mappings')->insert([
        'attribute_id'              => $attributeId,
        'attribute_family_group_id' => $keptMappingId,
        'position'                  => 1,
    ]);

    $channel = Channel::factory()->create(['code' => 'grp_kept_ch']);

    app(CompletenessSettingsRepository::class)->create([
        'family_id'    => $family->id,
        'attribute_id' => $attributeId,
        'channel_id'   => $channel->id,
    ]);

    $this->put(route('admin.catalog.families.update', $family->id), [
        'code'                     => $family->code,
        'attribute_groups'         => [],
        'retained_group_mappings'  => (string) $keptMappingId,
    ])->assertRedirect();

    $this->assertDatabaseHas('completeness_settings', [
        'family_id'    => $family->id,
        'attribute_id' => $attributeId,
        'channel_id'   => $channel->id,
    ]);
});

it('answers a single update without a family or attribute with a validation error', function (): void {
    Queue::fake();

    $this->postJson(route('admin.catalog.families.completeness.update'), [
        'channel_requirements' => 'whatever',
    ])->assertUnprocessable()->assertJsonValidationErrors(['familyId', 'attributeId']);

    Queue::assertNotPushed(BulkProductCompletenessJob::class);
});

it('deletes settings saved for an attribute outside their family and keeps the rest', function (): void {
    [$family, [$own]] = familyWithAttributes('mig_own_', 1);
    [, [$foreign]] = familyWithAttributes('mig_foreign_', 1);

    $channel = Channel::factory()->create(['code' => 'mig_cleanup']);

    foreach ([$own, $foreign] as $attributeId) {
        DB::table('completeness_settings')->insert([
            'family_id'    => $family->id,
            'attribute_id' => $attributeId,
            'channel_id'   => $channel->id,
        ]);
    }

    (require base_path('packages/Webkul/Completeness/src/Database/Migrations/2026_11_26_120000_delete_completeness_settings_outside_their_family.php'))->up();

    expect(DB::table('completeness_settings')->where('family_id', $family->id)->pluck('attribute_id')->all())->toBe([$own]);
});
