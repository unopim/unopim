<?php

use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeOption;
use Webkul\Product\Models\Product;

beforeEach(function () {
    $this->headers = $this->getAuthenticationHeaders();

    $this->attribute = Attribute::factory()->create(['type' => 'select']);
    $this->other = Attribute::factory()->create(['type' => 'select']);
});

function apiOptionOwner(string $code): array
{
    return AttributeOption::where('code', $code)->pluck('attribute_id')->map(fn (mixed $id): int => (int) $id)->all();
}

it('keeps options created through the REST API on the attribute in the URL', function () {
    $this->withHeaders($this->headers)
        ->json('POST', route('admin.api.attribute_options.store_option', $this->attribute->code), [
            ['code' => 'api_owned_new', 'attribute_id' => $this->other->id],
        ])
        ->assertCreated();

    expect(apiOptionOwner('api_owned_new'))->toBe([$this->attribute->id]);
});

it('keeps options updated or added through the REST API on the attribute in the URL', function () {
    $option = AttributeOption::create(['code' => 'api_owned_existing', 'sort_order' => 10, 'attribute_id' => $this->attribute->id]);

    $this->withHeaders($this->headers)
        ->json('PUT', route('admin.api.attribute_options.update_option', $this->attribute->code), [
            ['code' => $option->code, 'attribute_id' => $this->other->id],
            ['code' => 'api_owned_upsert', 'attribute_id' => $this->other->id],
        ])
        ->assertOk();

    expect(apiOptionOwner($option->code))->toBe([$this->attribute->id])
        ->and(apiOptionOwner('api_owned_upsert'))->toBe([$this->attribute->id]);
});

