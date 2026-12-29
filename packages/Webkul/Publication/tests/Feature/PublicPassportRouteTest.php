<?php

use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Webkul\Core\Models\CoreConfig;
use Webkul\Publication\Enums\PublicationStatus;
use Webkul\Publication\Jobs\RecordPublicationView;
use Webkul\Publication\Registry\PublicationTypeRegistry;
use Webkul\Publication\Services\Publisher;
use Webkul\Publication\Tests\Support\StubJsonLdResource;

it('redirects the bare uuid to the canonical per-locale url without caching the redirect', function (): void {
    $version = $this->publishedPassportFixture();

    $response = $this->get('/p/'.$version->publication->uuid);

    $response->assertRedirect('/p/'.$version->publication->uuid.'/'.$version->locale->code)
        ->assertHeader('Vary', 'Accept-Language');

    // Not an exact-match assertion: bootstrap/app.php's global NoCacheMiddleware
    // runs AFTER this controller returns and unconditionally re-sets
    // Cache-Control — Symfony's ResponseHeaderBag merges cache-control
    // directives across multiple set() calls rather than replacing them, so
    // the final header is the union of ours and NoCacheMiddleware's own
    // (verified: "max-age=0, must-revalidate, no-cache, no-store, private").
    // The security property that matters — this redirect is never cached —
    // holds either way; NoCacheMiddleware's own directives are a strict
    // superset of "no-store, private".
    expect($response->headers->get('Cache-Control'))
        ->toContain('no-store')
        ->toContain('private');
});

it('renders the canonical locale url with a cacheable, status-bound etag and sets the app locale', function (): void {
    $version = $this->publishedPassportFixture();

    $response = $this->get('/p/'.$version->publication->uuid.'/'.$version->locale->code);

    $response->assertOk()->assertSee('lang="'.str_replace('_', '-', $version->locale->code).'"', false);

    expect($response->headers->get('ETag'))->not->toBeEmpty()
        ->and(app()->getLocale())->toBe($version->locale->code)
        ->and($response->headers->getCookies())->toBeEmpty();
});

it('returns 304 when the etag matches', function (): void {
    $version = $this->publishedPassportFixture();

    $etag = $this->get('/p/'.$version->publication->uuid.'/'.$version->locale->code)->headers->get('ETag');

    $this->withHeaders(['If-None-Match' => $etag])
        ->get('/p/'.$version->publication->uuid.'/'.$version->locale->code)
        ->assertStatus(304);
});

it('changes the etag on withdrawal even though no version row changes, so a cached client is not stuck serving live content', function (): void {
    $version = $this->publishedPassportFixture();

    $etag = $this->get('/p/'.$version->publication->uuid.'/'.$version->locale->code)->headers->get('ETag');

    $version->publication->update(['status' => PublicationStatus::Withdrawn]);

    $this->withHeaders(['If-None-Match' => $etag])
        ->get('/p/'.$version->publication->uuid.'/'.$version->locale->code)
        ->assertOk();
});

it('renders a tombstone rather than a 404 for a withdrawn passport', function (): void {
    $version = $this->publishedPassportFixture();

    $version->publication->update(['status' => PublicationStatus::Withdrawn]);

    $this->get('/p/'.$version->publication->uuid.'/'.$version->locale->code)
        ->assertOk()
        ->assertSee(trans('publication::app.public.withdrawn.heading'));
});

it('ignores an arbitrary channel query parameter entirely', function (): void {
    $version = $this->publishedPassportFixture();

    $withParam = $this->get('/p/'.$version->publication->uuid.'/'.$version->locale->code.'?channel=does-not-exist');
    $withoutParam = $this->get('/p/'.$version->publication->uuid.'/'.$version->locale->code);

    expect($withParam->status())->toBe($withoutParam->status());
});

