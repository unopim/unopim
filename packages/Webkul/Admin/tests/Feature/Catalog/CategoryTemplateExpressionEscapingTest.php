<?php

use Webkul\Category\Models\Category;

beforeEach(function () {
    $this->loginAsAdmin();
});

it('prevents Vue template evaluation in the parent path label on the create panel', function () {
    $payload = "{{_openBlock.constructor('alert(2)')()}}";

    $category = Category::factory()->create([
        'parent_id'       => null,
        'additional_data' => [
            'locale_specific' => [
                'en_US' => [
                    'name' => $payload,
                ],
            ],
        ],
    ]);

    $response = $this->get(route('admin.catalog.categories.index', [
        'panel'     => 'create',
        'parent_id' => $category->id,
    ]))->assertOk();

    $content = $response->getContent();

    expect($content)->toMatch(
        '/<span[^>]*ref="parentPathLabel"[^>]*>\s*<span\s+v-pre>'.preg_quote(e($payload), '/').'<\/span>\s*<\/span>/'
    );
});

it('prevents Vue template evaluation in root category names on the tree overview', function () {
    $payload = '{{7**7}}';

    Category::factory()->create([
        'parent_id'       => null,
        'additional_data' => [
            'locale_specific' => [
                'en_US' => [
                    'name' => $payload,
                ],
            ],
        ],
    ]);

    $response = $this->get(route('admin.catalog.categories.index', ['view' => 'tree']))
        ->assertOk();

    $content = $response->getContent();

    expect($content)->toMatch(
        '/<span[^>]*class="flex-1 text-sm text-gray-800 dark:text-white truncate"[^>]*v-pre[^>]*>\s*'.preg_quote(e($payload), '/').'\s*<\/span>/'
    );
});
