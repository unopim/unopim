<?php

it('includes the date input and range options on the created date filter', function (string $route): void {
    $this->loginAsAdmin();

    config(['elasticsearch.enabled' => false]);

    $columns = $this->getJson(route($route, ['managedColumns' => ['created_at']]), [
        'X-Requested-With' => 'XMLHttpRequest',
    ])->assertOk()->json('columns');

    $filter = collect($columns)->firstWhere('index', 'created_at');

    expect($filter['input_type'])->toBe('date')
        ->and(array_column($filter['options'], 'name'))->toContain('today', 'yesterday');
})->with([
    'standard grid' => 'admin.catalog.attributes.index',
    'product grid'  => 'admin.catalog.products.index',
]);
