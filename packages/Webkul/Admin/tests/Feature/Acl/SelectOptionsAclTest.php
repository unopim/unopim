<?php

use Webkul\Attribute\Models\Attribute;

dataset('select option entities', [
    'attributes',
    'category_fields',
    'channel',
    'locale',
    'currency',
]);

it('denies select options to an admin without a matching permission', function (string $entityName): void {
    $this->loginWithPermissions(permissions: ['dashboard', 'catalog.passport.template.view']);

    $this->getJson(route('admin.vue_js_select.select.options', ['entityName' => $entityName]))
        ->assertForbidden();
})->with('select option entities');

it('allows select options to an admin with page access and the entity permission', function (string $entityName, array $permissions): void {
    $this->loginWithPermissions(permissions: ['dashboard', 'catalog.passport.template.view', ...$permissions]);

    $this->getJson(route('admin.vue_js_select.select.options', ['entityName' => $entityName]))
        ->assertOk()
        ->assertJsonStructure(['options', 'page', 'lastPage']);
})->with([
    'attributes'                     => ['attributes', ['catalog', 'catalog.attributes']],
    'attributes via families'        => ['attributes', ['catalog', 'catalog.families']],
    'attributes via export'          => ['attributes', ['data_transfer', 'data_transfer.export']],
    'attributes via imports'         => ['attributes', ['data_transfer', 'data_transfer.imports']],
    'category_fields'                => ['category_fields', ['catalog', 'catalog.category_fields']],
    'category_fields via categories' => ['category_fields', ['catalog', 'catalog.categories']],
    'category_fields via export'     => ['category_fields', ['data_transfer', 'data_transfer.export']],
    'category_fields via imports'    => ['category_fields', ['data_transfer', 'data_transfer.imports']],
    'channel'                        => ['channel', ['settings', 'settings.channels']],
    'channel via products'           => ['channel', ['catalog', 'catalog.products']],
    'channel via export'             => ['channel', ['data_transfer', 'data_transfer.export']],
    'channel via imports'            => ['channel', ['data_transfer', 'data_transfer.imports']],
    'locale'                         => ['locale', ['settings', 'settings.locales']],
    'locale via channels'            => ['locale', ['settings', 'settings.channels']],
    'locale via products'            => ['locale', ['catalog', 'catalog.products']],
    'locale via export'              => ['locale', ['data_transfer', 'data_transfer.export']],
    'locale via imports'             => ['locale', ['data_transfer', 'data_transfer.imports']],
    'currency'                       => ['currency', ['settings', 'settings.currencies']],
    'currency via channels'          => ['currency', ['settings', 'settings.channels']],
    'currency via products'          => ['currency', ['catalog', 'catalog.products']],
    'currency via export'            => ['currency', ['data_transfer', 'data_transfer.export']],
    'currency via imports'           => ['currency', ['data_transfer', 'data_transfer.imports']],
]);

it('allows attribute options to an admin who can view products', function (): void {
    $this->loginWithPermissions(permissions: ['dashboard', 'catalog', 'catalog.products']);

    $this->getJson(route('admin.vue_js_select.select.options', ['entityName' => 'attributes']))
        ->assertOk();
});

it('allows every entity to an admin with all permissions', function (string $entityName): void {
    $this->loginAsAdmin();

    $this->getJson(route('admin.vue_js_select.select.options', ['entityName' => $entityName]))
        ->assertOk();
})->with('select option entities');

it('rejects a filter column that is not a plain column name', function (): void {
    $this->loginAsAdmin();

    $this->getJson(route('admin.vue_js_select.select.options', [
        'entityName' => 'attributes',
        'filters'    => [['column' => 'code) or (1=1', 'operator' => '=', 'value' => 'sku']],
    ]))->assertUnprocessable()->assertJsonValidationErrors('filters.0.column');
});

it('rejects an identifier column that is not a plain column name', function (): void {
    $this->loginAsAdmin();

    $this->getJson(route('admin.vue_js_select.select.options', [
        'entityName'  => 'attributes',
        'identifiers' => ['columnName' => 'code) or (1=1', 'values' => ['sku']],
    ]))->assertUnprocessable()->assertJsonValidationErrors('identifiers.columnName');
});

it('rejects an identifier column sent without values', function (): void {
    $this->loginAsAdmin();

    $this->getJson(route('admin.vue_js_select.select.options', [
        'entityName'  => 'attributes',
        'identifiers' => ['columnName' => 'code'],
    ]))->assertUnprocessable()->assertJsonValidationErrors('identifiers.values');
});

it('rejects a filter operator outside the allowed list', function (): void {
    $this->loginAsAdmin();

    $this->getJson(route('admin.vue_js_select.select.options', [
        'entityName' => 'attributes',
        'filters'    => [['column' => 'code', 'operator' => 'regexp', 'value' => 'sku']],
    ]))->assertUnprocessable()->assertJsonValidationErrors('filters.0.operator');
});

