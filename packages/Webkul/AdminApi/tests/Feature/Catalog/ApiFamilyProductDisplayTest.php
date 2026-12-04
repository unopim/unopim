<?php

use Illuminate\Support\Str;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeFamily;

beforeEach(function () {
    $this->headers = $this->getAuthenticationHeaders();
});

/**
 * Create an attribute of the given type with a random code.
 */
function apiDisplayAttribute(string $type): Attribute
{
    return Attribute::factory()->create(['code' => $type.'_'.Str::lower(Str::random(8)), 'type' => $type]);
}

it('sets and returns the title and image attributes of a family by code', function () {
    $family = AttributeFamily::factory()->create();

    $title = apiDisplayAttribute('text');
    $image = apiDisplayAttribute('image');

    $this->withHeaders($this->headers)->json('PATCH', route('admin.api.families.patch', ['code' => $family->code]), [
        'title_attribute' => $title->code,
        'image_attribute' => $image->code,
    ])->assertOk();

    expect((int) $family->refresh()->title_attribute_id)->toBe($title->id)
        ->and((int) $family->image_attribute_id)->toBe($image->id);

    $this->withHeaders($this->headers)->json('GET', route('admin.api.families.get', ['code' => $family->code]))
        ->assertOk()
        ->assertJsonFragment(['title_attribute' => $title->code, 'image_attribute' => $image->code]);

    $this->withHeaders($this->headers)->json('PATCH', route('admin.api.families.patch', ['code' => $family->code]), [
        'title_attribute' => null,
    ])->assertOk();

    expect($family->refresh()->title_attribute_id)->toBeNull()
        ->and((int) $family->image_attribute_id)->toBe($image->id);
});

it('rejects a title or image attribute of the wrong type over the api', function () {
    $family = AttributeFamily::factory()->create();

    $this->withHeaders($this->headers)->json('PATCH', route('admin.api.families.patch', ['code' => $family->code]), [
        'title_attribute' => apiDisplayAttribute('image')->code,
        'image_attribute' => apiDisplayAttribute('text')->code,
    ])->assertUnprocessable();

    expect($family->refresh()->title_attribute_id)->toBeNull();
});

it('ignores raw attribute ids sent over the api', function () {
    $family = AttributeFamily::factory()->create();

    $this->withHeaders($this->headers)->json('PATCH', route('admin.api.families.patch', ['code' => $family->code]), [
        'title_attribute_id' => apiDisplayAttribute('image')->id,
    ])->assertOk();

    expect($family->refresh()->title_attribute_id)->toBeNull();
});

it('creates a family with a title attribute', function () {
    $title = apiDisplayAttribute('text');

    $code = 'api_display_'.Str::lower(Str::random(6));

    $this->withHeaders($this->headers)->json('POST', route('admin.api.families.store'), [
        'code'            => $code,
        'title_attribute' => $title->code,
    ])->assertCreated();

    expect((int) AttributeFamily::where('code', $code)->value('title_attribute_id'))->toBe($title->id);
});
