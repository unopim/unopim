<?php

namespace Webkul\Publication\Http\Controllers;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Webkul\Core\Contracts\Locale;
use Webkul\Publication\Contracts\LotReleaseResolver;
use Webkul\Publication\DataTransferObjects\PublicationType;
use Webkul\Publication\Enums\PublicationStatus;
use Webkul\Publication\Jobs\RecordPublicationView;
use Webkul\Publication\Models\Publication;
use Webkul\Publication\Models\PublicationRelease;
use Webkul\Publication\Models\PublicationVersion;
use Webkul\Publication\Registry\PublicationTypeRegistry;
use Webkul\Publication\Services\Gs1DigitalLink;
use Webkul\Publication\Services\PublicationResolver;

class PublicationController extends Controller
{
    /**
     * Bump when the rendered template's HTML shape changes in a way that must
     * invalidate every previously cached ETag, independent of payload content.
     */
    private const TEMPLATE_VERSION = '2';

    public function __construct(
        private readonly PublicationResolver $resolver,
        private readonly PublicationTypeRegistry $registry,
        private readonly Gs1DigitalLink $gs1,
        private readonly LotReleaseResolver $lots,
    ) {}

    /**
     * Not-found branches return a Response, never abort(): a thrown exception bypasses this package's own 404 template.
     */
    public function redirect(Request $request, string $uuid): Response
    {
        $type = $this->routeType($request);

        if (! $this->registry->has($type)) {
            return $this->notFound();
        }

        $publication = $this->resolveEnabledPublication($uuid, $type);

        if ($publication === null) {
            return $this->notFound();
        }

        $version = $this->resolver->resolveVersion($publication, null, $request->header('Accept-Language'));

        if ($version === null) {
            return $this->notFound();
        }

        return $this->negotiatedRedirect('publication.public.'.$type.'.show.locale', ['uuid' => $uuid, 'locale' => $version->locale->code]);
    }

    /**
     * GS1 Digital Link entry point: maps a scanned `/01/{gtin}` to its passport and 302s to the canonical per-locale URL.
     */
    public function resolveByGtin(Request $request, string $gtin): Response
    {
        return $this->resolveByGtinQualified($request, $gtin);
    }

    /**
     * GS1 Digital Link with qualifiers: `/01/{gtin}/10/{lot}`, `/01/{gtin}/21/{serial}` or both. The lot or serial
     * ties a scanned unit to the release it was placed on the market under. Which release that is lives outside the
     * PIM, so it is asked from the bound LotReleaseResolver; when it does not know, the scan lands on the live
     * passport exactly as an unqualified link does. A malformed qualifier is a bad link, not a live fallback: 404.
     * A release that belongs to another publication is a resolver bug: it is logged as a warning and the scan
     * falls back to live.
     *
     * A lot or serial containing `/` is in the GS1 82-character set, but the router matches the decoded path,
     * so a `%2F` splits the segment and the link 404s. That is a known limitation of the route grammar.
     *
     * The lot and serial are read from the route by name: parameters reach an action by position, and the `type`
     * default follows them, so on `/21/{serial}` a positional `$lot` would receive the serial.
     */
    public function resolveByGtinQualified(Request $request, string $gtin): Response
    {
        $type = $this->routeType($request);
        $lot = $request->route('lot');
        $serial = $request->route('serial');

        if (! $this->registry->has($type)) {
            return $this->notFound();
        }

        if (! $this->gs1->isWellFormedQualifier($lot) || ! $this->gs1->isWellFormedQualifier($serial)) {
            return $this->notFound();
        }

        $publication = $this->resolver->findByGtin($gtin, $type);

        if (
            $publication === null
            || ! $publication->status->isPubliclyResolvable()
            || ! $this->resolver->isChannelEnabled($publication)
        ) {
            return $this->notFound();
        }

        $release = ($lot === null && $serial === null) ? null : $this->lots->resolve($publication, $lot, $serial);

        if ($release !== null && (int) $release->publication_id !== (int) $publication->id) {
            Log::warning('Lot release resolver returned a release of another publication; falling back to live', [
                'resolver'               => $this->lots::class,
                'gtin'                   => $gtin,
                'publication_id'         => $publication->id,
                'release_id'             => $release->id,
                'release_publication_id' => $release->publication_id,
            ]);
        }

        if ($release !== null && (int) $release->publication_id === (int) $publication->id) {
            $version = $this->resolver->pickVersion($publication, $release->versionsAsOf(), null, $request->header('Accept-Language'));

            if ($version === null) {
                return $this->notFound();
            }

            return $this->negotiatedRedirect('publication.public.'.$type.'.show.release', [
                'uuid'     => $publication->uuid,
                'sequence' => $release->sequence,
                'locale'   => $version->locale->code,
            ]);
        }

        $version = $this->resolver->resolveVersion($publication, null, $request->header('Accept-Language'));

        if ($version === null) {
            return $this->notFound();
        }

        return $this->negotiatedRedirect('publication.public.'.$type.'.show.locale', ['uuid' => $publication->uuid, 'locale' => $version->locale->code]);
    }

