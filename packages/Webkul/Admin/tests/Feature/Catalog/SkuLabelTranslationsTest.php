<?php

$packages = dirname(__DIR__, 4);

it('names the SKU with the acronym or a real product-code term in every locale', function (string $locale) use ($packages): void {
    foreach (['Admin', 'DataTransfer'] as $package) {
        $labels = [];

        $translations = require "{$packages}/{$package}/src/Resources/lang/{$locale}/app.php";

        array_walk_recursive($translations, function (mixed $value, string|int $key) use (&$labels): void {
            if (in_array($key, ['sku', 'sku-value', 'variant-sku'], true) && is_string($value)) {
                $labels[] = $value;
            }
        });

        expect($labels)->not->toBeEmpty()
            ->each->toMatch('/SKU|رمز المنتج|رمز التخزين|Артикул|库存单位|Artikelnummer/u');
    }
})->with(array_map('basename', glob(dirname(__DIR__, 3).'/src/Resources/lang/*', GLOB_ONLYDIR)));
