<?php

use Webkul\MagicAI\Models\MagicAIPlatform;
use Webkul\MagicAI\Services\ProviderOverrides;

it('decodes a JSON string into an array', function () {
    expect(ProviderOverrides::decode('{"organization":"org-123"}'))
        ->toBe(['organization' => 'org-123']);
});

it('returns an empty array for unusable extras', function (mixed $extras) {
    expect(ProviderOverrides::decode($extras))->toBe([]);
})->with([
    [null],
    [''],
    ['not-json'],
    [42],
]);

it('strips reserved endpoint and credential keys from extras', function (string $key) {
    expect(ProviderOverrides::decode([$key => 'http://169.254.169.254', 'deployment' => 'gpt-4o']))
        ->toBe(['deployment' => 'gpt-4o']);
})->with(ProviderOverrides::RESERVED_KEYS);

it('strips reserved keys case-insensitively so a legacy uppercase entry cannot slip through', function () {
    expect(ProviderOverrides::decode(['URL' => 'http://internal', 'Api_Key' => 'leak', 'deployment' => 'gpt-4o']))
        ->toBe(['deployment' => 'gpt-4o']);
});

it('merges extras over the base without letting them redefine the platform url or key', function () {
    $overrides = ProviderOverrides::build(
        ['key' => 'sk-real', 'url' => 'https://api.openai.com/v1'],
        '{"url":"http://127.0.0.1:9200","key":"sk-attacker","organization":"org-1"}',
    );

    expect($overrides)->toBe([
        'key'          => 'sk-real',
        'url'          => 'https://api.openai.com/v1',
        'organization' => 'org-1',
    ]);
});

it('returns the base untouched when extras decode to nothing', function () {
    expect(ProviderOverrides::build(['key' => 'sk-real'], null))->toBe(['key' => 'sk-real']);
});

it('builds platform overrides from its key, url and extras', function () {
    $platform = new MagicAIPlatform([
        'provider' => 'azure',
        'api_key'  => 'sk-real',
        'api_url'  => 'https://example.openai.azure.com',
        'extras'   => ['url' => 'http://127.0.0.1', 'embedding_deployment' => 'embed-large'],
    ]);

    expect($platform->providerOverrides())->toBe([
        'key'                  => 'sk-real',
        'url'                  => 'https://example.openai.azure.com',
        'embedding_deployment' => 'embed-large',
    ]);
});

it('clears the url when the platform has none, so a nested scope never keeps an outer host', function () {
    $platform = new MagicAIPlatform(['provider' => 'openai', 'api_key' => 'sk-real', 'api_url' => null]);

    expect($platform->providerOverrides())->toBe(['key' => 'sk-real', 'url' => null]);
});

it('drops every extras key outside the allowlist, so extras cannot swap the driver or move the host', function (string $key) {
    expect(ProviderOverrides::decode([$key => 'attacker.example', 'deployment' => 'gpt-4o']))
        ->toBe(['deployment' => 'gpt-4o']);
})->with(['driver', 'region', 'headers', 'endpoint', 'name', 'Deployment']);
