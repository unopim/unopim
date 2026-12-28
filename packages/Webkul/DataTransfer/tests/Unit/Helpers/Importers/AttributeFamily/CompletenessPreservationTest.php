<?php

use Illuminate\Support\Facades\DB;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Core\Models\Channel;
use Webkul\DataTransfer\Helpers\Importers\AttributeFamily\Importer;
use Webkul\DataTransfer\Helpers\Importers\AttributeFamily\Storage;
use Webkul\DataTransfer\Models\JobTrack;

/**
 * Import one row per attribute code for the family, with the given completeness value for each.
 *
 * @param  array<string, ?string>  $completenessByAttribute
 */
function importFamilyRows(AttributeFamily $family, array $completenessByAttribute): void
{
    $storage = app(Storage::class);
    $storage->load([$family->code]);

    $importer = app()->make(Importer::class, ['attributeFamilyStorage' => $storage]);
    $importer->setImport(JobTrack::factory()->create());

    $families = [];

    foreach ($completenessByAttribute as $attributeCode => $completeness) {
        $row = [
            'code'            => $family->code,
            'locale'          => 'en_US',
            'name'            => $family->name,
            'attribute_group' => $family->familyGroups->first()->code,
            'attributes'      => $attributeCode,
        ];

        if ($completeness !== null) {
            $row['completeness'] = $completeness;
        }

        $importer->prepareAttributeFamilies($row, $families);
    }

    $importer->saveAttributeFamilies($families);
}

/**
 * Return the channel ids of the family's completeness settings.
 */
function familyCompletenessChannels(AttributeFamily $family, string $attributeCode = 'sku'): array
{
    return DB::table('completeness_settings')
        ->where('family_id', $family->id)
        ->where('attribute_id', DB::table('attributes')->where('code', $attributeCode)->value('id'))
        ->pluck('channel_id')
        ->all();
}

beforeEach(function (): void {
    $this->family = AttributeFamily::factory()->withRequiredAttributes()->create();
    $this->channel = core()->getDefaultChannel();

    DB::table('completeness_settings')->insert([
        'family_id'    => $this->family->id,
        'attribute_id' => DB::table('attributes')->where('code', 'sku')->value('id'),
        'channel_id'   => $this->channel->id,
    ]);
});

it('keeps the family completeness settings when the file has no completeness values', function (?string $completeness): void {
    importFamilyRows($this->family, ['sku' => $completeness]);

    expect(familyCompletenessChannels($this->family))->toBe([$this->channel->id]);
})->with([
    'empty completeness column' => [''],
    'no completeness column'    => [null],
]);

it('still replaces the family completeness settings when the file has completeness values', function (): void {
    $otherChannel = Channel::factory()->create();

    importFamilyRows($this->family, ['sku' => $otherChannel->code]);

    expect(familyCompletenessChannels($this->family))->toBe([$otherChannel->id]);
});

it('clears a blank attribute when another attribute of the family has completeness values', function (): void {
    $other = Attribute::factory()->create();

    importFamilyRows($this->family, ['sku' => '', $other->code => $this->channel->code]);

    expect(familyCompletenessChannels($this->family))->toBe([])
        ->and(familyCompletenessChannels($this->family, $other->code))->toBe([$this->channel->id]);
});

it('removes the settings of an attribute the file drops from the family', function (): void {
    importFamilyRows($this->family, [Attribute::factory()->create()->code => null]);

    expect(familyCompletenessChannels($this->family))->toBe([]);
});
