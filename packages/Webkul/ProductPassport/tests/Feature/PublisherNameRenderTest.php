<?php

use Webkul\Publication\Services\Publisher;

it('renders the publisher name with v-pre so the admin app never compiles it', function (string $page): void {
    [$product, $context] = $this->productWithSecretAndDppAttributes();

    $this->enablePassportPublishing($context->channel->code);

    $admin = $this->loginWithPermissions('all');

    $admin->forceFill(['name' => '{{ 7 * 7 }}'])->save();

    $version = resolve(Publisher::class)->publish($product, $context->channel, $context->locale, 'dpp', $admin->id);

    $url = $page === 'versions'
        ? route('admin.catalog.passports.versions', $version->publication_id)
        : route('admin.catalog.products.edit', ['id' => $product->id, 'channel' => $context->channel->code, 'locale' => $context->locale->code]);

    $this->get($url)
        ->assertOk()
        ->assertSee('<span v-pre>{{ 7 * 7 }}</span>', false);
})->with([
    'versions page'      => ['versions'],
    'product edit panel' => ['product'],
]);
