<?php

// Idempotent E2E prereq for product-discard-changes.spec.js: a family whose
// group exposes one attribute of each rich type (WYSIWYG, image, gallery, file)
// plus a Simple product on it. Names are fixed fixture strings, not trans() keys,
// because this is test scaffolding that never ships. Run once per env:
//   php artisan tinker tests/e2e-pw/scripts/seed-discard-qa-fixture.php

use Webkul\Attribute\Models\AttributeFamilyProxy;
use Webkul\Attribute\Models\AttributeGroupProxy;
use Webkul\Attribute\Models\AttributeProxy;
use Webkul\Attribute\Repositories\AttributeFamilyRepository;
use Webkul\Attribute\Repositories\AttributeGroupRepository;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Core\Models\LocaleProxy;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Models\ProductProxy;
use Webkul\Product\Repositories\ProductRepository;

$groupCode = 'e2e_media_qa';
$familyCode = 'e2e_media_qa';
$productSku = 'E2E-MEDIA-QA-001';

$attributes = [
    ['code' => 'e2e_qa_wysiwyg', 'type' => 'textarea', 'name' => 'E2E QA WYSIWYG', 'wysiwyg' => true],
    ['code' => 'e2e_qa_image', 'type' => 'image', 'name' => 'E2E QA Image'],
    ['code' => 'e2e_qa_gallery', 'type' => 'gallery', 'name' => 'E2E QA Gallery'],
    ['code' => 'e2e_qa_file', 'type' => 'file', 'name' => 'E2E QA File', 'extensions' => ['pdf']],
];

$localeCodes = LocaleProxy::modelClass()::query()->pluck('code')->all();

$translatedNames = fn (string $name): array => collect($localeCodes)
    ->mapWithKeys(fn (string $localeCode): array => [$localeCode => ['name' => $name]])
    ->all();

if (! AttributeGroupProxy::modelClass()::where('code', $groupCode)->exists()) {
    app(AttributeGroupRepository::class)->create(array_merge(['code' => $groupCode], $translatedNames('E2E QA Media')));
}

foreach ($attributes as $definition) {
    if (AttributeProxy::modelClass()::where('code', $definition['code'])->exists()) {
        continue;
    }

    app(AttributeRepository::class)->create(array_merge([
        'code'               => $definition['code'],
        'type'               => $definition['type'],
        'enable_wysiwyg'     => ! empty($definition['wysiwyg']) ? 1 : 0,
        'value_per_locale'   => 0,
        'value_per_channel'  => 0,
        'is_required'        => 0,
        'is_unique'          => 0,
        'allowed_extensions' => $definition['extensions'] ?? null,
    ], $translatedNames($definition['name'])));
}

if (! AttributeFamilyProxy::modelClass()::where('code', $familyCode)->exists()) {
    $groupId = AttributeGroupProxy::modelClass()::where('code', $groupCode)->value('id');

    app(AttributeFamilyRepository::class)->create(array_merge([
        'code'             => $familyCode,
        'status'           => 1,
        'attribute_groups' => [
            $groupId => [
                'position'          => 1,
                'custom_attributes' => [
                    ['code' => 'sku'],
                    ['code' => 'e2e_qa_wysiwyg'],
                    ['code' => 'e2e_qa_image'],
                    ['code' => 'e2e_qa_gallery'],
                    ['code' => 'e2e_qa_file'],
                ],
            ],
        ],
    ], $translatedNames('E2E QA Media')));
}

if (! ProductProxy::modelClass()::where('sku', $productSku)->exists()) {
    app(ProductRepository::class)->create([
        'sku'                 => $productSku,
        'type'                => ProductType::Simple->value,
        'attribute_family_id' => AttributeFamilyProxy::modelClass()::where('code', $familyCode)->value('id'),
    ]);
}

echo "discard QA fixture ready\n";
