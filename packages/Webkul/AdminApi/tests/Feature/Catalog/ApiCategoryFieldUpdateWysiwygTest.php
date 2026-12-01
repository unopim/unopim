<?php

use Webkul\Category\Models\CategoryField;
use Webkul\Category\Models\CategoryFieldTranslation;
use Webkul\Core\Models\Locale;

beforeEach(function (): void {
    $this->headers = $this->getAuthenticationHeaders();
});

dataset('update methods', [
    'PUT'   => ['PUT', 'admin.api.category-fields.update'],
    'PATCH' => ['PATCH', 'admin.api.category-fields.patch'],
]);

dataset('true values', [
    'true'       => [true],
    'integer 1'  => [1],
    'string "1"' => ['1'],
]);

dataset('false values', [
    'false'      => [false],
    'integer 0'  => [0],
    'string "0"' => ['0'],
]);

dataset('invalid values', [
    'random text'     => ['any random text'],
    'string "yes"'    => ['yes'],
    'string "true"'   => ['true'],
    'string "false"'  => ['false'],
    'integer 2'       => [2],
    'integer -1'      => [-1],
    'empty string'    => [''],
    'null'            => [null],
    'array'           => [[1]],
]);

it('keeps the stored enable_wysiwyg of a textarea field when the update leaves it out', function (string $method, string $route, int $stored): void {
    $categoryField = CategoryField::factory()->create(['type' => 'textarea', 'enable_wysiwyg' => $stored]);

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
        'enable_wysiwyg' => $stored,
        'position'       => 3,
    ]);

    $this->assertDatabaseHas($this->getFullTableName(CategoryFieldTranslation::class), [
        'category_field_id' => $categoryField->id,
        'locale'            => $localeCode,
        'name'              => 'Erp Name',
    ]);
})->with('update methods')->with([
    'stored on'  => [1],
    'stored off' => [0],
]);

it('turns enable_wysiwyg on for a textarea field', function (string $method, string $route, mixed $value): void {
    $categoryField = CategoryField::factory()->create(['type' => 'textarea', 'enable_wysiwyg' => 0]);

    $this->withHeaders($this->headers)
        ->json($method, route($route, $categoryField->code), ['enable_wysiwyg' => $value])
        ->assertOk();

    expect((bool) $categoryField->fresh()->enable_wysiwyg)->toBeTrue();
})->with('update methods')->with('true values');

it('turns enable_wysiwyg off for a textarea field', function (string $method, string $route, mixed $value): void {
    $categoryField = CategoryField::factory()->create(['type' => 'textarea', 'enable_wysiwyg' => 1]);

    $this->withHeaders($this->headers)
        ->json($method, route($route, $categoryField->code), ['enable_wysiwyg' => $value])
        ->assertOk();

    expect((bool) $categoryField->fresh()->enable_wysiwyg)->toBeFalse();
})->with('update methods')->with('false values');

it('never enables wysiwyg on a field that is not a textarea when it is updated', function (string $method, string $route, mixed $value): void {
    $categoryField = CategoryField::factory()->create(['type' => 'text', 'enable_wysiwyg' => 0]);

    $this->withHeaders($this->headers)
        ->json($method, route($route, $categoryField->code), ['enable_wysiwyg' => $value])
        ->assertOk();

    expect((bool) $categoryField->fresh()->enable_wysiwyg)->toBeFalse();
})->with('update methods')->with('true values');

it('rejects an enable_wysiwyg that is not a boolean on update and leaves the field unchanged', function (string $method, string $route, mixed $value): void {
    $categoryField = CategoryField::factory()->create(['type' => 'textarea', 'enable_wysiwyg' => 1, 'position' => 1]);

    $this->withHeaders($this->headers)
        ->json($method, route($route, $categoryField->code), ['enable_wysiwyg' => $value, 'position' => 9])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('enable_wysiwyg');

    $this->assertDatabaseHas($this->getFullTableName(CategoryField::class), [
        'id'             => $categoryField->id,
        'enable_wysiwyg' => 1,
        'position'       => 1,
    ]);
})->with('update methods')->with('invalid values');

it('rejects an enable_wysiwyg that is not a boolean on update of a field that is not a textarea', function (): void {
    $categoryField = CategoryField::factory()->create(['type' => 'text', 'enable_wysiwyg' => 0]);

    $this->withHeaders($this->headers)
        ->json('PUT', route('admin.api.category-fields.update', $categoryField->code), ['enable_wysiwyg' => 'any random text'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('enable_wysiwyg');
});

it('creates a textarea field with wysiwyg turned on', function (mixed $value): void {
    $this->withHeaders($this->headers)
        ->json('POST', route('admin.api.category-fields.store'), [
            'code'           => 'wysiwyg_on_field',
            'type'           => 'textarea',
            'enable_wysiwyg' => $value,
        ])
        ->assertCreated();

    expect((bool) CategoryField::where('code', 'wysiwyg_on_field')->value('enable_wysiwyg'))->toBeTrue();
})->with('true values');

it('creates a textarea field with wysiwyg turned off when enable_wysiwyg is left out', function (): void {
    $this->withHeaders($this->headers)
        ->json('POST', route('admin.api.category-fields.store'), [
            'code' => 'wysiwyg_default_field',
            'type' => 'textarea',
        ])
        ->assertCreated();

    expect((bool) CategoryField::where('code', 'wysiwyg_default_field')->value('enable_wysiwyg'))->toBeFalse();
});

it('never enables wysiwyg on a field that is not a textarea when it is created', function (mixed $value): void {
    $this->withHeaders($this->headers)
        ->json('POST', route('admin.api.category-fields.store'), [
            'code'           => 'wysiwyg_text_field',
            'type'           => 'text',
            'enable_wysiwyg' => $value,
        ])
        ->assertCreated();

    expect((bool) CategoryField::where('code', 'wysiwyg_text_field')->value('enable_wysiwyg'))->toBeFalse();
})->with('true values');

it('rejects an enable_wysiwyg that is not a boolean on create and stores nothing', function (mixed $value): void {
    $this->withHeaders($this->headers)
        ->json('POST', route('admin.api.category-fields.store'), [
            'code'           => 'wysiwyg_check_field',
            'type'           => 'textarea',
            'enable_wysiwyg' => $value,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('enable_wysiwyg');

    $this->assertDatabaseMissing($this->getFullTableName(CategoryField::class), ['code' => 'wysiwyg_check_field']);
})->with('invalid values');
