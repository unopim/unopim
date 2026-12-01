<?php

use Webkul\Category\Models\Category;
use Webkul\Category\Models\CategoryField;
use Webkul\Core\Models\Locale;

beforeEach(function (): void {
    $this->headers = $this->getAuthenticationHeaders();
    $this->localeCode = Locale::where('status', 1)->first()->code;
});

it('rejects a locale specific wysiwyg field sent under common so its html is never stored unpurified', function (string $method, string $route): void {
    $field = CategoryField::factory()->create([
        'type'             => 'textarea',
        'enable_wysiwyg'   => 1,
        'value_per_locale' => 1,
        'status'           => 1,
    ]);
    $category = Category::factory()->create();

    $this->withHeaders($this->headers)
        ->json($method, route($route, ['code' => $category->code]), [
            'additional_data' => [
                'common'          => [$field->code => '<p>ok</p><script>alert(1)</script>'],
                'locale_specific' => [$this->localeCode => ['name' => 'Electronics']],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonFragment(['success' => false])
        ->assertJsonPath('errors.additional_data.0', trans('admin::app.catalog.categories.locale-specific-fields', ['fields' => $field->code]));

    expect($category->fresh()->additional_data['common'][$field->code] ?? null)->toBeNull();
})->with([
    'PUT'   => ['PUT', 'admin.api.categories.update'],
    'PATCH' => ['PATCH', 'admin.api.categories.patch'],
]);

it('rejects a common field sent under locale_specific', function (): void {
    $field = CategoryField::factory()->create([
        'type'             => 'textarea',
        'enable_wysiwyg'   => 1,
        'value_per_locale' => 0,
        'status'           => 1,
    ]);

    $this->withHeaders($this->headers)
        ->json('POST', route('admin.api.categories.store'), [
            'code'            => 'scope_check_category',
            'additional_data' => [
                'locale_specific' => [$this->localeCode => ['name' => 'Electronics', $field->code => '<p>Text</p>']],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.additional_data.0', trans('admin::app.catalog.categories.common-fields', ['fields' => $field->code]));

    $this->assertDatabaseMissing($this->getFullTableName(Category::class), ['code' => 'scope_check_category']);
});

it('stores a locale specific wysiwyg field sent under locale_specific', function (): void {
    $field = CategoryField::factory()->create([
        'type'             => 'textarea',
        'enable_wysiwyg'   => 1,
        'value_per_locale' => 1,
        'status'           => 1,
    ]);
    $category = Category::factory()->create();

    $this->withHeaders($this->headers)
        ->json('PUT', route('admin.api.categories.update', ['code' => $category->code]), [
            'additional_data' => [
                'locale_specific' => [$this->localeCode => [
                    'name'       => 'Electronics',
                    $field->code => '<p>Electronics category Description Editor</p>',
                ]],
            ],
        ])
        ->assertOk();

    expect($category->fresh()->additional_data['locale_specific'][$this->localeCode][$field->code])
        ->toBe('<p>Electronics category Description Editor</p>');
});