it('rejects an IN filter whose value is not an array', function (): void {
    $this->loginAsAdmin();

    $this->getJson(route('admin.vue_js_select.select.options', [
        'entityName' => 'attributes',
        'filters'    => [['column' => 'code', 'operator' => 'IN', 'value' => 'sku']],
    ]))->assertUnprocessable()->assertJsonValidationErrors('filters.0.value');
});

it('filters with an IN operator and an array value', function (): void {
    $this->loginAsAdmin();

    $this->getJson(route('admin.vue_js_select.select.options', [
        'entityName' => 'attributes',
        'filters'    => [['column' => 'code', 'operator' => 'IN', 'value' => ['sku']]],
    ]))->assertOk()->assertJsonPath('options.0.code', 'sku');
});

it('defaults a filter without an operator to equality', function (): void {
    $this->loginAsAdmin();

    $this->getJson(route('admin.vue_js_select.select.options', [
        'entityName' => 'attributes',
        'filters'    => [['column' => 'code', 'value' => 'sku']],
    ]))->assertOk()->assertJsonPath('options.0.code', 'sku');
});

it('denies a non-string entity name instead of failing', function (): void {
    $this->loginWithPermissions(permissions: ['dashboard', 'catalog', 'catalog.attributes']);

    $this->getJson(route('admin.vue_js_select.select.options', ['entityName' => ['attributes']]))
        ->assertForbidden();
});

it('still filters on a plain column name', function (): void {
    $this->loginAsAdmin();

    $this->getJson(route('admin.vue_js_select.select.options', [
        'entityName' => 'attributes',
        'filters'    => [['column' => 'code', 'operator' => '=', 'value' => 'sku']],
    ]))->assertOk()->assertJsonPath('options.0.code', 'sku');
});

it('denies an entity name sent in a json body without a matching permission', function (string $entityName): void {
    $this->loginWithPermissions(permissions: ['dashboard']);

    $this->json('GET', route('admin.vue_js_select.select.options'), ['entityName' => $entityName])
        ->assertForbidden();
})->with('select option entities');

it('denies the datagrid column picker to an admin without a matching permission', function (): void {
    $this->loginWithPermissions(permissions: ['dashboard']);

    $this->getJson(route('admin.datagrid.available_columns', ['entityName' => 'attributes', 'source' => 'product']))
        ->assertForbidden();
});

it('allows the datagrid column picker to an admin who can view products', function (): void {
    $this->loginWithPermissions(permissions: ['dashboard', 'catalog', 'catalog.products']);

    $this->getJson(route('admin.datagrid.available_columns', ['entityName' => 'attributes', 'source' => 'product']))
        ->assertOk();
});

it('rejects a filter column the entity does not have', function (): void {
    $this->loginAsAdmin();

    $this->getJson(route('admin.vue_js_select.select.options', [
        'entityName' => 'attributes',
        'filters'    => [['column' => 'nope', 'operator' => '=', 'value' => 'x']],
    ]))->assertUnprocessable()->assertJsonValidationErrors('filters.0.column');
});

it('rejects an identifier column the entity does not have', function (): void {
    $this->loginAsAdmin();

    $this->getJson(route('admin.vue_js_select.select.options', [
        'entityName'  => 'locale',
        'identifiers' => ['columnName' => 'nope', 'values' => ['en_US']],
    ]))->assertUnprocessable()->assertJsonValidationErrors('identifiers.columnName');
});

it('rejects a filter value that does not match the column type', function (string $operator, mixed $value): void {
    $this->loginAsAdmin();

    $this->getJson(route('admin.vue_js_select.select.options', [
        'entityName' => 'attributes',
        'filters'    => [['column' => 'id', 'operator' => $operator, 'value' => $value]],
    ]))->assertUnprocessable()->assertJsonValidationErrors('filters.0.value');
})->with([
    'equality' => ['=', 'abc'],
    'IN'       => ['IN', ['1', 'abc']],
    'like'     => ['like', '%1%'],
]);

it('rejects identifier values that do not match the column type', function (): void {
    $this->loginAsAdmin();

    $this->getJson(route('admin.vue_js_select.select.options', [
        'entityName'  => 'channel',
        'identifiers' => ['columnName' => 'id', 'values' => ['abc']],
    ]))->assertUnprocessable()->assertJsonValidationErrors('identifiers.values');
});

it('still filters on a numeric column with a numeric value', function (): void {
    $this->loginAsAdmin();

    $sku = Attribute::query()->where('code', 'sku')->value('id');

    $this->getJson(route('admin.vue_js_select.select.options', [
        'entityName' => 'attributes',
        'filters'    => [['column' => 'id', 'operator' => 'IN', 'value' => [(string) $sku]]],
    ]))->assertOk()->assertJsonPath('options.0.code', 'sku');
});
