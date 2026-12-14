<?php

use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Services\AttributeNormalizerFactory;
use Webkul\Attribute\Services\AttributeService;
use Webkul\Product\Services\AttributeValueNormalizer;

it('normalizes zero numeric values instead of treating them as empty', function (mixed $value): void {
    $attribute = new Attribute;
    $attribute->code = 'numeric_zero';
    $attribute->type = 'text';

    $attributeService = Mockery::mock(AttributeService::class);
    $attributeService->shouldReceive('findAttributeByCode')
        ->once()
        ->with('numeric_zero')
        ->andReturn($attribute);

    $normalizer = new AttributeValueNormalizer($attributeService, app(AttributeNormalizerFactory::class));

    expect($normalizer->processedOnAttribute(['numeric_zero'], ['numeric_zero' => $value]))
        ->toBe(['numeric_zero' => $value]);
})->with([
    'integer zero' => [0],
    'string zero'  => ['0'],
]);

it('still normalizes missing and empty values as null', function (mixed $value): void {
    $attribute = new Attribute;
    $attribute->code = 'numeric_zero';
    $attribute->type = 'text';

    $attributeService = Mockery::mock(AttributeService::class);
    $attributeService->shouldReceive('findAttributeByCode')
        ->once()
        ->with('numeric_zero')
        ->andReturn($attribute);

    $normalizer = new AttributeValueNormalizer($attributeService, app(AttributeNormalizerFactory::class));

    expect($normalizer->processedOnAttribute(['numeric_zero'], ['numeric_zero' => $value]))
        ->toBe(['numeric_zero' => null]);
})->with([
    'null'  => [null],
    'empty' => [''],
]);
