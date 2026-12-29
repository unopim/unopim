<?php

use Illuminate\Support\Facades\Log;
use Webkul\Core\Models\CoreConfig;
use Webkul\Publication\Models\PublicationCarrierIssuanceProxy;
use Webkul\Publication\Models\PublicationReleaseProxy;
use Webkul\Publication\Models\PublicationVersionProxy;
use Webkul\Publication\Services\CarrierSvg;
use Webkul\Publication\Services\Publisher;

it('issues a carrier for a release, returns the svg and records the issuance', function (): void {
    $version = $this->publishedPassportFixture();
    $publication = $version->publication;

    $this->loginWithPermissions('all');

    $response = $this->post(route('admin.catalog.passports.issue_carrier', [$publication->id, 1]))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/svg+xml')
        ->assertHeader('Content-Disposition', 'attachment; filename="passport-'.$publication->uuid.'-r1.svg"');

    expect($response->getContent())->toContain('<svg');

    $issuance = PublicationCarrierIssuanceProxy::modelClass()::query()->where('publication_id', $publication->id)->firstOrFail();

    expect($issuance->release_id)->toBe($version->release_id)
        ->and($issuance->target)->toEndWith('/p/'.$publication->uuid.'/r/1')
        ->and($issuance->issued_by_id)->not->toBeNull();
});

it('404s issuance for a release that does not exist', function (): void {
    $publication = $this->publishedPassportFixture()->publication;

    $this->loginWithPermissions('all');

    $this->post(route('admin.catalog.passports.issue_carrier', [$publication->id, 9]))->assertNotFound();

    expect(PublicationCarrierIssuanceProxy::modelClass()::query()->where('publication_id', $publication->id)->exists())->toBeFalse();
});

it('lists releases and issued carriers on the versions page', function (): void {
    $version = $this->publishedPassportFixture();
    $publication = $version->publication;

    $this->loginWithPermissions('all');

    $this->get(route('admin.catalog.passports.versions', $publication->id))
        ->assertOk()
        ->assertSee(trans('passport::app.publications.releases.title'))
        ->assertSee(trans('passport::app.publications.carrier.issue'))
        ->assertSee(trans('passport::app.publications.carrier.none'));

    $this->post(route('admin.catalog.passports.issue_carrier', [$publication->id, 1]))->assertOk();

    $this->get(route('admin.catalog.passports.versions', $publication->id))
        ->assertOk()
        ->assertSee('/p/'.$publication->uuid.'/r/1')
        ->assertDontSee(trans('passport::app.publications.carrier.none'));
});

it('refuses to issue a carrier for a withdrawn or redacted passport and records nothing', function (string $state): void {
    $publication = $this->publishedPassportFixture()->publication;

    $admin = $this->loginWithPermissions('all');

    $publisher = resolve(Publisher::class);

    $state === 'withdrawn'
        ? $publisher->withdraw($publication)
        : $publisher->redactAll($publication, $admin->id, 'gdpr request');

    $this->from(route('admin.catalog.passports.versions', $publication->id))
        ->post(route('admin.catalog.passports.issue_carrier', [$publication->id, 1]))
        ->assertRedirect(route('admin.catalog.passports.versions', $publication->id))
        ->assertSessionHas('error', trans('passport::app.publications.carrier.not-issuable'));

    expect(PublicationCarrierIssuanceProxy::modelClass()::query()->where('publication_id', $publication->id)->exists())->toBeFalse();

    $this->get(route('admin.catalog.passports.versions', $publication->id))
        ->assertOk()
        ->assertSee(trans('passport::app.publications.releases.title'))
        ->assertDontSee(trans('passport::app.publications.carrier.issue'));
})->with(['withdrawn', 'redacted']);

