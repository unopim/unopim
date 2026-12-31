<?php

namespace Webkul\ProductPassport\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;
use Webkul\Core\Models\ChannelProxy;
use Webkul\Core\Models\Locale;
use Webkul\Product\Models\Product;
use Webkul\ProductPassport\DataGrids\Catalog\PublicationDataGrid;
use Webkul\ProductPassport\DataTransferObjects\PassportPublishRefusal;
use Webkul\ProductPassport\Http\Requests\BulkPublishPassportRequest;
use Webkul\ProductPassport\Http\Requests\IssueCarrierRequest;
use Webkul\ProductPassport\Http\Requests\MassPublishPassportRequest;
use Webkul\ProductPassport\Http\Requests\MassTransitionPassportRequest;
use Webkul\ProductPassport\Http\Requests\PublishPassportRequest;
use Webkul\ProductPassport\Http\Requests\RepublishPassportVersionRequest;
use Webkul\ProductPassport\Jobs\BulkPublishPassportsJob;
use Webkul\ProductPassport\Jobs\BulkTransitionPassportsJob;
use Webkul\ProductPassport\Services\PassportFeature;
use Webkul\ProductPassport\Services\PassportPublishGuard;
use Webkul\Publication\Enums\PublicationStatus;
use Webkul\Publication\Enums\PublishAttemptStatus;
use Webkul\Publication\Exceptions\CarrierNotIssuableException;
use Webkul\Publication\Exceptions\InvalidPublicationTransitionException;
use Webkul\Publication\Jobs\PublishPassportForProductChannelJob;
use Webkul\Publication\Models\Publication;
use Webkul\Publication\Models\PublicationProxy;
use Webkul\Publication\Models\PublicationPublishAttempt;
use Webkul\Publication\Models\PublicationPublishAttemptProxy;
use Webkul\Publication\Models\PublicationVersionProxy;
use Webkul\Publication\Services\CarrierIssuer;
use Webkul\Publication\Services\CarrierSvg;
use Webkul\Publication\Services\PublicAccessGate;
use Webkul\Publication\Services\PublicationResolver;
use Webkul\Publication\Services\Publisher;
use Webkul\Publication\Validators\PublicationSettingsValidator;

class PublicationController extends Controller
{
    private const MASS_TRANSITION_CHUNK = 1000;

    private const HISTORY_PAGE_SIZE = 50;

    public function __construct(
        private readonly PassportFeature $feature,
        private readonly PublicAccessGate $publicAccess,
        private readonly PassportPublishGuard $publishGuard,
    ) {}

    public function index(): View|JsonResponse|BinaryFileResponse
    {
        abort_unless(bouncer()->hasPermission('catalog.passport.view'), 403);

        if (! $this->featureEnabled()) {
            abort(404);
        }

        if (request()->ajax()) {
            // toJson() returns a JsonResponse for the grid payload, or a BinaryFileResponse for an export.
            return resolve(PublicationDataGrid::class)->toJson();
        }

        return view('passport::admin.index');
    }

    /**
     * The passport feature is opt-in: its admin surface (grid, menu, product
     * panel) is present only while enabled at any scope (global or per-channel).
     * Queried directly rather than via getConfigData so a value saved at the
     * global (null-channel) scope is honoured regardless of channel fallback.
     */
    public static function featureEnabled(): bool
    {
        return resolve(PassportFeature::class)->enabledAnywhere();
    }