    /**
     * Renders the live state: the current version for the requested locale, honouring If-None-Match.
     *
     * The locale switcher is built from the published versions, not the channel's
     * locales: a channel locale with no current version has no URL to switch to.
     *
     * A Redacted tombstone answers 410 Gone because redaction is irreversible; a Withdrawn one can be
     * reinstated, so it stays 200. Neither may sit in a shared cache, as there is no purge hook to evict it.
     */
    public function show(Request $request, string $uuid, string $locale): Response
    {
        $type = $this->routeType($request);

        if (! $this->registry->has($type)) {
            return $this->notFound();
        }

        $publication = $this->resolveEnabledPublication($uuid, $type);

        if ($publication === null) {
            return $this->notFound();
        }

        $version = $this->resolver->resolveVersion($publication, $locale, null);

        if ($version === null) {
            return $this->notFound();
        }

        return $this->render($request, $this->registry->get($type), $publication, $version, null, $publication->versions);
    }

    /**
     * Entry point for a printed release carrier: picks the locale from Accept-Language among the locales
     * that exist in that release and 302s to the strict per-locale URL, mirroring the live `redirect()`.
     */
    public function redirectRelease(Request $request, string $uuid, string $sequence): Response
    {
        $found = $this->findRelease($request, $uuid, $sequence);

        if ($found === null) {
            return $this->notFound();
        }

        [$type, $publication, $release] = $found;

        $version = $this->resolver->pickVersion($publication, $release->versionsAsOf(), null, $request->header('Accept-Language'));

        if ($version === null) {
            return $this->notFound();
        }

        return $this->negotiatedRedirect('publication.public.'.$type.'.show.release', [
            'uuid'     => $uuid,
            'sequence' => $release->sequence,
            'locale'   => $version->locale->code,
        ]);
    }

    /**
     * Renders the state as of one release: for the requested locale, the most recent version minted at
     * or before that release. Strict locale, no Accept-Language negotiation: an explicit historical URL
     * is a reference, and a reference must not resolve to a different document per reader.
     *
     * `versionsAsOf()` returns at most one version per locale, so the cost of a scan stays flat however often
     * the passport is republished; the same rows feed the locale switcher, and only the rendered version's
     * payload is loaded.
     */
    public function showRelease(Request $request, string $uuid, string $sequence, string $locale): Response
    {
        $found = $this->findRelease($request, $uuid, $sequence);

        if ($found === null) {
            return $this->notFound();
        }

        [$type, $publication, $release] = $found;

        $versions = $release->versionsAsOf();

        $version = $versions->first(fn (PublicationVersion $candidate): bool => $candidate->locale->code === $locale);

        if ($version === null) {
            return $this->notFound();
        }

        return $this->render($request, $this->registry->get($type), $publication, $version, $release, $versions);
    }

