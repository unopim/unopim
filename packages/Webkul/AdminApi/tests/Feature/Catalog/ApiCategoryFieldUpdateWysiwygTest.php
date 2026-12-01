<?php

use Webkul\Category\Models\CategoryField;
use Webkul\Category\Models\CategoryFieldTranslation;
use Webkul\Core\Models\Locale;

beforeEach(function (): void {
    $this->headers = $this->getAuthenticationHeaders();
});

it('keeps the stored enable_wysiwyg of a textarea field when the update leaves it out', function (string $method, string $route): void {
    $categoryField = CategoryField::factory()->create(['type' => 'textarea', 'enable_wysiwyg' => 1]);

    $localeCode = Locale::where('status', 1)->first()->code;

    $this->withHeaders($this->headers)
        ->json($method, route($route, $categoryField->code), [
            'position' => 3,
            'labels'   => [$localeCode => 'Erp Name'],
        ])
        ->assertOk()
        ->assertJsonFragment(['message' => trans('admin::app.catalog.category_fields.update-success')]);

    $this->assertDatabaseHas($this->getFullTableName(CategoryField::class), [
        'id'             => $categoryField->id,
        'enable_wysiwyg' => 1,
        'position'       => 3,
    ]);

    $this->assertDatabaseHas($this->getFullTableName(CategoryFieldTranslation::class), [
        'category_field_id' => $categoryField->id,
        'locale'            => $localeCode,
        'name'              => 'Erp Name',
    ]);
})->with([
    'PUT'   => ['PUT', 'admin.api.category-fields.update'],
    'PATCH' => ['PATCH', 'admin.api.category-fields.patch'],
]);

it('still turns off enable_wysiwyg when it is sent as false for a textarea field', function (): void {
    $categoryField = CategoryField::factory()->create(['type' => 'textarea', 'enable_wysiwyg' => 1]);

    $this->withHeaders($this->headers)
        ->json('PUT', route('admin.api.category-fields.update', $categoryField->code), ['enable_wysiwyg' => 0])
        ->assertOk();

    $this->assertDatabaseHas($this->getFullTableName(CategoryField::class), [
        'id'             => $categoryField->id,
        'enable_wysiwyg' => 0,
    ]);
});

it('never enables wysiwyg on a field that is not a textarea', function (): void {
    $categoryField = CategoryField::factory()->create(['type' => 'text', 'enable_wysiwyg' => 0]);

    $this->withHeaders($this->headers)
        ->json('PUT', route('admin.api.category-fields.update', $categoryField->code), ['enable_wysiwyg' => 1])
        ->assertOk();

    $this->assertDatabaseHas($this->getFullTableName(CategoryField::class), [
        'id'             => $categoryField->id,
        'enable_wysiwyg' => 0,
    ]);
});

it('rejects a non boolean enable_wysiwyg on update with a 422', function (string $method, string $route): void {
    $categoryField = CategoryField::factory()->create(['type' => 'textarea', 'enable_wysiwyg' => 1]);

    $this->withHeaders($this->headers)
        ->json($method, route($route, $categoryField->code), ['enable_wysiwyg' => 'yes'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('enable_wysiwyg');

    $this->assertDatabaseHas($this->getFullTableName(CategoryField::class), [
        'id'             => $categoryField->id,
        'enable_wysiwyg' => 1,
    ]);
})->with([
    'PUT'   => ['PUT', 'admin.api.category-fields.update'],
    'PATCH' => ['PATCH', 'admin.api.category-fields.patch'],
]);

it('rejects a non boolean enable_wysiwyg on create with a 422', function (): void {
    $this->withHeaders($this->headers)
        ->json('POST', route('admin.api.category-fields.store'), [
            'code'           => 'wysiwyg_check_field',
            'type'           => 'textarea',
            'enable_wysiwyg' => 'yes',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('enable_wysiwyg');

    $this->assertDatabaseMissing($this->getFullTableName(CategoryField::class), ['code' => 'wysiwyg_check_field']);
});