    /**
     * One job dispatch per admin action, not one per locale — the job
     * itself loops requested locales.
     *
     * Refuses while the channel's public tier is off: the version would be
     * minted and every public URL would still answer 404, which reads as a
     * broken publish rather than the disabled setting it is.
     */
    public function publish(PublishPassportRequest $request, Product $product): JsonResponse
    {
        $channel = ChannelProxy::modelClass()::findOrFail($request->integer('channel_id'));

        abort_unless(
            $this->feature->enabledFor($channel),
            403,
            trans('passport::app.catalog.products.edit.passport.publishing-disabled'),
        );

        $localeIds = $request->collect('locale_ids')
            ->map(fn (mixed $id): int => (int) $id)
            ->values()
            ->all();

        $refusal = $this->publishGuard->refusal($product, $channel, $localeIds);

        if ($refusal instanceof PassportPublishRefusal) {
            return new JsonResponse($refusal->toArray(), 422);
        }

        $adminId = auth()->guard('admin')->id();

        $attempt = PublicationPublishAttemptProxy::modelClass()::create([
            'product_id'      => $product->id,
            'channel_id'      => $channel->id,
            'type'            => 'dpp',
            'locale_ids'      => $localeIds,
            'status'          => PublishAttemptStatus::Queued,
            'requested_by_id' => $adminId,
        ]);

        PublishPassportForProductChannelJob::dispatch(
            $product->id,
            $channel->id,
            'dpp',
            $localeIds,
            $adminId,
            $attempt->id,
        );

        return new JsonResponse([
            'message'     => trans('passport::app.publications.publish-queued'),
            'attempt_url' => route('admin.catalog.passports.publish_attempt', $attempt->id),
        ]);
    }

    /**
     * What the queued publish did, for the panel that is waiting on it: the
     * settled status plus the live version of every locale it covered.
     */
    public function publishAttempt(PublicationPublishAttempt $attempt): JsonResponse
    {
        abort_unless(bouncer()->hasPermission('catalog.passport.view'), 403);

        $publication = PublicationProxy::modelClass()::query()
            ->where('product_id', $attempt->product_id)
            ->where('channel_id', $attempt->channel_id)
            ->where('type', $attempt->type)
            ->first();

        $canShareLinks = $publication !== null
            && $attempt->requested_by_id !== null
            && $attempt->requested_by_id === auth()->guard('admin')->id()
            && bouncer()->hasPermission('catalog.passport.publish');

        $versions = $publication
            ?->versions()
            ->where('is_current', true)
            ->whereIn('locale_id', $attempt->locale_ids)
            ->get()
            ->keyBy('locale_id');

        $locales = Locale::query()
            ->whereIn('id', $attempt->locale_ids)
            ->get()
            ->keyBy('id');

        return new JsonResponse([
            'status'          => $attempt->status->value,
            'refused'         => $attempt->wasRefused(),
            'refused_message' => $attempt->wasRefused()
                ? $this->publishGuard->closedMessage($publication?->status ?? PublicationStatus::Withdrawn)
                : null,
            'settled'  => $attempt->status->isSettled(),
            'locales'  => collect($attempt->locale_ids)
                ->map(fn (int $localeId): array => [
                    'locale_id'     => $localeId,
                    'version'       => $versions?->get($localeId)?->version,
                    'published_at'  => (string) $versions?->get($localeId)?->published_at,
                    'published'     => in_array($localeId, $attempt->publishedLocaleIds(), true),
                    'operator_link' => $canShareLinks && $versions?->has($localeId)
                        ? URL::temporarySignedRoute('publication.public.dpp.show.locale', now()->addDays(30), [
                            'uuid'   => $publication->uuid,
                            'locale' => $locales->get($localeId)?->code,
                            'tier'   => 'operator',
                        ])
                        : null,
                    'authority_link' => $canShareLinks && $versions?->has($localeId)
                        ? URL::temporarySignedRoute('publication.public.dpp.show.locale', now()->addDays(30), [
                            'uuid'   => $publication->uuid,
                            'locale' => $locales->get($localeId)?->code,
                            'tier'   => 'authority',
                        ])
                        : null,
                    'carrier_link' => $canShareLinks && $versions?->has($localeId)
                        ? route('publication.public.dpp.carrier', ['uuid' => $publication->uuid])
                        : null,
                ])
                ->values(),
        ]);
    }