    /**
     * Shared by the live and the release routes. A release page differs in three ways: its locale switcher
     * stays inside the release, it is never indexed and always carries a canonical link to the live page,
     * and it never negotiates JSON-LD (a historical payload's stamped identity is the publication URL,
     * which would misdescribe it).
     *
     * Only the live Published state exposes its payload as JSON-LD. A version redacted on its own is a
     * tombstone even under a Published publication, because its payload is gone; a withdrawn or redacted
     * publication is a tombstone too.
     *
     * The ETag covers the release, whether the version is still current and whether it is redacted: the
     * release banner and the tombstone change the HTML without changing the checksum.
     *
     * A view is counted only for a live, Published, full HTML render, never for a 304, a JSON-LD
     * negotiation, a tombstone or a release page. It is queued so the render is not slowed, and stores a
     * daily count only: no IP, no visitor identity.
     *
     * Redacted is irreversible, so it answers 410 Gone; Withdrawn can be reinstated, so it stays 200. No
     * tombstone may sit in a shared cache, since there is no purge hook to displace it on reinstatement.
     *
     * @param  Collection<int, PublicationVersion>  $switchable  the versions the locale switcher may link to
     */
    private function render(
        Request $request,
        PublicationType $definition,
        Publication $publication,
        PublicationVersion $version,
        ?PublicationRelease $release,
        Collection $switchable,
    ): Response {
        [$granted, $grantedIndex] = $this->grantedTier($request);
        $payload = $this->applyTierGate($version->payload, $grantedIndex);

        $gone = $publication->status === PublicationStatus::Redacted || $version->redacted_at !== null;
        $tombstone = $gone || $publication->status !== PublicationStatus::Published;

        if (
            $release === null
            && ! $tombstone
            && $definition->jsonld !== null
            && str_contains((string) $request->header('Accept'), 'application/ld+json')
        ) {
            app()->setLocale($version->locale->code);

            $jsonldClass = $definition->jsonld;

            return $this->tierCache(
                response()
                    ->json((new $jsonldClass($payload))->toArray($request))
                    ->header('Content-Type', 'application/ld+json')
                    ->header('X-Robots-Tag', 'noindex, nofollow'),
                $grantedIndex,
            );
        }

        app()->setLocale($version->locale->code);

        $etag = '"'.hash_hmac('sha256', implode('|', [
            $version->checksum,
            $publication->status->value,
            $version->locale->code,
            $granted,
            self::TEMPLATE_VERSION,
            $release?->sequence ?? 'live',
            $version->is_current ? 'current' : 'superseded',
            $version->redacted_at === null ? 'intact' : 'redacted',
        ]), config('app.key')).'"';

        if (trim((string) $request->header('If-None-Match')) === $etag) {
            return response('', 304)->header('ETag', $etag);
        }

        if ($release === null && ! $tombstone) {
            RecordPublicationView::dispatch($publication->id, (int) $version->locale->id);
        }

        $liveUrl = route('publication.public.'.$definition->code.'.show.locale', [
            'uuid'   => $publication->uuid,
            'locale' => $version->locale->code,
        ]);

        $view = view($definition->template, [
            'payload'   => $payload,
            'withdrawn' => $tombstone,
            'uuid'      => $publication->uuid,
            'locale'    => $version->locale->code,
            'locales'   => $switchable
                ->map(fn (PublicationVersion $published): Locale => $published->locale)
                ->sortBy('code')
                ->values(),
            'release'   => $release === null ? null : [
                'sequence'     => (int) $release->sequence,
                'is_current'   => (bool) $version->is_current,
                'current_url'  => $liveUrl,
            ],
        ]);

        $robots = match (true) {
            $release !== null => 'noindex, noarchive, nofollow',
            $tombstone        => 'noindex, nofollow',
            default           => ((bool) (core()->getConfigData('general.publication.settings.indexable', $publication->channel->code) ?? false)) ? 'index, nofollow' : 'noindex, nofollow',
        };

        $response = response($view->render(), $gone ? 410 : 200)
            ->header('ETag', $etag)
            ->header('Cache-Control', $tombstone ? 'private, no-store' : $this->cacheControl($publication->channel?->code))
            ->header('X-Robots-Tag', $robots);

        if ($release !== null) {
            $response->header('Link', '<'.$liveUrl.'>; rel="canonical"');
        }

        return $this->tierCache($response, $grantedIndex);
    }

    /**
     * A passport is a legal artifact that has to stop being served the moment it
     * is withdrawn or the channel's public tier is switched off, so browsers
     * revalidate every visit — the ETag answers 304 and the render is skipped.
     * Shared caches still hold the page for the configured TTL, where a purge is
     * available; `max-age` alone left an already-issued page live for an hour
     * after the kill switch, which is what made a disabled tier look ignored.
     */
    private function cacheControl(?string $channelCode): string
    {
        $ttl = (int) (core()->getConfigData('general.publication.settings.cache_ttl', $channelCode) ?? 300);

        return 'public, max-age=0, s-maxage='.max(0, $ttl).', must-revalidate';
    }

    /**
     * Resolves the granted ESPR tier. Elevation above base requires a valid signed URL, else it fails closed to base.
     *
     * @return array{0: string, 1: int}
     */
    private function grantedTier(Request $request): array
    {
        $order = config('publication.tiers.order', ['consumer']);
        $base = $order[0] ?? 'consumer';
        $requested = (string) $request->query('tier', $base);

        $granted = ($request->hasValidSignature() && in_array($requested, $order, true)) ? $requested : $base;

        return [$granted, (int) array_search($granted, $order, true)];
    }