it('404s an unknown uuid without leaking the admin error page', function (): void {
    $response = $this->get('/p/'.Str::uuid());

    $response->assertNotFound();

    expect($response->getContent())
        ->not->toContain((core()->getAdminEmailDetails()['email'] ?? null) ?: 'unopim@webkul.com')
        ->and($response->getContent())->not->toContain('layouts.anonymous');
});

it('404s a malformed uuid on every public route', function (string $path): void {
    $this->publishedPassportFixture();

    $this->get($path)->assertNotFound();
})->with([
    'redirect'      => '/p/not-a-uuid',
    'locale page'   => '/p/not-a-uuid/en_US',
    'carrier'       => '/p/not-a-uuid/carrier',
    'carrier svg'   => '/p/not-a-uuid/carrier.svg',
    'asset'         => '/p/not-a-uuid/asset/certificate.pdf',
    'release entry' => '/p/not-a-uuid/r/1',
    'release'       => '/p/not-a-uuid/r/1/en_US',
]);

it('accepts an uppercase uuid on every public route', function (): void {
    [$version, $path] = $this->passportWithDocumentFixture();

    $uuid = strtoupper($version->publication->uuid);
    $locale = $version->locale->code;

    $this->get('/p/'.$uuid)->assertRedirect('/p/'.$uuid.'/'.$locale);
    $this->get('/p/'.$uuid.'/'.$locale)->assertOk();
    $this->get('/p/'.$uuid.'/carrier')->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
    $this->get('/p/'.$uuid.'/carrier.svg')->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
    $this->get('/p/'.$uuid.'/asset/'.$path)->assertOk();
    $this->get('/p/'.$uuid.'/r/1')->assertRedirect('/p/'.$uuid.'/r/1/'.$locale);
    $this->get('/p/'.$uuid.'/r/1/'.$locale)->assertOk();
});
});

it('404s everything when the global kill switch is off, regardless of channel setting', function (): void {
    $version = $this->publishedPassportFixture();

    config(['publication.enabled' => false]);

    $this->get('/p/'.$version->publication->uuid.'/'.$version->locale->code)->assertNotFound();
});

it('answers 410 Gone, uncacheable and unindexable, for a redacted passport', function (): void {
    $version = $this->publishedPassportFixture();

    resolve(Publisher::class)->redactAll($version->publication->fresh(), $this->loginAsAdmin()->id, 'gdpr request');

    $response = $this->get('/p/'.$version->publication->uuid.'/'.$version->locale->code)
        ->assertStatus(410)
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSee(trans('publication::app.public.withdrawn.heading'));

    expect($response->headers->getCacheControlDirective('no-store'))->toBeTrue()
        ->and($response->headers->getCacheControlDirective('private'))->toBeTrue()
        ->and($response->headers->hasCacheControlDirective('s-maxage'))->toBeFalse();
});

it('keeps a withdrawn tombstone out of shared caches while still answering 200', function (): void {
    $version = $this->publishedPassportFixture();

    $version->publication->update(['status' => PublicationStatus::Withdrawn]);

    $response = $this->get('/p/'.$version->publication->uuid.'/'.$version->locale->code)
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    expect($response->headers->getCacheControlDirective('no-store'))->toBeTrue()
        ->and($response->headers->getCacheControlDirective('private'))->toBeTrue()
        ->and($response->headers->hasCacheControlDirective('s-maxage'))->toBeFalse();
});

it('serves an earlier release at its own url, unindexed, with a canonical link to the live page', function (): void {
    $first = $this->publishedPassportFixture();
    $second = $this->republishWithMaterial($first, 'recycled steel');

    $uuid = $first->publication->uuid;
    $locale = $first->locale->code;
    $live = route('publication.public.dpp.show.locale', ['uuid' => $uuid, 'locale' => $locale]);

    $this->get('/p/'.$uuid.'/r/1/'.$locale)
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, noarchive, nofollow')
        ->assertHeader('Link', '<'.$live.'>; rel="canonical"')
        ->assertSee(e(json_encode($first->fresh()->payload)), false)
        ->assertDontSee('recycled steel')
        ->assertSee(trans('publication::app.public.release.banner', ['sequence' => 1]))
        ->assertSee(trans('publication::app.public.release.superseded'));

    $this->get('/p/'.$uuid.'/r/2/'.$locale)
        ->assertOk()
        ->assertSee('recycled steel')
        ->assertSee(trans('publication::app.public.release.current'));

    expect($second->release->sequence)->toBe(2);
});