    /**
     * Publish every locale of the requested channel for each selected product,
     * one job dispatch per product (each job loops the channel's locales).
     *
     * A product whose passport is withdrawn or redacted is left out: publishing
     * it would be refused downstream, so reporting it as queued would be a lie.
     */
    public function massPublish(MassPublishPassportRequest $request): JsonResponse
    {
        if (! $this->featureEnabled()) {
            abort(404);
        }

        $channel = ChannelProxy::modelClass()::query()
            ->where('code', core()->getRequestedChannelCode())
            ->with('locales')
            ->first();

        abort_if($channel === null, 404);

        abort_unless(
            $this->feature->enabledFor($channel),
            403,
            trans('passport::app.catalog.products.edit.passport.publishing-disabled'),
        );

        if (! $this->publicAccess->enabledForChannel($channel->code)) {
            return new JsonResponse([
                'message' => trans('passport::app.publications.public-access-disabled'),
            ], 422);
        }

        $localeIds = $channel->locales->pluck('id')->all();

        $productIds = $request->collect('indices')->map(fn ($id): int => (int) $id);

        $offline = Publication::query()
            ->whereIn('product_id', $productIds)
            ->where('channel_id', $channel->id)
            ->where('type', 'dpp')
            ->whereNotIn('status', PublicationStatus::publishable())
            ->pluck('product_id')
            ->map(fn ($id): int => (int) $id);

        $publishable = $productIds->reject(fn (int $productId): bool => $offline->contains($productId))->values();

        if ($publishable->isEmpty()) {
            return new JsonResponse([
                'message' => trans('passport::app.publications.publish-none-publishable', ['count' => $offline->count()]),
            ], 422);
        }

        $adminId = auth()->guard('admin')->id();

        foreach ($publishable as $productId) {
            PublishPassportForProductChannelJob::dispatch($productId, $channel->id, 'dpp', $localeIds, $adminId);
        }

        return new JsonResponse([
            'message' => $offline->isEmpty()
                ? trans('passport::app.publications.mass-publish.queued', ['count' => $publishable->count()])
                : trans('passport::app.publications.bulk-publish-queued-skipped', ['count' => $offline->count()]),
        ]);
    }

    /**
     * Publish the selected passport rows across each publication's own channel
     * locales. Fans out through a chunking orchestrator job so the request
     * returns immediately regardless of how many rows were selected.
     *
     * Answers 422 when nothing in the selection can publish, so an all-withdrawn
     * selection — or one whose channels have the public tier switched off —
     * reads as the no-op it is rather than a queued success.
     */
    public function bulkPublish(BulkPublishPassportRequest $request): JsonResponse
    {
        if (! $this->featureEnabled()) {
            abort(404);
        }

        $publicationIds = $request->collect('indices')->map(fn ($id): int => (int) $id)->all();

        $publications = PublicationProxy::modelClass()::query()
            ->whereIn('id', $publicationIds)
            ->with('channel:id,code')
            ->get(['id', 'channel_id', 'status']);

        $publicAccess = $this->publicAccess->enabledByChannel($publications->pluck('channel.code'));

        $reachable = $publications->filter(
            fn (Publication $publication): bool => $publication->channel !== null
                && ($publicAccess[$publication->channel->code] ?? false)
        );

        $publishable = $reachable
            ->filter(fn (Publication $publication): bool => in_array($publication->status->value, PublicationStatus::publishable(), true))
            ->pluck('id')
            ->all();

        $skipped = count($publicationIds) - count($publishable);

        if ($publishable === []) {
            return new JsonResponse([
                'message' => $publications->isNotEmpty() && $reachable->isEmpty()
                    ? trans('passport::app.publications.public-access-disabled')
                    : trans('passport::app.publications.publish-none-publishable', ['count' => $skipped]),
            ], 422);
        }

        BulkPublishPassportsJob::dispatch($publishable, auth()->guard('admin')->id());

        return new JsonResponse([
            'message' => $skipped === 0
                ? trans('passport::app.publications.bulk-publish-queued')
                : trans('passport::app.publications.bulk-publish-queued-skipped', ['count' => $skipped]),
        ]);
    }

