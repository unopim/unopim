<?php

use Webkul\User\Tests\Concerns\UserAssertions;
use Webkul\Webhook\Models\Webhook;
use Webkul\Webhook\Models\WebhookLog;

uses(UserAssertions::class);

it('escapes the webhook name in the logs grid', function () {
    $this->loginAsAdmin();

    $webhook = Webhook::create([
        'name'      => '<img src=x onerror=alert(1)>',
        'url'       => 'https://8.8.8.8/hook',
        'is_active' => true,
        'events'    => ['product.updated'],
    ]);

    WebhookLog::create([
        'webhook_id' => $webhook->id,
        'sku'        => 'XSS-LOG-1',
        'event'      => 'product.updated',
        'user'       => 'tester',
        'status'     => true,
        'http_code'  => 200,
    ]);

    $this->getJson(route('webhook.logs.for-webhook', $webhook->id))
        ->assertOk()
        ->assertJsonPath('records.0.webhook_id', '&lt;img src=x onerror=alert(1)&gt;');
});
