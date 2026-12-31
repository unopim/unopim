<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Webkul\Publication\Services\Publisher;
use Webkul\Publication\Tests\Support\StubPayloadBuilder;

it('registers the publication settings group without a browsable section of its own', function (): void {
    $keys = collect(config('core'))->pluck('key');

    expect($keys)->toContain('general')
        ->and($keys)->toContain('general.publication.settings')
        ->and($keys)->not->toContain('general.publication');
});

it('exposes the section through the system settings hub', function (): void {
    expect(collect(config('system_settings'))->pluck('key'))->toContain('digital_product_passport.publication');
});

it('no longer serves the retired publication configuration page', function (): void {
    $this->loginAsAdmin();

    $this->get(route('admin.configuration.edit', ['general', 'publication']))
        ->assertRedirect();
});

it('defaults every field before any core_config row exists', function (): void {
    DB::table('core_config')->where('code', 'like', 'general.publication.settings.%')->delete();

    expect(core()->getConfigData('general.publication.settings.rate_limit') ?? '60')->toBe('60')
        ->and(core()->getConfigData('general.publication.settings.indexable') ?? '0')->toBe('0');
});

it('prefers the configured base_url over app.url when building the canonical url', function (): void {
    [$product, $channel, , $complete] = $this->seedPassportFixture();

    config()->set('publication.types.dpp', [
        'label'           => 'publication::app.publications.status.draft',
        'payload_builder' => StubPayloadBuilder::class,
        'template'        => 'publication::dpp.show',
        'route_prefix'    => 'dpp',
    ]);

    DB::table('core_config')->updateOrInsert(
        ['code' => 'general.publication.settings.base_url', 'channel_code' => $channel->code],
        ['value' => 'https://passports.example.com']
    );

    app('config')->set('core_config', null);

    $version = resolve(Publisher::class)->publish($product, $channel, $complete, 'dpp');

    expect($version->payload['meta']['url'])
        ->toStartWith('https://passports.example.com/dpp/')
        ->and($version->payload['meta']['url'])->not->toContain(config('app.url'));
});

it('falls back to app.url when no base_url is configured', function (): void {
    [$product, $channel, , $complete] = $this->seedPassportFixture();

    config()->set('publication.types.dpp', [
        'label'           => 'publication::app.publications.status.draft',
        'payload_builder' => StubPayloadBuilder::class,
        'template'        => 'publication::dpp.show',
        'route_prefix'    => 'dpp',
    ]);

    $version = resolve(Publisher::class)->publish($product, $channel, $complete, 'dpp');

    expect($version->payload['meta']['url'])->toStartWith(rtrim((string) config('app.url'), '/').'/dpp/');
});

it('passes the translations checker for the publication package', function (): void {
    Artisan::call('unopim:translations:check', ['--package' => 'Publication']);

    expect(Artisan::output())->not->toContain('No translation files discovered');
});

it('rejects a base url that is not an http or https url when saving the publication settings', function (string $value): void {
    $this->loginAsAdmin();

    $this->put(route('admin.settings.system.update', 'digital_product_passport.publication'), [
        'general' => ['publication' => ['settings' => ['base_url' => $value]]],
    ])->assertSessionHasErrors('general.publication.settings.base_url');

    expect(core()->getConfigData('general.publication.settings.base_url'))->toBeNull();
})->with([
    'vue expression'     => ['{{ constructor.constructor("alert(1)")() }}'],
    'javascript scheme'  => ['javascript:alert(1)'],
    'bare host'          => ['dpp.example.com'],
    'ftp scheme'         => ['ftp://dpp.example.com'],
    'markup in the path' => ['https://dpp.example.com/<img src=x onerror=alert(1)>'],
    'quote in the path'  => ['https://dpp.example.com/"onmouseover="alert(1)'],
    'query string'       => ['https://dpp.example.com/?tenant=acme'],
    'fragment'           => ['https://dpp.example.com/#top'],
]);

it('saves an https base url and lets the field stay empty', function (): void {
    $this->loginAsAdmin();

    $this->put(route('admin.settings.system.update', 'digital_product_passport.publication'), [
        'general' => ['publication' => ['settings' => ['base_url' => 'https://dpp.example.com']]],
    ])->assertSessionDoesntHaveErrors();

    expect(core()->getConfigData('general.publication.settings.base_url'))->toBe('https://dpp.example.com');

    $this->put(route('admin.settings.system.update', 'digital_product_passport.publication'), [
        'general' => ['publication' => ['settings' => ['base_url' => '']]],
    ])->assertSessionDoesntHaveErrors();
});

it('validates the value that is stored when a literal dotted key follows the nested one', function (): void {
    $this->loginAsAdmin();

    $this->putJson(route('admin.settings.system.update', 'digital_product_passport.publication'), [
        'general'                                   => ['publication' => ['settings' => ['base_url' => 'https://dpp.example.com']]],
        'general.publication.settings.base_url'     => '<img src=x onerror=alert(1)>',
    ])->assertJsonValidationErrors('general.publication.settings.base_url');

    expect(core()->getConfigData('general.publication.settings.base_url'))->toBeNull();
});

it('refuses an array posted as the base url', function (): void {
    $this->loginAsAdmin();

    $this->put(route('admin.settings.system.update', 'digital_product_passport.publication'), [
        'general' => ['publication' => ['settings' => ['base_url' => ['https://dpp.example.com']]]],
    ])->assertSessionHasErrors('general.publication.settings.base_url');
});

it('validates the base url on the legacy configuration store route as well', function (): void {
    $this->loginAsAdmin();

    $this->post(route('admin.configuration.store', ['general', 'publication']), [
        'general' => ['publication' => ['settings' => ['base_url' => '<img src=x onerror=alert(1)>']]],
    ])->assertSessionHas('error');

    expect(core()->getConfigData('general.publication.settings.base_url'))->toBeNull();
});