    /**
     * Returns a withdrawn passport to Published, making every locale it already
     * holds reachable again. Refuses on anything but a withdrawn publication —
     * redaction is one-way.
     */
    public function reinstate(Publication $publication, Publisher $publisher): JsonResponse
    {
        abort_unless(bouncer()->hasPermission('catalog.passport.withdraw'), 403);

        try {
            $publisher->reinstate($publication);
        } catch (InvalidPublicationTransitionException) {
            return new JsonResponse([
                'message' => trans('passport::app.publications.reinstate-invalid'),
            ], 422);
        }

        return new JsonResponse([
            'message' => trans('passport::app.publications.reinstated'),
        ]);
    }

    /**
     * Withdraw or reinstate a grid selection. Fans out through a chunking job so
     * an arbitrarily large selection never runs in the web request, and so each
     * row still transitions through Publisher (events, counters) rather than a
     * blind mass UPDATE.
     */
    public function massTransition(MassTransitionPassportRequest $request): JsonResponse
    {
        if (! $this->featureEnabled()) {
            abort(404);
        }

        $target = PublicationStatus::from($request->string('value')->value());

        $total = 0;

        foreach ($request->selectedIds(PublicationDataGrid::class)->chunk(self::MASS_TRANSITION_CHUNK) as $chunk) {
            $publicationIds = $chunk->map(fn ($id): int => (int) $id)->values()->all();

            $total += count($publicationIds);

            BulkTransitionPassportsJob::dispatch($publicationIds, $target);
        }

        return new JsonResponse([
            'message' => trans(
                $target === PublicationStatus::Withdrawn
                    ? 'passport::app.publications.mass-withdraw-queued'
                    : 'passport::app.publications.mass-reinstate-queued',
                ['count' => $total],
            ),
        ]);
    }

    /**
     * No `redirect_url`: the grid short-circuits on one, skipping the success
     * flash and reloading the very page the action was fired from. Returning the
     * message alone lets the row refresh in place with the confirmation shown.
     */
    public function withdraw(Publication $publication, Publisher $publisher): JsonResponse
    {
        abort_unless(bouncer()->hasPermission('catalog.passport.withdraw'), 403);

        try {
            $publisher->withdraw($publication);
        } catch (InvalidPublicationTransitionException) {
            return new JsonResponse([
                'message' => trans('passport::app.publications.withdraw-invalid'),
            ], 422);
        }

        return new JsonResponse([
            'message' => trans('passport::app.publications.withdrawn'),
        ]);
    }

    /**
     * The immutable version history for a passport: every version row for the
     * publication, newest first within each locale. Eager-loads `locale`, `publishedBy`
     * and `release` so the listing is a fixed number of queries, never N+1.
     *
     * Versions, releases and issued carriers all grow with every publish or print run, so each list is
     * paged (HISTORY_PAGE_SIZE) with its own page parameter, and the page stays the same weight however
     * long-lived the passport is.
     */
    public function versions(Publication $publication): View
    {
        abort_unless(bouncer()->hasPermission('catalog.passport.view'), 403);

        $publication->load(['product', 'channel']);

        $versions = $publication->versions()
            ->with(['locale', 'publishedBy', 'release'])
            ->orderBy('locale_id')
            ->orderByDesc('version')
            ->simplePaginate(self::HISTORY_PAGE_SIZE, ['*'], 'versions_page')
            ->withQueryString();

        $releases = $publication->releases()
            ->with(['publishedBy', 'versions.locale'])
            ->orderByDesc('sequence')
            ->simplePaginate(self::HISTORY_PAGE_SIZE, ['*'], 'releases_page')
            ->withQueryString();

        $issuances = $publication->carrierIssuances()
            ->with(['release', 'issuedBy'])
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->simplePaginate(self::HISTORY_PAGE_SIZE, ['*'], 'issuances_page')
            ->withQueryString();

        $canIssue = bouncer()->hasPermission('catalog.passport.publish') && $this->isIssuable($publication);

        $issueBlocked = $canIssue && ! $this->publicAccess->enabledForChannel($publication->channel?->code)
            ? trans('passport::app.publications.carrier.public-access-disabled')
            : null;

        return view('passport::admin.versions.index', compact('publication', 'versions', 'releases', 'issuances', 'canIssue', 'issueBlocked'));
    }