it('refuses a carrier for a redacted release and issues the newer release whose QR opens the new content', function (): void {
    $first = $this->publishedPassportFixture();
    $publication = $first->publication;

    $product = $publication->product;
    $materialCode = array_key_first($product->values['locale_specific'][$first->locale->code]);

    $product->values = array_replace_recursive($product->values, [
        'locale_specific' => [$first->locale->code => [$materialCode => 'recycled steel']],
    ]);
    $product->save();

    $second = resolve(Publisher::class)->publish($product, $publication->channel, $first->locale, 'dpp');

    expect($second->release->sequence)->toBe(2);

    $admin = $this->loginWithPermissions('all');

    $first->redact($admin->id, 'erased on request');

    $this->post(route('admin.catalog.passports.issue_carrier', [$publication->id, 1]))
        ->assertRedirect(route('admin.catalog.passports.versions', $publication->id))
        ->assertSessionHas('error', trans('passport::app.publications.carrier.release-redacted'));

    expect(PublicationCarrierIssuanceProxy::modelClass()::query()->where('publication_id', $publication->id)->exists())->toBeFalse();

    $this->get(route('admin.catalog.passports.versions', $publication->id))
        ->assertOk()
        ->assertSee(route('admin.catalog.passports.issue_carrier', [$publication->id, 2]))
        ->assertDontSee(route('admin.catalog.passports.issue_carrier', [$publication->id, 1]));

    $response = $this->post(route('admin.catalog.passports.issue_carrier', [$publication->id, 2]))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/svg+xml');

    $issuance = PublicationCarrierIssuanceProxy::modelClass()::query()
        ->where('publication_id', $publication->id)
        ->where('release_id', $second->release_id)
        ->firstOrFail();

    expect($issuance->target)->toEndWith('/p/'.$publication->uuid.'/r/2')
        ->and($response->getContent())->toBe(resolve(CarrierSvg::class)->render($issuance->target));

    $this->followingRedirects()
        ->get((string) parse_url($issuance->target, PHP_URL_PATH))
        ->assertOk()
        ->assertSee('recycled steel');
});

it('pages the versions, the releases and the issued carriers on the versions page', function (): void {
    $version = $this->publishedPassportFixture();
    $publication = $version->publication;

    foreach (range(2, 51) as $sequence) {
        PublicationReleaseProxy::modelClass()::factory()->create(['publication_id' => $publication->id, 'sequence' => $sequence]);
    }

    foreach (range(1, 51) as $index) {
        PublicationCarrierIssuanceProxy::modelClass()::factory()->create([
            'publication_id' => $publication->id,
            'release_id'     => $version->release_id,
            'target'         => 'https://example.test/p/'.$publication->uuid.'/r/1?print='.$index,
            'issued_at'      => now()->subMinutes(100 - $index),
        ]);
    }

    foreach (range(2, 51) as $versionNumber) {
        PublicationVersionProxy::modelClass()::factory()->create([
            'publication_id' => $publication->id,
            'locale_id'      => $version->locale_id,
            'version'        => $versionNumber,
        ]);
    }

    $this->loginWithPermissions('all');

    $next = trans('admin::app.components.datagrid.toolbar.pagination.next-page');

    $this->get(route('admin.catalog.passports.versions', $publication->id))
        ->assertOk()
        ->assertSee($next)
        ->assertSee('r/1?print=51')
        ->assertDontSee('r/1?print=1<', false)
        ->assertSee('versions_page=2', false)
        ->assertSee('releases_page=2', false)
        ->assertSee('issuances_page=2', false);

    $this->get(route('admin.catalog.passports.versions', [$publication->id, 'versions_page' => 2]))
        ->assertOk()
        ->assertSee(trans('admin::app.components.datagrid.toolbar.pagination.previous-page'))
        ->assertSee('versions_page=1', false);

    $this->get(route('admin.catalog.passports.versions', [$publication->id, 'issuances_page' => 2]))
        ->assertOk()
        ->assertSee('r/1?print=1<', false)
        ->assertDontSee('r/1?print=51');
});

it('forbids issuing a carrier without the publish permission and records nothing', function (): void {
    $publication = $this->publishedPassportFixture()->publication;

    $this->loginWithPermissions('custom', ['catalog.passport.view']);

    $this->post(route('admin.catalog.passports.issue_carrier', [$publication->id, 1]))->assertForbidden();

    expect(PublicationCarrierIssuanceProxy::modelClass()::query()->where('publication_id', $publication->id)->exists())->toBeFalse();
});

it('404s an out-of-range release sequence at the router and records nothing', function (string $sequence): void {
    $publication = $this->publishedPassportFixture()->publication;

    $this->loginWithPermissions('all');

    $url = str_replace('/releases/1/carrier', '/releases/'.$sequence.'/carrier', route('admin.catalog.passports.issue_carrier', [$publication->id, 1]));

    $this->post($url)->assertNotFound();

    expect(PublicationCarrierIssuanceProxy::modelClass()::query()->where('publication_id', $publication->id)->exists())->toBeFalse();
})->with(['2147483648', '9999999999', '0', 'abc']);

it('refuses to issue a carrier when the target cannot be rendered and records nothing', function (): void {
    $version = $this->publishedPassportFixture();
    $publication = $version->publication;

    $this->loginWithPermissions('all');

    CoreConfig::query()->updateOrCreate(
        ['code' => 'general.publication.settings.base_url', 'channel_code' => $publication->channel->code, 'locale_code' => null],
        ['value' => 'https://dpp.example.com/'.str_repeat('a', 3500)],
    );

    $this->from(route('admin.catalog.passports.versions', $publication->id))
        ->post(route('admin.catalog.passports.issue_carrier', [$publication->id, 1]))
        ->assertRedirect(route('admin.catalog.passports.versions', $publication->id))
        ->assertSessionHas('error', trans('passport::app.publications.carrier.render-failed'));

    expect(PublicationCarrierIssuanceProxy::modelClass()::query()->where('publication_id', $publication->id)->exists())->toBeFalse();
});

