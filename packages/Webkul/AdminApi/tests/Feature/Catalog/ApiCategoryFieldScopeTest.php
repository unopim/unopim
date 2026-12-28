<?php

use Webkul\Category\Models\Category;
use Webkul\Category\Models\CategoryField;
use Webkul\Core\Models\Locale;

beforeEach(function (): void {
    $this->headers = $this->getAuthenticationHeaders();
    $this->localeCode = Locale::where('status', 1)->first()->code;

    $this->localeField = CategoryField::factory()->create([
        'type'             => 'textarea',
        'enable_wysiwyg'   => 1,
        'value_per_locale' => 1,
        'status'           => 1,
    ]);

    $this->commonField = CategoryField::factory()->create([
        'type'             => 'textarea',
        'enable_wysiwyg'   => 1,
        'value_per_locale' => 0,
        'status'           => 1,
    ]);
});

dataset('category update methods', [
    'PUT'   => ['PUT', 'admin.api.categories.update'],
    'PATCH' => ['PATCH', 'admin.api.categories.patch'],
]);

it('rejects a locale specific wysiwyg field sent under common so its html is never stored unpurified', function (string $method, string $route): void {
    $category = Category::factory()->create();

    $this->withHeaders($this->headers)
        ->json($method, route($route, ['code' => $category->code]), [
            'additional_data' => [
                'common'          => [$this->localeField->code => '<p>ok</p><script>alert(1)</script>'],
                'locale_specific' => [$this->localeCode => ['name' => 'Electronics']],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonFragment(['success' => false])
        ->assertJsonPath('errors.additional_data.0', trans('admin::app.catalog.categories.locale-specific-fields', ['fields' => $this->localeField->code]));

    expect($category->fresh()->additional_data['common'][$this->localeField->code] ?? null)->toBeNull();
})->with('category update methods');

it('rejects a locale specific field sent under common when a category is created', function (): void {
    $this->withHeaders($this->headers)
        ->json('POST', route('admin.api.categories.store'), [
            'code'            => 'scope_check_category',
            'additional_data' => [
                'common'          => [$this->localeField->code => '<p>Text</p>'],
                'locale_specific' => [$this->localeCode => ['name' => 'Electronics']],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.additional_data.0', trans('admin::app.catalog.categories.locale-specific-fields', ['fields' => $this->localeField->code]));

    $this->assertDatabaseMissing($this->getFullTableName(Category::class), ['code' => 'scope_check_category']);
});

it('rejects a common field sent under locale_specific when a category is created', function (): void {
    $this->withHeaders($this->headers)
        ->json('POST', route('admin.api.categories.store'), [
            'code'            => 'scope_check_category',
            'additional_data' => [
                'locale_specific' => [$this->localeCode => ['name' => 'Electronics', $this->commonField->code => '<p>Text</p>']],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.additional_data.0', trans('admin::app.catalog.categories.common-fields', ['fields' => $this->commonField->code]));

    $this->assertDatabaseMissing($this->getFullTableName(Category::class), ['code' => 'scope_check_category']);
});

it('rejects a common field sent under locale_specific when a category is updated', function (string $method, string $route): void {
    $category = Category::factory()->create();

    $this->withHeaders($this->headers)
        ->json($method, route($route, ['code' => $category->code]), [
            'additional_data' => [
                'locale_specific' => [$this->localeCode => ['name' => 'Electronics', $this->commonField->code => '<p>Text</p>']],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.additional_data.0', trans('admin::app.catalog.categories.common-fields', ['fields' => $this->commonField->code]));

    expect($category->fresh()->additional_data['locale_specific'][$this->localeCode][$this->commonField->code] ?? null)->toBeNull();
})->with('category update methods');

it('reports both kinds of misplaced fields in one response', function (): void {
    $category = Category::factory()->create();

    $this->withHeaders($this->headers)
        ->json('PUT', route('admin.api.categories.update', ['code' => $category->code]), [
            'additional_data' => [
                'common'          => [$this->localeField->code => '<p>Text</p>'],
                'locale_specific' => [$this->localeCode => ['name' => 'Electronics', $this->commonField->code => '<p>Text</p>']],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.additional_data', [
            trans('admin::app.catalog.categories.locale-specific-fields', ['fields' => $this->localeField->code]),
            trans('admin::app.catalog.categories.common-fields', ['fields' => $this->commonField->code]),
        ]);
});

it('lists every misplaced field code in the error', function (): void {
    $secondLocaleField = CategoryField::factory()->create([
        'type'             => 'text',
        'value_per_locale' => 1,
        'status'           => 1,
    ]);
    $category = Category::factory()->create();

    $this->withHeaders($this->headers)
        ->json('PUT', route('admin.api.categories.update', ['code' => $category->code]), [
            'additional_data' => [
                'common'          => [
                    $this->localeField->code  => '<p>Text</p>',
                    $secondLocaleField->code  => 'Text',
                ],
                'locale_specific' => [$this->localeCode => ['name' => 'Electronics']],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.additional_data.0', trans('admin::app.catalog.categories.locale-specific-fields', [
            'fields' => $this->localeField->code.', '.$secondLocaleField->code,
        ]));
});

it('stores a locale specific wysiwyg field sent under locale_specific', function (string $method, string $route): void {
    $category = Category::factory()->create();

    $this->withHeaders($this->headers)
        ->json($method, route($route, ['code' => $category->code]), [
            'additional_data' => [
                'locale_specific' => [$this->localeCode => [
                    'name'                   => 'Electronics',
                    $this->localeField->code => '<p>Electronics category Description Editor</p>',
                ]],
            ],
        ])
        ->assertOk();

    expect($category->fresh()->additional_data['locale_specific'][$this->localeCode][$this->localeField->code])
        ->toBe('<p>Electronics category Description Editor</p>');
})->with('category update methods');

it('stores a common wysiwyg field sent under common', function (string $method, string $route): void {
    $category = Category::factory()->create();

    $this->withHeaders($this->headers)
        ->json($method, route($route, ['code' => $category->code]), [
            'additional_data' => [
                'common'          => [$this->commonField->code => '<p>Shared description</p>'],
                'locale_specific' => [$this->localeCode => ['name' => 'Electronics']],
            ],
        ])
        ->assertOk();

    expect($category->fresh()->additional_data['common'][$this->commonField->code])
        ->toBe('<p>Shared description</p>');
})->with('category update methods');

it('purifies the html of a wysiwyg field sent under the right scope', function (): void {
    $category = Category::factory()->create();

    $this->withHeaders($this->headers)
        ->json('PUT', route('admin.api.categories.update', ['code' => $category->code]), [
            'additional_data' => [
                'locale_specific' => [$this->localeCode => [
                    'name'                   => 'Electronics',
                    $this->localeField->code => '<p>ok</p><script>alert(1)</script>',
                ]],
            ],
        ])
        ->assertOk();

    $stored = $category->fresh()->additional_data['locale_specific'][$this->localeCode][$this->localeField->code];

    expect($stored)->toContain('<p>ok</p>')->not->toContain('<script>');
});