    /**
     * Issues a printable carrier for one release: renders the SVG before recording the issuance, so a target
     * too large for a QR code is refused without leaving a record behind, then returns the rendered SVG.
     * The record, not the image, is the durable answer to "which QR code is in the manual and what did it point at".
     *
     * Issuing is refused while the channel's public tier is off, like publishing, since the printed code would
     * 404. `CarrierIssuer::issue()` owns the rest of the gate (a Published passport, a release whose own version
     * is not redacted) and checks it under the publication row lock. The versions page posts a plain form, so
     * a refusal redirects back with the reason as a flash error rather than a bare 422 page.
     */
    public function issueCarrier(IssueCarrierRequest $request, Publication $publication, int $sequence, PublicationResolver $resolver, CarrierIssuer $issuer, CarrierSvg $svg): Response|RedirectResponse
    {
        if (! $this->publicAccess->enabledForChannel($publication->channel?->code)) {
            return $this->carrierRefused($publication, trans('passport::app.publications.carrier.public-access-disabled'));
        }

        $release = $resolver->findRelease($publication, $sequence);

        abort_if($release === null, 404);

        if (! PublicationSettingsValidator::isValidBaseUrl($issuer->baseUrlFor($publication))) {
            return $this->carrierRefused($publication, trans('passport::app.publications.carrier.render-failed'));
        }

        $target = $issuer->targetFor($publication, $release);

        try {
            $content = $svg->render($target);
        } catch (Throwable $exception) {
            report($exception);

            return $this->carrierRefused($publication, trans('passport::app.publications.carrier.render-failed'));
        }

        try {
            $issuer->issue($publication, $release, auth()->guard('admin')->id(), $target);
        } catch (CarrierNotIssuableException $exception) {
            return $this->carrierRefused($publication, trans($exception->releaseRedacted
                ? 'passport::app.publications.carrier.release-redacted'
                : 'passport::app.publications.carrier.not-issuable'));
        }

        return response($content, 200, [
            'Content-Type'        => 'image/svg+xml',
            'Content-Disposition' => 'attachment; filename="passport-'.$publication->uuid.'-r'.$release->sequence.'.svg"',
            'Cache-Control'       => 'private, no-store',
        ]);
    }

    private function carrierRefused(Publication $publication, string $message): RedirectResponse
    {
        return redirect()
            ->route('admin.catalog.passports.versions', $publication->id)
            ->with('error', $message);
    }

    /**
     * Whether the versions page offers carrier issuance at all: only for a Published passport, mirroring the gate
     * in `CarrierIssuer::issue()`. A withdrawn or redacted (GDPR-erased) one would put a code into print that can
     * only ever land on a tombstone, even though the public routes still resolve it.
     */
    private function isIssuable(Publication $publication): bool
    {
        return $publication->status === PublicationStatus::Published;
    }

    /**
     * Rollback = forward-only republish of an older immutable version. Mints a
     * new current version from the source's frozen payload; the old row is left
     * intact. Refuses on a redacted publication/version.
     */
    public function republish(RepublishPassportVersionRequest $request, Publication $publication, Publisher $publisher): JsonResponse
    {
        if (! $this->publicAccess->enabledForChannel($publication->channel?->code)) {
            return new JsonResponse([
                'message' => trans('passport::app.publications.public-access-disabled'),
            ], 422);
        }

        $source = PublicationVersionProxy::modelClass()::query()
            ->where('publication_id', $publication->id)
            ->findOrFail($request->integer('version_id'));

        try {
            $version = $publisher->republishFrom($source, auth()->guard('admin')->id());
        } catch (InvalidPublicationTransitionException) {
            return new JsonResponse([
                'message' => trans('passport::app.publications.republish-invalid'),
            ], 422);
        }

        return new JsonResponse([
            'message'      => $version === null
                ? trans('passport::app.publications.republish-noop')
                : trans('passport::app.publications.republished'),
            'redirect_url' => route('admin.catalog.passports.versions', $publication->id),
        ]);
    }
}
