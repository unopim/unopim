<?php

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Completeness\Jobs\BulkProductCompletenessJob;
use Webkul\DataTransfer\Helpers\Importers\AttributeFamily\Importer;
use Webkul\DataTransfer\Helpers\Importers\AttributeFamily\Storage;
use Webkul\DataTransfer\Models\JobTrack;
use Webkul\DataTransfer\Models\JobTrackBatch;

/**
 * Family import row for the given attribute with the given completeness channels.
 */
function familyCompletenessRow(AttributeFamily $family, string $attribute, string $completeness): array
{
    return [
        'code'            => $family->code,
        'locale'          => 'en_US',
        'name'            => $family->name,
        'attribute_group' => $family->familyGroups->first()->code,
        'attributes'      => $attribute,
        'completeness'    => $completeness,
    ];
}

/**
 * Importer bound to an import started by the given admin.
 */
function familyCompletenessImporter(JobTrack $import, AttributeFamily $family): Importer
{
    $storage = app(Storage::class);
    $storage->load([$family->code]);

    return app()->make(Importer::class, ['attributeFamilyStorage' => $storage])->setImport($import);
}

/**
 * Import one row for the family's sku attribute with the given completeness channels.
 */
function importFamilyCompleteness(JobTrack $import, AttributeFamily $family, string $completeness): void
{
    $importer = familyCompletenessImporter($import, $family);

    $families = [];

    $importer->prepareAttributeFamilies(familyCompletenessRow($family, 'sku', $completeness), $families);

    $importer->saveAttributeFamilies($families);
}

/**
 * Family ids of the dispatched completeness jobs.
 */
function dispatchedCompletenessFamilyIds(): array
{
    return Bus::dispatched(BulkProductCompletenessJob::class)
        ->map(fn (BulkProductCompletenessJob $job): ?int => (fn (): ?int => $this->familyId)->call($job))
        ->all();
}

beforeEach(function (): void {
    Bus::fake([BulkProductCompletenessJob::class]);

    $this->attribute = Attribute::factory()->create(['is_required' => 1]);
    $this->family = AttributeFamily::factory()->withRequiredAttributes($this->attribute)->create();
    $this->skuId = DB::table('attributes')->where('code', 'sku')->value('id');
    $this->channel = core()->getDefaultChannel();
    $this->adminId = DB::table('admins')->value('id');
    $this->import = JobTrack::factory()->create(['user_id' => $this->adminId]);
});

it('recalculates the family completeness when the import changes its completeness settings', function (): void {
    importFamilyCompleteness($this->import, $this->family, $this->channel->code);

    expect(DB::table('completeness_settings')->where('family_id', $this->family->id)->pluck('attribute_id')->all())
        ->toBe([$this->skuId])
        ->and(dispatchedCompletenessFamilyIds())->toBe([$this->family->id]);

    Bus::assertDispatched(
        BulkProductCompletenessJob::class,
        fn (BulkProductCompletenessJob $job): bool => (fn (): ?int => $this->userId)->call($job) === $this->adminId
    );
});

it('recalculates the family completeness when the import drops an existing setting', function (): void {
    DB::table('completeness_settings')->insert([
        ['family_id' => $this->family->id, 'attribute_id' => $this->skuId, 'channel_id' => $this->channel->id],
        ['family_id' => $this->family->id, 'attribute_id' => $this->attribute->id, 'channel_id' => $this->channel->id],
    ]);

    importFamilyCompleteness($this->import, $this->family, '');

    expect(DB::table('completeness_settings')->where('family_id', $this->family->id)->pluck('attribute_id')->all())
        ->toBe([$this->skuId])
        ->and(dispatchedCompletenessFamilyIds())->toBe([$this->family->id]);
});

it('does not recalculate the family completeness when the import leaves its settings unchanged', function (): void {
    DB::table('completeness_settings')->insert([
        'family_id'    => $this->family->id,
        'attribute_id' => $this->skuId,
        'channel_id'   => $this->channel->id,
    ]);

    importFamilyCompleteness($this->import, $this->family, $this->channel->code);

    expect(dispatchedCompletenessFamilyIds())->toBe([]);
});

it('keeps every completeness setting of a family whose rows span two import batches', function (): void {
    $batches = collect([
        familyCompletenessRow($this->family, 'sku', $this->channel->code),
        familyCompletenessRow($this->family, $this->attribute->code, $this->channel->code),
    ])->map(fn (array $row): JobTrackBatch => JobTrackBatch::factory()->create([
        'job_track_id' => $this->import->id,
        'state'        => 'pending',
        'data'         => [$row],
    ]));

    foreach ($batches as $batch) {
        familyCompletenessImporter($this->import, $this->family)->importBatch($batch);
    }

    expect(DB::table('completeness_settings')->where('family_id', $this->family->id)->orderBy('attribute_id')->pluck('attribute_id')->all())
        ->toBe(collect([$this->skuId, $this->attribute->id])->sort()->values()->all())
        ->and(dispatchedCompletenessFamilyIds())->toBe([$this->family->id]);
});
