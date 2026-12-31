<?php

use Illuminate\Support\Facades\Lang;
use Webkul\Admin\Helpers\JobTypeOptions;

it('orders job types by translated label and preserves their IDs', function (): void {
    app()->setLocale('fr');
    Lang::addLines(['jobs.categories' => 'Catégories', 'jobs.users' => 'Équipe', 'jobs.products' => 'Produits'], 'fr');

    expect(JobTypeOptions::from([
        'products'   => ['title' => 'jobs.products'],
        'users'      => ['title' => 'jobs.users'],
        'categories' => ['title' => 'jobs.categories'],
    ]))->toBe([
        ['id' => 'categories', 'label' => 'Catégories'],
        ['id' => 'users', 'label' => 'Équipe'],
        ['id' => 'products', 'label' => 'Produits'],
    ]);
});

it('sorts Å before Z in English and keeps numeric registry IDs', function (): void {
    app()->setLocale('en');

    expect(array_column(JobTypeOptions::from([
        42 => ['title' => 'Zoner'],
        17 => ['title' => 'Återförsäljare'],
    ]), 'id'))->toBe([17, 42]);
});

it('sorts Å after Z in Swedish', function (): void {
    app()->setLocale('sv');

    expect(array_column(JobTypeOptions::from([
        'resellers' => ['title' => 'Återförsäljare'],
        'zones'     => ['title' => 'Zoner'],
    ]), 'id'))->toBe(['zones', 'resellers']);
});

it('renders the job type options in label order', function (string $registry, string $route): void {
    $this->loginAsAdmin();

    config([
        "{$registry}.products.title"   => 'Middle products',
        "{$registry}.categories.title" => 'Zulu categories',
        "{$registry}.attributes.title" => 'Alpha attributes',
    ]);

    $this->get(route($route))
        ->assertOk()
        ->assertSeeInOrder(['Alpha attributes', 'Middle products', 'Zulu categories']);
})->with([
    'import' => ['importers', 'admin.settings.data_transfer.imports.create'],
    'export' => ['exporters', 'admin.settings.data_transfer.exports.create'],
]);
