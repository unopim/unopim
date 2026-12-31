<?php

use BaconQrCode\Exception\WriterException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Webkul\Core\Models\CoreConfig;

it('serves an SVG QR carrier for a published passport', function (): void {
    $version = $this->publishedPassportFixture();

    $response = $this->get('/p/'.$version->publication->uuid.'/carrier.svg');

    $response->assertOk();
    $response->assertHeader('Content-Type', 'image/svg+xml');

    // Cache-Control isn't asserted: the global NoCacheMiddleware merges no-store over the controller's value.
    expect($response->getContent())->toContain('<svg');
});

it('404s a carrier for an unknown uuid', function (): void {
    $this->publishedPassportFixture();

    $this->get('/p/'.Str::uuid().'/carrier.svg')->assertNotFound();
});

it('404s a carrier when the channel public tier is disabled', function (): void {
    $version = $this->publishedPassportFixture();

    CoreConfig::query()
        ->where('code', 'general.publication.settings.enabled')
        ->update(['value' => '0']);

    $this->get('/p/'.$version->publication->uuid.'/carrier.svg')->assertNotFound();
});

it('404s and logs when the carrier picture cannot be drawn', function (): void {
    $version = $this->publishedPassportFixture();
    $publication = $version->publication;

    DB::table('publications')->where('id', $publication->id)->update([
        'gtin'             => '4006381333931',
        'alias_identifier' => 'gs1',
    ]);

    CoreConfig::query()->updateOrCreate(
        ['code' => 'general.publication.settings.base_url', 'channel_code' => $publication->channel->code, 'locale_code' => null],
        ['value' => 'https://dpp.example.com/'.str_repeat('a', 3500)],
    );

    Log::spy();

    $this->get('/p/'.$publication->uuid.'/carrier.svg')->assertNotFound();

    Log::shouldHaveReceived('error')
        ->withArgs(fn (string $message, array $context): bool => ($context['exception'] ?? null) instanceof WriterException)
        ->once();
});
