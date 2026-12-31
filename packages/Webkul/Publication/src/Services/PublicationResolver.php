<?php

namespace Webkul\Publication\Services;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Webkul\Publication\Enums\PublicationStatus;
use Webkul\Publication\Models\Publication;
use Webkul\Publication\Models\PublicationGtinProxy;
use Webkul\Publication\Models\PublicationProxy;
use Webkul\Publication\Models\PublicationRelease;
use Webkul\Publication\Models\PublicationVersion;

class PublicationResolver
{
    private const ACCEPT_LANGUAGE_TOKEN_CAP = 10;

    private const LANGUAGE_TAG_PATTERN = '/^[A-Za-z]{2,3}(-[A-Za-z0-9]{2,8})*$/';

    public function __construct(
        private readonly PublicAccessGate $gate
    ) {}

    /**
     * The per-channel public-tier kill switch (`general.publication.settings.enabled`), shared by every public controller.
     */
    public function isChannelEnabled(Publication $publication): bool
    {
        return $this->gate->enabledForChannel($publication->channel->code);
    }

    /**
     * Finds a publication by uuid/type with its channel locales and current versions eager loaded.
     */
    public function findPublication(string $uuid, string $type): ?Publication
    {
        if (! Str::isUuid($uuid)) {
            return null;
        }

        return PublicationProxy::modelClass()::query()
            ->where('uuid', $uuid)
            ->where('type', $type)
            ->with([
                'channel.locales',
                'versions' => fn (Relation $versions): Relation => $versions->where('is_current', true)->with('locale'),
            ])
            ->first();
    }

    /**
     * Resolves a GTIN (non-unique across channels) to one publication via the designated passport channel,
     * falling back to the lowest channel_id with a logged warning when unset.
     *
     * When no publication carries the GTIN today, the history of GTINs publications carried earlier is
     * consulted, so carriers printed under a since-corrected GTIN keep resolving. History rows that were revoked
     * are skipped. Among several earlier carriers a Published one is preferred, then the most recent: a scan
     * should land on a live passport while one exists, not on a newer carrier that has since been withdrawn.
     */
    public function findByGtin(string $gtin, string $type): ?Publication
    {
        $publication = $this->findByGtinWhere($gtin, $type, fn (Builder $query): Builder => $query->where('gtin', $gtin));

        if ($publication !== null) {
            return $publication;
        }

        $carriers = PublicationGtinProxy::modelClass()::query()
            ->where('gtin', $gtin)
            ->whereNull('revoked_at')
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->pluck('publication_id')
            ->unique()
            ->values()
            ->all();

        if ($carriers === []) {
            return null;
        }

        return $this->findByGtinWhere($gtin, $type, fn (Builder $query): Builder => $query->whereIn('id', $carriers), $carriers);
    }

    /**
     * Shared GS1 lookup: designated passport channel first, else lowest channel_id with a logged warning.
     *
     * `$recency` lists publication ids most recent carrier first. It picks among the candidates in PHP so the
     * outcome does not depend on how MySQL and PostgreSQL order ties: Published candidates first, then by recency.
     *
     * @param  Closure(Builder): Builder  $scope
     * @param  list<int>|null  $recency
     */
    private function findByGtinWhere(string $gtin, string $type, Closure $scope, ?array $recency = null): ?Publication
    {
        $passportChannel = core()->getConfigData('general.publication.settings.gs1_passport_channel');

        $query = PublicationProxy::modelClass()::query()
            ->where('type', $type);

        $scope($query);

        if (! empty($passportChannel)) {
            $query->whereHas('channel', fn (Builder $channel): Builder => $channel->where('code', $passportChannel));
        } else {
            $query->orderBy('channel_id');
        }

        if ($recency === null) {
            $winnerId = $query->value('id');
        } else {
            $rank = array_flip($recency);
            $fallback = count($recency);

            $winnerId = $query->toBase()
                ->get(['id', 'status'])
                ->sortBy(fn (object $candidate): int => ($candidate->status === PublicationStatus::Published->value ? 0 : $fallback) + ($rank[(int) $candidate->id] ?? $fallback))
                ->first()?->id;
        }

        $publication = $winnerId === null ? null : PublicationProxy::modelClass()::query()
            ->whereKey($winnerId)
            ->with([
                'channel.locales',
                'versions' => fn (Relation $versions): Relation => $versions->where('is_current', true)->with('locale'),
            ])
            ->first();

        if (empty($passportChannel) && $publication !== null) {
            Log::warning('GS1 resolve without designated passport channel', [
                'gtin'       => $gtin,
                'channel_id' => $publication->channel_id,
            ]);
        }

        return $publication;
    }

    /**
     * Finds one release of the publication by its per-publication sequence.
     */
    public function findRelease(Publication $publication, int $sequence): ?PublicationRelease
    {
        return $publication->releases()->where('sequence', $sequence)->first();
    }

    /**
     * Resolves the best-match current version by explicit locale, falling back to Accept-Language preference.
     */
    public function resolveVersion(Publication $publication, ?string $localeCode, ?string $acceptLanguage): ?PublicationVersion
    {
        return $this->pickVersion($publication, $publication->versions, $localeCode, $acceptLanguage);
    }

    /**
     * The same locale negotiation over any set of versions, one per locale (e.g. a release's `versionsAsOf()`).
     *
     * @param  iterable<PublicationVersion>  $versions
     */
    public function pickVersion(Publication $publication, iterable $versions, ?string $localeCode, ?string $acceptLanguage): ?PublicationVersion
    {
        $byLocale = collect($versions)->keyBy(fn (PublicationVersion $version): string => $version->locale->code);

        foreach ($this->localePreference($publication, $localeCode, $acceptLanguage) as $code) {
            if ($byLocale->has($code)) {
                return $byLocale->get($code);
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function localePreference(Publication $publication, ?string $localeCode, ?string $acceptLanguage): array
    {
        // An explicit URL locale is authoritative: match exactly or 404, never fall back to another locale.
        if ($localeCode !== null) {
            return [$localeCode];
        }

        return array_values(array_unique([
            ...$this->parseAcceptLanguage($acceptLanguage),
            ...$publication->channel->locales->pluck('code')->all(),
        ]));
    }

    /**
     * Caps token count, validates each tag against a BCP-47-ish shape, and honours `q=` weights.
     *
     * @return list<string>
     */
    private function parseAcceptLanguage(?string $header): array
    {
        if ($header === null || $header === '') {
            return [];
        }

        $weighted = [];

        foreach (array_slice(explode(',', $header), 0, self::ACCEPT_LANGUAGE_TOKEN_CAP) as $part) {
            $part = trim($part);

            if ($part === '') {
                continue;
            }

            [$tag, $q] = array_pad(explode(';q=', $part, 2), 2, '1.0');
            $tag = trim($tag);

            if (! preg_match(self::LANGUAGE_TAG_PATTERN, $tag)) {
                continue;
            }

            $weighted[] = ['tag' => str_replace('-', '_', $tag), 'q' => (float) $q];
        }

        usort($weighted, fn (array $a, array $b): int => $b['q'] <=> $a['q']);

        return array_column($weighted, 'tag');
    }
}
