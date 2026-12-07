<?php

use Webkul\Attribute\Models\Attribute;

use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function (): void {
    $this->loginAsAdmin();
});

it('rejects an unsupported or non-string type and creates no attribute', function (mixed $type): void {
    $code = 'bad_type_'.uniqid();

    postJson(route('admin.catalog.attributes.store'), ['code' => $code, 'type' => $type])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('type');

    expect(Attribute::where('code', $code)->exists())->toBeFalse();
})->with([
    'unknown string' => 'unknown',
    'empty string'   => '',
    'array'          => [['text']],
    'wrong case'     => 'TEXT',
    'boolean true'   => true,
    'integer'        => 1,
]);

it('still creates an attribute for every supported type', function (): void {
    foreach (array_keys(config('attribute_types')) as $type) {
        $code = 'ok_'.str_replace('-', '_', $type).'_'.uniqid();

        $payload = ['code' => $code, 'type' => $type];

        if (in_array($type, ['select', 'multiselect'], true)) {
            $payload['swatch_type'] = 'text';
        }

        if ($type === 'calculated') {
            $payload['formula'] = 'upper(sku)';
        }

        postJson(route('admin.catalog.attributes.store'), $payload)->assertStatus(302);

        expect(Attribute::where('code', $code)->value('type'))->toBe($type);
    }
});

it('rejects an unknown validation type on create and update', function (): void {
    postJson(route('admin.catalog.attributes.store'), ['code' => 'bad_val_'.uniqid(), 'type' => 'text', 'validation' => 'bogus'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('validation');

    $attribute = Attribute::factory()->create(['type' => 'text']);

    putJson(route('admin.catalog.attributes.update', $attribute->id), ['code' => $attribute->code, 'type' => 'text', 'validation' => 'bogus'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('validation');
});

it('stores the "none" validation choice as no validation on update', function (): void {
    $attribute = Attribute::factory()->create(['type' => 'text', 'validation' => 'number']);

    putJson(route('admin.catalog.attributes.update', $attribute->id), ['code' => $attribute->code, 'type' => 'text', 'validation' => 'none'])
        ->assertRedirect();

    expect($attribute->fresh()->validation)->toBeNull();
});

it('rejects a swatch type posted to the update of a non-select attribute', function (): void {
    $attribute = Attribute::factory()->create(['type' => 'text']);

    putJson(route('admin.catalog.attributes.update', $attribute->id), ['code' => $attribute->code, 'type' => 'select', 'swatch_type' => 'image'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('swatch_type');

    expect($attribute->fresh()->swatch_type)->toBeNull()
        ->and($attribute->fresh()->type)->toBe('text');
});

it('keeps the swatch type of a select attribute once it is set', function (): void {
    $attribute = Attribute::factory()->create(['type' => 'select', 'swatch_type' => 'color']);

    putJson(route('admin.catalog.attributes.update', $attribute->id), ['code' => $attribute->code, 'type' => 'select', 'swatch_type' => 'image'])
        ->assertRedirect();

    expect($attribute->fresh()->swatch_type)->toBe('color');
});