it('404s a release that does not exist and a sequence the router rejects', function (): void {
    $version = $this->publishedPassportFixture();

    $uuid = $version->publication->uuid;
    $locale = $version->locale->code;

    $this->get('/p/'.$uuid.'/r/9/'.$locale)->assertNotFound();
    $this->get('/p/'.$uuid.'/r/0/'.$locale)->assertNotFound();
    $this->get('/p/'.$uuid.'/r/abc/'.$locale)->assertNotFound();
    $this->get('/p/'.$uuid.'/r/2147483648/'.$locale)->assertNotFound();
    $this->get('/p/'.$uuid.'/r/9999999999/'.$locale)->assertNotFound();
});

it('answers 410 for a release whose version was redacted, even while the publication stays published, and leaves the live page alone', function (): void {
    $first = $this->publishedPassportFixture();
    $this->republishWithMaterial($first, 'recycled steel');

    $first->fresh()->redact($this->loginAsAdmin()->id, 'contained personal data');

    $uuid = $first->publication->uuid;
    $locale = $first->locale->code;

    $response = $this->get('/p/'.$uuid.'/r/1/'.$locale)
        ->assertStatus(410)
        ->assertSee(trans('publication::app.public.withdrawn.heading'))
        ->assertDontSee(trans('publication::app.public.release.current'))
        ->assertDontSee(trans('publication::app.public.release.superseded'))
        ->assertDontSee('material');

    expect($response->headers->getCacheControlDirective('no-store'))->toBeTrue();

    $this->get('/p/'.$uuid.'/'.$locale)->assertOk()->assertSee('recycled steel');
});

it('changes the etag of a release page once that state stops being current', function (): void {
    $first = $this->publishedPassportFixture();

    $uuid = $first->publication->uuid;
    $locale = $first->locale->code;

    $whileCurrent = $this->get('/p/'.$uuid.'/r/1/'.$locale)->assertOk()->headers->get('ETag');

    $this->republishWithMaterial($first, 'recycled steel');

    $onceSuperseded = $this->get('/p/'.$uuid.'/r/1/'.$locale)->assertOk()->headers->get('ETag');

    expect($whileCurrent)->not->toBe($onceSuperseded)
        ->and($this->withHeaders(['If-None-Match' => $onceSuperseded])->get('/p/'.$uuid.'/r/1/'.$locale)->status())->toBe(304);
});

it('resolves a release strictly per locale: a locale first published later is absent from earlier releases', function (): void {
    $first = $this->publishedPassportFixture();

    $publication = $first->publication;
    $other = $publication->channel->locales()->where('locales.id', '!=', $first->locale_id)->firstOrFail();

    $product = $publication->product;
    $product->values = array_replace_recursive($product->values, [
        'locale_specific' => [$other->code => ['dpp_material_composition' => 'aluminium']],
    ]);
    $product->save();

    $otherVersion = resolve(Publisher::class)->publish($product, $publication->channel, $other, 'dpp');

    expect($otherVersion)->not->toBeNull()
        ->and($otherVersion->release->sequence)->toBe(2);

    $this->get('/p/'.$publication->uuid.'/r/1/'.$other->code)->assertNotFound();
    $this->get('/p/'.$publication->uuid.'/r/2/'.$other->code)->assertOk()->assertSee('aluminium');
    $this->get('/p/'.$publication->uuid.'/r/2/'.$first->locale->code)->assertOk();
});

