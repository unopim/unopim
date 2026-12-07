<?php

use Illuminate\Support\Str;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Attribute\Models\AttributeFamilyGroupMapping;
use Webkul\Attribute\Models\AttributeGroup;

beforeEach(function (): void {
    $this->headers = $this->getAuthenticationHeaders();
});

/**
 * Create an attribute of the given type with a random code.
 */
function apiDisplayAttribute(string $type): Attribute
{
    return Attribute::factory()->create(['code' => $type.'_'.Str::lower(Str::random(8)), 'type' => $type]);
}

/**
 * Create a family holding the given attributes in one group.
 *
 * @param  array<int, Attribute>  $attributes
 */
function apiDisplayFamily(array $attributes = []): AttributeFamily
{
    $family = AttributeFamily::factory()->create();

    AttributeFamily::factory()->linkAttributeGroupToFamily($family);

    if ($attributes !== []) {
        AttributeFamily::factory()->linkAttributesToFamily($family->refresh(), collect($attributes));
    }

    return $family->refresh();
}

/**
 * Describe a family's current groups the way an API update sends them, so the update keeps them.
 *
 * @return array<int, array{code: string, position: int, custom_attributes: array<int, array{code: string, position: int}>}>
 */
function apiDisplayGroups(AttributeFamily $family): array
{
    $mappings = $family->attributeFamilyGroupMappings()->with('customAttributes')->get();

    $groupCodes = AttributeGroup::whereIn('id', $mappings->pluck('attribute_group_id'))->pluck('code', 'id');

    return $mappings
        ->map(fn (AttributeFamilyGroupMapping $mapping): array => [
            'code'              => $groupCodes[$mapping->attribute_group_id],
            'position'          => (int) $mapping->position,
            'custom_attributes' => $mapping->customAttributes->values()->map(fn (Attribute $attribute, int $index): array => [
                'code'     => $attribute->code,
                'position' => $index + 1,
            ])->all(),
        ])
        ->all();
}

it('sets and returns the title and image attributes of a family by code', function (): void {
    $title = apiDisplayAttribute('text');
    $image = apiDisplayAttribute('image');

    $family = apiDisplayFamily([$title, $image]);

    $this->withHeaders($this->headers)->json('PATCH', route('admin.api.families.patch', ['code' => $family->code]), [
        'attribute_groups' => apiDisplayGroups($family),
        'title_attribute'  => $title->code,
        'image_attribute'  => $image->code,
    ])->assertOk();

    expect((int) $family->refresh()->title_attribute_id)->toBe($title->id)
        ->and((int) $family->image_attribute_id)->toBe($image->id);

    $this->withHeaders($this->headers)->json('GET', route('admin.api.families.get', ['code' => $family->code]))
        ->assertOk()
        ->assertJsonFragment(['title_attribute' => $title->code, 'image_attribute' => $image->code]);

    $this->withHeaders($this->headers)->json('PATCH', route('admin.api.families.patch', ['code' => $family->code]), [
        'attribute_groups' => apiDisplayGroups($family),
        'title_attribute'  => null,
    ])->assertOk();

    expect($family->refresh()->title_attribute_id)->toBeNull()
        ->and((int) $family->image_attribute_id)->toBe($image->id);
});

it('keeps the title and image attributes when an update leaves them out', function (): void {
    $title = apiDisplayAttribute('text');

    $family = apiDisplayFamily([$title]);

    $family->forceFill(['title_attribute_id' => $title->id])->save();

    $this->withHeaders($this->headers)->json('PUT', route('admin.api.families.update', ['code' => $family->code]), [
        'attribute_groups' => apiDisplayGroups($family),
        'labels'           => ['en_US' => 'Renamed'],
    ])->assertOk();

    expect((int) $family->refresh()->title_attribute_id)->toBe($title->id);
});