it('rejects options of another attribute in a REST attribute update', function () {
    $foreignDelete = AttributeOption::create(['code' => 'api_foreign_delete', 'sort_order' => 10, 'attribute_id' => $this->other->id]);
    $foreignUpdate = AttributeOption::create(['code' => 'api_foreign_update', 'sort_order' => 11, 'attribute_id' => $this->other->id]);

    $this->withHeaders($this->headers)
        ->json('PUT', route('admin.api.attributes.update', $this->attribute->code), [
            'options' => [
                $foreignDelete->id => ['isNew' => false, 'isDelete' => true],
                $foreignUpdate->id => ['isNew' => false, 'isDelete' => false, 'code' => 'api_hijacked', 'attribute_id' => $this->attribute->id],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.options.0', trans('validation.exists', ['attribute' => 'options']));

    expect(AttributeOption::whereKey($foreignDelete->id)->exists())->toBeTrue()
        ->and(apiOptionOwner('api_foreign_update'))->toBe([$this->other->id])
        ->and(apiOptionOwner('api_hijacked'))->toBe([]);
});

it('does not let an edit-only API key add options through the REST option update', function () {
    $headers = $this->getAuthenticationHeaders('custom', ['api.catalog.attributes.edit']);
    $option = AttributeOption::create(['code' => 'api_edit_only_existing', 'sort_order' => 1, 'attribute_id' => $this->attribute->id]);

    $this->withHeaders($headers)
        ->json('PUT', route('admin.api.attribute_options.update_option', $this->attribute->code), [
            ['code' => $option->code, 'sort_order' => 4],
            ['code' => 'api_edit_only_new'],
        ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.api_edit_only_new.0', trans('admin::app.common.unauthorized'));

    expect(apiOptionOwner('api_edit_only_new'))->toBe([])
        ->and((int) $option->fresh()->sort_order)->toBe(4);
});

it('lets an API key holding the create permission add options through the REST option update', function () {
    $headers = $this->getAuthenticationHeaders('custom', ['api.catalog.attributes.edit', 'api.catalog.attributes.create']);

    $this->withHeaders($headers)
        ->json('PUT', route('admin.api.attribute_options.update_option', $this->attribute->code), [
            ['code' => 'api_create_allowed_new'],
        ])
        ->assertOk();

    expect(apiOptionOwner('api_create_allowed_new'))->toBe([$this->attribute->id]);
});

it('does not let an edit-only API key add or delete options through the REST attribute update', function () {
    $headers = $this->getAuthenticationHeaders('custom', ['api.catalog.attributes.edit']);
    $option = AttributeOption::create(['code' => 'api_edit_only_kept', 'sort_order' => 1, 'attribute_id' => $this->attribute->id]);

    $this->withHeaders($headers)
        ->json('PUT', route('admin.api.attributes.update', $this->attribute->code), [
            'options' => ['option_0' => ['code' => 'api_edit_only_added', 'isNew' => true, 'isDelete' => false]],
        ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.options.0', trans('admin::app.common.unauthorized'));

    $this->withHeaders($headers)
        ->json('PUT', route('admin.api.attributes.update', $this->attribute->code), [
            'options' => [$option->id => ['isNew' => false, 'isDelete' => true]],
        ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.options.0', trans('admin::app.common.unauthorized'));

    expect(apiOptionOwner('api_edit_only_added'))->toBe([])
        ->and(AttributeOption::whereKey($option->id)->exists())->toBeTrue();
});

it('lets an API key holding the create and delete permissions change options through the REST attribute update', function () {
    $headers = $this->getAuthenticationHeaders('custom', ['api.catalog.attributes.edit', 'api.catalog.attributes.create', 'api.catalog.attributes.delete']);
    $option = AttributeOption::create(['code' => 'api_full_removed', 'sort_order' => 1, 'attribute_id' => $this->attribute->id]);

    $this->withHeaders($headers)
        ->json('PUT', route('admin.api.attributes.update', $this->attribute->code), [
            'options' => [
                'option_0'   => ['code' => 'api_full_added', 'isNew' => true, 'isDelete' => false],
                $option->id  => ['isNew' => false, 'isDelete' => true],
            ],
        ])
        ->assertOk();

    expect(apiOptionOwner('api_full_added'))->toBe([$this->attribute->id])
        ->and(AttributeOption::whereKey($option->id)->exists())->toBeFalse();
});

it('does not let a labels wrapper smuggle options past the edit-only gate on the REST attribute update', function () {
    $headers = $this->getAuthenticationHeaders('custom', ['api.catalog.attributes.edit']);

    $this->withHeaders($headers)
        ->json('PUT', route('admin.api.attributes.update', $this->attribute->code), [
            'labels' => ['options' => ['code' => 'api_labels_smuggled', 'isNew' => true, 'isDelete' => false]],
        ]);

    expect(apiOptionOwner('api_labels_smuggled'))->toBe([]);
});

it('does not let a labels wrapper change immutable attribute fields on the REST attribute update', function () {
    $this->withHeaders($this->headers)
        ->json('PUT', route('admin.api.attributes.update', $this->attribute->code), [
            'labels' => ['code' => 'api_labels_renamed', 'type' => 'text', 'en_US' => 'Relabelled'],
        ]);

    $attribute = $this->attribute->fresh();

    expect($attribute->code)->toBe($this->attribute->code)
        ->and($attribute->type)->toBe('select');
});

it('validates options carried by the REST attribute update like the option routes', function () {
    $existing = AttributeOption::create(['code' => 'api_valid_existing', 'sort_order' => 1, 'attribute_id' => $this->attribute->id]);

    $this->withHeaders($this->headers)
        ->json('PUT', route('admin.api.attributes.update', $this->attribute->code), [
            'options' => ['option_0' => ['code' => 'bad code!', 'isNew' => true, 'isDelete' => false]],
        ])
        ->assertUnprocessable();

    $this->withHeaders($this->headers)
        ->json('PUT', route('admin.api.attributes.update', $this->attribute->code), [
            'options' => ['option_0' => ['code' => 'api_valid_existing', 'isNew' => true, 'isDelete' => false]],
        ])
        ->assertUnprocessable();

    $this->withHeaders($this->headers)
        ->json('PUT', route('admin.api.attributes.update', $this->attribute->code), [
            'options' => [$existing->id => ['code' => 'bad code!', 'isNew' => false, 'isDelete' => false]],
        ])
        ->assertUnprocessable();

    expect(apiOptionOwner('bad code!'))->toBe([])
        ->and(apiOptionOwner('api_valid_existing'))->toBe([$this->attribute->id]);
});

it('keeps an option assigned to a product when deleted through the REST API', function (bool $inline): void {
    [$option, $unused] = $this->attribute->options()->orderBy('id')->get()->all();
    $values = ['common' => [$this->attribute->code => $option->code]];
    $product = Product::factory()->create(['values' => $values]);

    $response = $inline
        ? $this->withHeaders($this->headers)->putJson(route('admin.api.attributes.update', $this->attribute->code), [
            'options' => [
                $unused->id => ['isNew' => false, 'isDelete' => true],
                $option->id => ['isNew' => false, 'isDelete' => true],
            ],
        ])
        : $this->withHeaders($this->headers)->deleteJson(route('admin.api.attribute_options.delete_option', [$this->attribute->code, $option->code]));

    $response->assertConflict()
        ->assertJsonPath('success', false)
        ->assertJsonPath('message', trans('admin::app.catalog.attribute-options.in-use'));

    expect($option->fresh())->not->toBeNull()
        ->and($unused->fresh())->not->toBeNull()
        ->and($product->fresh()->values['common'][$this->attribute->code])->toBe($option->code);
})->with(['standalone deletion' => [false], 'inline attribute update' => [true]]);
