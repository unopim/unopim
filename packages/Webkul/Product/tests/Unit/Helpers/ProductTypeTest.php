<?php

use Webkul\Product\Enums\ProductType;
use Webkul\Product\Helpers\ProductType as ProductTypeHelper;
use Webkul\Product\Type\Simple;

describe('isProductType', function () {
    it('returns true for simple product type', function () {
        expect(ProductTypeHelper::isProductType(ProductType::Simple->value))->toBeTrue();
    });

    it('returns true for configurable product type', function () {
        expect(ProductTypeHelper::isProductType(ProductType::Configurable->value))->toBeTrue();
    });

    it('returns false for a nonexistent product type', function () {
        expect(ProductTypeHelper::isProductType('nonexistent'))->toBeFalse();
    });

    it('returns false for an empty string product type', function () {
        expect(ProductTypeHelper::isProductType(''))->toBeFalse();
    });
});

describe('hasVariants', function () {
    it('returns false for simple product type', function () {
        expect(ProductTypeHelper::hasVariants(ProductType::Simple->value))->toBeFalse();
    });

    it('returns true for configurable product type', function () {
        expect(ProductTypeHelper::hasVariants(ProductType::Configurable->value))->toBeTrue();
    });
});

describe('getAllTypesHavingVariants', function () {
    it('returns an array containing configurable', function () {
        $types = ProductTypeHelper::getAllTypesHavingVariants();

        expect($types)->toBeArray()
            ->and($types)->toContain(ProductType::Configurable->value);
    });

    it('does not include simple in the variant types', function () {
        $types = ProductTypeHelper::getAllTypesHavingVariants();

        expect($types)->not->toContain(ProductType::Simple->value);
    });

    it('returns a non-empty array', function () {
        $types = ProductTypeHelper::getAllTypesHavingVariants();

        expect($types)->not->toBeEmpty();
    });
});

describe('identifierLabel', function (): void {
    it('returns the label a product type declares', function (): void {
        expect(ProductTypeHelper::identifierLabel(ProductType::Configurable->value))
            ->toBe(trans('product::app.identifier.code'));
    });

    it('falls back to the SKU label for a type without one', function (): void {
        expect(ProductTypeHelper::identifierLabel(ProductType::Simple->value))
            ->toBe(trans('product::app.identifier.sku'));
    });

    it('falls back to the SKU label for an unknown or missing type', function (): void {
        expect(ProductTypeHelper::identifierLabel('nonexistent'))->toBe(trans('product::app.identifier.sku'))
            ->and(ProductTypeHelper::identifierLabel(null))->toBe(trans('product::app.identifier.sku'));
    });

    it('uses the label of a product type registered by a package', function (): void {
        config(['product_types.bundle' => [
            'key'              => 'bundle',
            'name'             => 'Bundle',
            'class'            => Simple::class,
            'sort'             => 4,
            'identifier_label' => 'Bundle code',
        ]]);

        expect(ProductTypeHelper::identifierLabel('bundle'))->toBe('Bundle code');
    });
});