it('clears the title attribute when an update takes it out of the family', function (): void {
    $title = apiDisplayAttribute('text');

    $family = apiDisplayFamily([$title]);

    $family->forceFill(['title_attribute_id' => $title->id])->save();

    $groups = array_map(fn (array $group): array => [...$group, 'custom_attributes' => []], apiDisplayGroups($family));

    $this->withHeaders($this->headers)->json('PUT', route('admin.api.families.update', ['code' => $family->code]), [
        'attribute_groups' => $groups,
    ])->assertOk();

    expect($family->refresh()->title_attribute_id)->toBeNull();
});

it('lists the title and image attributes of every family', function (): void {
    $title = apiDisplayAttribute('text');

    $family = apiDisplayFamily([$title]);

    $family->forceFill(['title_attribute_id' => $title->id])->save();

    $records = collect($this->withHeaders($this->headers)
        ->json('GET', route('admin.api.families.index', ['limit' => 100, 'filters' => json_encode(['code' => [['operator' => '=', 'value' => $family->code]]])]))
        ->assertOk()
        ->json('data'));

    expect($records->firstWhere('code', $family->code))
        ->toMatchArray(['title_attribute' => $title->code, 'image_attribute' => null]);
});

it('rejects a title or image attribute of the wrong type over the api', function (): void {
    $wrongTitle = apiDisplayAttribute('image');
    $wrongImage = apiDisplayAttribute('text');

    $family = apiDisplayFamily([$wrongTitle, $wrongImage]);

    $this->withHeaders($this->headers)->json('PATCH', route('admin.api.families.patch', ['code' => $family->code]), [
        'title_attribute' => $wrongTitle->code,
        'image_attribute' => $wrongImage->code,
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['title_attribute', 'image_attribute']);

    expect($family->refresh()->title_attribute_id)->toBeNull();
});

it('rejects an attribute code that does not exist', function (): void {
    $family = apiDisplayFamily();

    $this->withHeaders($this->headers)->json('PATCH', route('admin.api.families.patch', ['code' => $family->code]), [
        'title_attribute' => 'missing_'.Str::lower(Str::random(8)),
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['title_attribute']);
});

it('rejects a title attribute that is not in the family', function (): void {
    $family = apiDisplayFamily();

    $outside = apiDisplayAttribute('text');

    $this->withHeaders($this->headers)->json('PATCH', route('admin.api.families.patch', ['code' => $family->code]), [
        'title_attribute' => $outside->code,
    ])->assertUnprocessable()
        ->assertJsonPath('errors.title_attribute.0', trans('validation.exists', ['attribute' => 'title attribute id']));

    expect($family->refresh()->title_attribute_id)->toBeNull();
});

it('ignores raw attribute ids sent over the api', function (): void {
    $title = apiDisplayAttribute('text');

    $family = apiDisplayFamily([$title]);

    $this->withHeaders($this->headers)->json('PATCH', route('admin.api.families.patch', ['code' => $family->code]), [
        'title_attribute_id' => $title->id,
    ])->assertOk();

    expect($family->refresh()->title_attribute_id)->toBeNull();
});

it('creates a family with a title attribute from its own groups', function (): void {
    $title = apiDisplayAttribute('text');

    $group = AttributeGroup::factory()->create();

    $code = 'api_display_'.Str::lower(Str::random(6));

    $this->withHeaders($this->headers)->json('POST', route('admin.api.families.store'), [
        'code'             => $code,
        'attribute_groups' => [
            ['code' => $group->code, 'position' => 1, 'custom_attributes' => [['code' => $title->code, 'position' => 1]]],
        ],
        'title_attribute' => $title->code,
    ])->assertCreated();

    expect((int) AttributeFamily::where('code', $code)->value('title_attribute_id'))->toBe($title->id);
});

it('creates no family when its title attribute is outside its groups', function (): void {
    $code = 'api_display_'.Str::lower(Str::random(6));

    $this->withHeaders($this->headers)->json('POST', route('admin.api.families.store'), [
        'code'            => $code,
        'title_attribute' => apiDisplayAttribute('text')->code,
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['title_attribute']);

    expect(AttributeFamily::where('code', $code)->exists())->toBeFalse();
});