it('serves a withdrawn release as an uncacheable tombstone without its payload', function (): void {
    $first = $this->publishedPassportFixture();
    $this->republishWithMaterial($first, 'recycled steel');

    $first->publication->update(['status' => PublicationStatus::Withdrawn]);

    $uuid = $first->publication->uuid;
    $locale = $first->locale->code;

    foreach ([1, 2] as $sequence) {
        $response = $this->get('/p/'.$uuid.'/r/'.$sequence.'/'.$locale)
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, noarchive, nofollow')
            ->assertSee(trans('publication::app.public.withdrawn.heading'))
            ->assertSee(trans('publication::app.public.release.view-current'))
            ->assertDontSee(trans('publication::app.public.release.current'))
            ->assertDontSee(trans('publication::app.public.release.superseded'))
            ->assertDontSee('recycled steel')
            ->assertDontSee(e(json_encode($first->fresh()->payload)), false);

        expect($response->headers->getCacheControlDirective('no-store'))->toBeTrue()
            ->and($response->headers->getCacheControlDirective('private'))->toBeTrue()
            ->and($response->headers->hasCacheControlDirective('s-maxage'))->toBeFalse();
    }
});

it('404s a release when the channel public tier is disabled', function (): void {
    $first = $this->publishedPassportFixture();
    $this->republishWithMaterial($first, 'recycled steel');

    CoreConfig::query()
        ->where('code', 'general.publication.settings.enabled')
        ->update(['value' => '0']);

    $uuid = $first->publication->uuid;
    $locale = $first->locale->code;

    foreach ([1, 2] as $sequence) {
        $response = $this->get('/p/'.$uuid.'/r/'.$sequence.'/'.$locale)->assertNotFound();

        expect($response->headers->getCacheControlDirective('no-store'))->toBeTrue();
    }
});

it('answers 410 on the live route when its current version was redacted, while the publication stays published', function (): void {
    $version = $this->publishedPassportFixture();

    $version->fresh()->redact($this->loginAsAdmin()->id, 'contained personal data');

    expect($version->publication->fresh()->status)->toBe(PublicationStatus::Published);

    $response = $this->get('/p/'.$version->publication->uuid.'/'.$version->locale->code)
        ->assertStatus(410)
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSee(trans('publication::app.public.withdrawn.heading'))
        ->assertDontSee('Recycled cotton');

    expect($response->headers->getCacheControlDirective('no-store'))->toBeTrue()
        ->and($response->headers->getCacheControlDirective('private'))->toBeTrue()
        ->and($response->headers->hasCacheControlDirective('s-maxage'))->toBeFalse();
});

it('never negotiates JSON-LD on a release url, although the live url does', function (): void {
    $first = $this->publishedPassportFixture();
    $this->republishWithMaterial($first, 'recycled steel');

    config()->set('publication.types.dpp.jsonld', StubJsonLdResource::class);
    app()->forgetInstance(PublicationTypeRegistry::class);

    $uuid = $first->publication->uuid;
    $locale = $first->locale->code;

    $live = $this->withHeaders(['Accept' => 'application/ld+json'])->get('/p/'.$uuid.'/'.$locale);

    expect($live->headers->get('Content-Type'))->toContain('application/ld+json');

    foreach ([1, 2] as $sequence) {
        $release = $this->withHeaders(['Accept' => 'application/ld+json'])
            ->get('/p/'.$uuid.'/r/'.$sequence.'/'.$locale)
            ->assertOk()
            ->assertDontSee('"@context"', false);

        expect($release->headers->get('Content-Type'))->toContain('text/html')
            ->and($release->headers->get('Content-Type'))->not->toContain('application/ld+json');
    }
});

it('counts a view for the live page but not for a release page', function (): void {
    $version = $this->publishedPassportFixture();

    $uuid = $version->publication->uuid;
    $locale = $version->locale->code;

    Queue::fake();

    $this->get('/p/'.$uuid.'/r/1/'.$locale)->assertOk();

    Queue::assertNotPushed(RecordPublicationView::class);

    $this->get('/p/'.$uuid.'/'.$locale)->assertOk();

    Queue::assertPushed(RecordPublicationView::class, 1);
});
