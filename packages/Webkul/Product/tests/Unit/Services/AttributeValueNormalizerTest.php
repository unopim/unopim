<?php

use Webkul\Attribute\Contracts\AttributeNormalizerInterface;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Services\AttributeNormalizerFactory;
use Webkul\Attribute\Services\AttributeService;
use Webkul\Product\Services\AttributeValueNormalizer;
use Webkul\Product\Type\AbstractType;

beforeEach(function (): void {
    $this->attribute = new Attribute;
    $this->attribute->code = 'numeric_zero';
    $this->attribute->type = 'text';

    $attributeService = Mockery::mock(AttributeService::class);
    $attributeService->shouldReceive('findAttributeByCode')
        ->once()
        ->with('numeric_zero')
        ->andReturn($this->attribute);

    $this->normalizerFactory = Mockery::mock(AttributeNormalizerFactory::class);
    $this->normalizer = new AttributeValueNormalizer($attributeService, $this->normalizerFactory);
});

it('passes zero numeric values to the attribute normalizer', function (mixed $value, string $method): void {
    $attributeNormalizer = Mockery::mock(AttributeNormalizerInterface::class);
    $attributeNormalizer->shouldReceive('normalize')
        ->once()
        ->with($value, $this->attribute, Mockery::type('array'))
        ->andReturn($value);

    $this->normalizerFactory->shouldReceive('getNormalizer')
        ->once()
        ->with('text')
        ->andReturn($attributeNormalizer);

    $values = ['numeric_zero' => $value];

    $result = match ($method) {
        'processedOnAttribute' => $this->normalizer->processedOnAttribute(['numeric_zero'], $values),
        'processedOnRawValues' => $this->normalizer->processedOnRawValues($values),
        'normalize'            => $this->normalizer->normalize([
            AbstractType::COMMON_VALUES_KEY         => ['numeric_zero' => 1],
            AbstractType::CHANNEL_LOCALE_VALUES_KEY => ['default' => ['en_US' => $values]],
        ], ['channel' => 'default', 'locale' => 'en_US']),
    };

    expect($result)->toBe($values);
})->with([
    'integer zero' => [0],
    'string zero'  => ['0'],
])->with([
    'by attribute code' => ['processedOnAttribute'],
    'from raw values'   => ['processedOnRawValues'],
    'from scoped data'  => ['normalize'],
]);

it('still normalizes missing and empty values as null', function (array $values): void {
    $this->normalizerFactory->shouldNotReceive('getNormalizer');

    expect($this->normalizer->processedOnAttribute(['numeric_zero'], $values))
        ->toBe(['numeric_zero' => null]);
})->with([
    'missing' => [[]],
    'null'    => [['numeric_zero' => null]],
    'empty'   => [['numeric_zero' => '']],
]);
