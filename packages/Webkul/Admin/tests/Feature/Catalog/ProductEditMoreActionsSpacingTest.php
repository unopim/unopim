<?php

use Illuminate\Support\Facades\DB;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Models\Product;

it('separates the more-actions dropdown from the side rail collapse toggle', function (): void {
    $this->loginAsAdmin();

    DB::table('core_config')->updateOrInsert(
        ['code' => 'general.magic_ai.translation.enabled', 'channel_code' => null, 'locale_code' => null],
        ['value' => '1', 'created_at' => now(), 'updated_at' => now()]
    );

    $product = Product::factory()->create(['type' => ProductType::Simple->value]);

    $content = $this->get(route('admin.catalog.products.edit', $product->id))
        ->assertOk()
        ->getContent();

    expect($content)->toMatch('/<div class="flex gap-4 items-center ltr:ml-auto rtl:mr-auto">\s*.*?class="relative inline-block text-left".*?data-side-rail-toggle/s');
});
