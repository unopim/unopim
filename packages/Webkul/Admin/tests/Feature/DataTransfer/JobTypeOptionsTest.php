<?php

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Lang;
use Webkul\Admin\Helpers\JobTypeOptions;
use Webkul\DataTransfer\Models\JobInstances;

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

it('uses the title key when a translation resolves to a group', function (): void {
    app()->setLocale('fr');
    Lang::addLines(['jobs.extension' => 'Extension'], 'en');
    Lang::addLines(['jobs.extension.title' => 'Extension', 'jobs.products' => 'Produits'], 'fr');

    expect(JobTypeOptions::from([
        'products'  => ['title' => 'jobs.products'],
        'extension' => ['title' => 'jobs.extension'],
    ]))->toBe([
        ['id' => 'extension', 'label' => 'jobs.extension'],
        ['id' => 'products', 'label' => 'Produits'],
    ]);
});

it('orders the entity type select and keeps the default or saved selection', function (string $type, string $action): void {
    $this->loginAsAdmin();

    $registry = $type.'ers';
    config([$registry => Arr::only(config($registry), ['products', 'categories', 'attributes'])]);
    config([
        "{$registry}.products.title"   => 'Middle products',
        "{$registry}.categories.title" => 'Zulu categories',
        "{$registry}.attributes.title" => 'Alpha attributes',
    ]);

    $parameters = [];

    if ($action === 'edit') {
        $factory = $type === 'import' ? JobInstances::factory()->importJob() : JobInstances::factory()->exportJob();
        $parameters['id'] = $factory->entityProduct()->create()->id;
    }

    $html = $this->get(route("admin.settings.data_transfer.{$type}s.{$action}", $parameters))
        ->assertOk()
        ->getContent();

    expect(preg_match('/(?<field><v-field\b[^>]*>)\s*<v-select-handler\b[^>]*name="entity_type"[^>]*\boptions="(?<options>[^"]+)"/', $html, $matches))->toBe(1);

    expect(json_decode(html_entity_decode($matches['options']), true, flags: JSON_THROW_ON_ERROR))->toBe([
        ['id' => 'attributes', 'label' => 'Alpha attributes'],
        ['id' => 'products', 'label' => 'Middle products'],
        ['id' => 'categories', 'label' => 'Zulu categories'],
    ]);

    if ($action === 'create') {
        expect($matches['field'])->toContain('v-model="entityType"')
            ->and($html)->toContain('entityType: "categories"');
    } else {
        expect($matches['field'])->toContain('value="products"');
    }
})->with(['import', 'export'])->with(['create', 'edit']);
