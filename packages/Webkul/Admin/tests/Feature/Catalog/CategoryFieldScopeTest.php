<?php

use Webkul\Category\Models\Category;
use Webkul\Category\Models\CategoryField;

beforeEach(function (): void {
    $this->loginAsAdmin();

    $this->localeCode = core()->getRequestedLocaleCode();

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

it('rejects a locale specific field sent under common when a category is created from the admin', function (): void {
    $this->post(route('admin.catalog.categories.store'), [
        'code'            => 'admin_scope_category',
        'additional_data' => [
            'common'          => [$this->localeField->code => '<p>ok</p><script>alert(1)</script>'],
            'locale_specific' => [$this->localeCode => ['name' => 'Electronics']],
        ],
    ])
        ->assertSessionHas('error', trans('admin::app.catalog.categories.create-failure'))
        ->assertSessionHasErrors([
            'additional_data' => trans('admin::app.catalog.categories.locale-specific-fields', ['fields' => $this->localeField->code]),
        ]);

    $this->assertDatabaseMissing($this->getFullTableName(Category::class), ['code' => 'admin_scope_category']);
});

it('rejects a common field sent under locale_specific when a category is updated from the admin', function (): void {
    $category = Category::factory()->create();

    $this->put(route('admin.catalog.categories.update', $category->id), [
        'additional_data' => [
            'locale_specific' => [$this->localeCode => ['name' => 'Electronics', $this->commonField->code => '<p>Text</p>']],
        ],
    ])->assertSessionHasErrors([
        'additional_data' => trans('admin::app.catalog.categories.common-fields', ['fields' => $this->commonField->code]),
    ]);

    expect($category->fresh()->additional_data['locale_specific'][$this->localeCode][$this->commonField->code] ?? null)->toBeNull();
});

it('saves fields sent under the right scope from the admin', function (): void {
    $category = Category::factory()->create();

    $this->put(route('admin.catalog.categories.update', $category->id), [
        'additional_data' => [
            'common'          => [$this->commonField->code => '<p>Shared</p>'],
            'locale_specific' => [$this->localeCode => ['name' => 'Electronics', $this->localeField->code => '<p>Local</p>']],
        ],
    ])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', trans('admin::app.catalog.categories.update-success'));

    $additionalData = $category->fresh()->additional_data;

    expect($additionalData['common'][$this->commonField->code])->toBe('<p>Shared</p>')
        ->and($additionalData['locale_specific'][$this->localeCode][$this->localeField->code])->toBe('<p>Local</p>');
});