    /**
     * Collapses the tier-partitioned payload to the fields/documents visible up to the granted tier.
     * A payload without a `tiers` key (pre-tiering or redacted) is returned untouched.
     */
    private function applyTierGate(mixed $payload, int $grantedIndex): mixed
    {
        if (! is_array($payload) || ! isset($payload['tiers']) || ! is_array($payload['tiers'])) {
            return $payload;
        }

        $order = array_keys($payload['tiers']);
        $fields = [];
        $documents = [];

        foreach (array_slice($order, 0, $grantedIndex + 1) as $tier) {
            $fields = array_merge($fields, $payload['tiers'][$tier]['fields'] ?? []);
            $documents = array_merge($documents, $payload['tiers'][$tier]['documents'] ?? []);
        }

        $payload['sections'] = $this->groupIntoSections($payload['sections'] ?? [], $fields);
        $payload['documents'] = $documents;
        unset($payload['tiers']);

        return $payload;
    }

    /**
     * Places each visible field under the section it was published in. A field
     * from a section the payload does not list (a version published before every
     * section was listed) gets a heading from its section key; a field without a
     * section key (a pre-section payload) joins the first section.
     *
     * @param  list<array<string, mixed>>  $sections
     * @param  list<array<string, mixed>>  $fields
     * @return list<array<string, mixed>>
     */
    private function groupIntoSections(array $sections, array $fields): array
    {
        $grouped = [];

        foreach ($sections as $section) {
            $grouped[(string) ($section['key'] ?? '')] = [...$section, 'fields' => []];
        }

        $firstKey = array_key_first($grouped) ?? '';

        foreach ($fields as $field) {
            $key = isset($field['section']) ? (string) $field['section'] : $firstKey;

            $grouped[$key] ??= ['key' => $key, 'label' => Str::headline($key), 'fields' => []];
            $grouped[$key]['fields'][] = $field;
        }

        return array_values($grouped);
    }

    /**
     * Elevated-tier responses carry signed-URL-holder content, so they must never enter a shared cache.
     */
    private function tierCache(Response $response, int $grantedIndex): Response
    {
        if ($grantedIndex > 0) {
            $response->headers->set('Cache-Control', 'private, no-store');
        }

        return $response;
    }

    /**
     * Reads `type` via the Request, not a parameter: route defaults are appended after URI captures, so a
     * `string $type` parameter would receive `{uuid}`'s value.
     */
    private function routeType(Request $request): string
    {
        return (string) $request->route('type');
    }

    /**
     * The release routes' shared lookup: a registered type, a publication that is publicly resolvable on an
     * enabled channel, and the release by its per-publication sequence. Null on any miss, so the caller answers
     * with the package's own 404.
     *
     * @return array{0: string, 1: Publication, 2: PublicationRelease}|null the route type, the publication and the release
     */
    private function findRelease(Request $request, string $uuid, string $sequence): ?array
    {
        $type = $this->routeType($request);

        if (! $this->registry->has($type)) {
            return null;
        }

        if (! Str::isUuid($uuid)) {
            return null;
        }

        $publication = $this->resolveEnabledPublication($uuid, $type);

        if ($publication === null) {
            return null;
        }

        $release = $this->resolver->findRelease($publication, (int) $sequence);

        return $release === null ? null : [$type, $publication, $release];
    }

    /**
     * The 302 every entry route answers once it has negotiated a locale from Accept-Language. The answer
     * differs per reader, so it is never cached and varies on the header.
     *
     * @param  array<string, mixed>  $parameters
     */
    private function negotiatedRedirect(string $route, array $parameters): Response
    {
        return redirect()
            ->route($route, $parameters)
            ->header('Cache-Control', 'private, no-store')
            ->header('Vary', 'Accept-Language');
    }

    /**
     * Resolves the publication and enforces the resolvable-status and per-channel-enabled gates against the row itself.
     */
    private function resolveEnabledPublication(string $uuid, string $type): ?Publication
    {
        $publication = $this->resolver->findPublication($uuid, $type);

        if ($publication === null || ! $publication->status->isPubliclyResolvable()) {
            return null;
        }

        if (! $this->resolver->isChannelEnabled($publication)) {
            return null;
        }

        return $publication;
    }

    /**
     * Never cached: a 404 here is a switch state, not a fact about the URL, and a
     * cached one would outlive re-enabling the tier.
     */
    private function notFound(): Response
    {
        return response()
            ->view('publication::errors.404', [], 404)
            ->header('Cache-Control', 'no-store');
    }
}