it('refuses to issue a carrier when the stored base url does not pass the form rule and records nothing', function (string $baseUrl): void {
    $version = $this->publishedPassportFixture();
    $publication = $version->publication;

    $this->loginWithPermissions('all');

    CoreConfig::query()->updateOrCreate(
        ['code' => 'general.publication.settings.base_url', 'channel_code' => $publication->channel->code, 'locale_code' => null],
        ['value' => $baseUrl],
    );

    $this->from(route('admin.catalog.passports.versions', $publication->id))
        ->post(route('admin.catalog.passports.issue_carrier', [$publication->id, 1]))
        ->assertRedirect(route('admin.catalog.passports.versions', $publication->id))
        ->assertSessionHas('error', trans('passport::app.publications.carrier.render-failed'));

    expect(PublicationCarrierIssuanceProxy::modelClass()::query()->where('publication_id', $publication->id)->exists())->toBeFalse();
})->with([
    'query string' => ['https://dpp.example.com/?tenant=acme'],
    'fragment'     => ['https://dpp.example.com/#top'],
]);

it('refuses to issue a carrier when rendering throws an unexpected error and records nothing', function (): void {
    $version = $this->publishedPassportFixture();
    $publication = $version->publication;

    $this->loginWithPermissions('all');

    $this->app->instance(CarrierSvg::class, new class extends CarrierSvg
    {
        public function render(string $target): string
        {
            throw new RuntimeException('drawing failed');
        }
    });

    Log::spy();

    $this->from(route('admin.catalog.passports.versions', $publication->id))
        ->post(route('admin.catalog.passports.issue_carrier', [$publication->id, 1]))
        ->assertRedirect(route('admin.catalog.passports.versions', $publication->id))
        ->assertSessionHas('error', trans('passport::app.publications.carrier.render-failed'));

    Log::shouldHaveReceived('error')
        ->withArgs(fn (string $message): bool => $message === 'drawing failed')
        ->once();

    expect(PublicationCarrierIssuanceProxy::modelClass()::query()->where('publication_id', $publication->id)->exists())->toBeFalse();
});

it('refuses to issue a carrier while the channel public tier is off and records nothing', function (): void {
    $version = $this->publishedPassportFixture();
    $publication = $version->publication;

    $this->loginWithPermissions('all');

    CoreConfig::query()
        ->where('code', 'general.publication.settings.enabled')
        ->update(['value' => '0']);

    $this->post(route('admin.catalog.passports.issue_carrier', [$publication->id, 1]))
        ->assertRedirect(route('admin.catalog.passports.versions', $publication->id))
        ->assertSessionHas('error', trans('passport::app.publications.carrier.public-access-disabled'));

    expect(PublicationCarrierIssuanceProxy::modelClass()::query()->where('publication_id', $publication->id)->exists())->toBeFalse();
});

it('shows the reason instead of the issue button while the channel public tier is off', function (): void {
    $publication = $this->publishedPassportFixture()->publication;

    $this->loginWithPermissions('all');

    CoreConfig::query()
        ->where('code', 'general.publication.settings.enabled')
        ->update(['value' => '0']);

    $this->get(route('admin.catalog.passports.versions', $publication->id))
        ->assertOk()
        ->assertSee(trans('passport::app.publications.carrier.public-access-disabled'))
        ->assertDontSee(route('admin.catalog.passports.issue_carrier', [$publication->id, 1]));
});

it('renders the issued target and the admin names with v-pre so the admin app never compiles them', function (): void {
    $version = $this->publishedPassportFixture();
    $publication = $version->publication;

    $this->loginWithPermissions('all');

    PublicationCarrierIssuanceProxy::modelClass()::factory()->create([
        'publication_id' => $publication->id,
        'release_id'     => $version->release_id,
        'target'         => 'https://dpp.example.com/{{ 7 * 7 }}/p/'.$publication->uuid.'/r/1',
    ]);

    $this->get(route('admin.catalog.passports.versions', $publication->id))
        ->assertOk()
        ->assertSee('<code v-pre class="text-xs">https://dpp.example.com/{{ 7 * 7 }}/p/'.$publication->uuid.'/r/1</code>', false)
        ->assertSee('<span v-pre>', false);
});
