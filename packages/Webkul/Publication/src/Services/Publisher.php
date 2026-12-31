<?php

namespace Webkul\Publication\Services;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Webkul\Core\Models\Channel;
use Webkul\Core\Models\Locale;
use Webkul\Product\Models\Product;
use Webkul\Publication\Contracts\PayloadBuilder;
use Webkul\Publication\Contracts\PublicationGate;
use Webkul\Publication\DataTransferObjects\PublicationContext;
use Webkul\Publication\DataTransferObjects\PublicationType;
use Webkul\Publication\Enums\PublicationStatus;
use Webkul\Publication\Events\PublicationPublished;
use Webkul\Publication\Events\PublicationPublishRefused;
use Webkul\Publication\Events\PublicationRedacted;
use Webkul\Publication\Events\PublicationReinstated;
use Webkul\Publication\Events\PublicationWithdrawn;
use Webkul\Publication\Exceptions\InvalidPublicationTransitionException;
use Webkul\Publication\Models\Publication;
use Webkul\Publication\Models\PublicationRelease;
use Webkul\Publication\Models\PublicationVersion;
use Webkul\Publication\Registry\PublicationTypeRegistry;
use Webkul\Publication\Repositories\PublicationRepository;

class Publisher
{
    public function __construct(
        private readonly PublicationTypeRegistry $registry,
        private readonly PublicationRepository $publications,
        private readonly Gs1DigitalLink $gs1,
    ) {}

    /**
     * Mints a new version when the payload checksum changed; returns null on gate failure or unchanged payload.
     *
     * A Withdrawn or Redacted publication is refused before the payload is built, so a refused publish never
     * runs the builder's side effects (such as copying documents back onto the asset disk after an erasure).
     * The same check runs again under the row lock; when that one refuses, the payload has already been
     * built, so PublicationPublishRefused is dispatched for the builder's side effects to be undone.
     */
    public function publish(
        Product $product,
        Channel $channel,
        Locale $locale,
        string $type,
        ?int $publishedById = null,
    ): ?PublicationVersion {
        $definition = $this->registry->get($type);

        $gate = $this->gateFor($definition);

        if ($gate !== null && ! $gate->passes($product, $channel, $locale)) {
            return null;
        }

        $builder = resolve($definition->payloadBuilder);

        if (! $builder instanceof PayloadBuilder) {
            throw new InvalidArgumentException(
                'Publication type ['.$type.'] declares payload builder ['.$definition->payloadBuilder.'], which does not implement '.PayloadBuilder::class.'.'
            );
        }

        // Publication must exist before build(): the payload stamps its own uuid/url from it.
        $publication = $this->publications->findOrCreateFor($product->id, $channel->id, $type);

        $this->ensureAcceptsNewVersions($publication);

        $context = new PublicationContext(
            uuid: $publication->uuid,
            channel: $channel,
            locale: $locale,
            url: $this->canonicalUrl($definition, $publication->uuid, $channel, $locale),
        );

        $payload = $builder->build($product, $context);

        // Exclude meta (identity, not content) and canonicalize so dedupe isn't defeated by insertion order.
        $canonical = $this->canonicalize(Arr::except($payload, 'meta'));
        $checksum = hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR));

        try {
            return $this->mintVersion($publication, $locale, $payload, $checksum, $publishedById);
        } catch (InvalidPublicationTransitionException $exception) {
            PublicationPublishRefused::dispatch($publication->refresh());

            throw $exception;
        }
    }

    /**
     * An unchanged publish re-runs the GTIN sync when the current version carries a well-formed GTIN different
     * from the publication's stored one, and either that GTIN has no history row yet or no current version
     * carries the stored GTIN any more. Equal GTINs are not pending, even if the history row is missing.
     */
    private function hasPendingGtinSync(Publication $publication, PublicationVersion $version): bool
    {
        $gtin = $version->payload['identifier']['gtin'] ?? null;

        if (! is_string($gtin) || ! $this->gs1->isWellFormed($gtin)) {
            return false;
        }

        if ($publication->gtin === $gtin) {
            return false;
        }

        return ! $publication->gtins()->where('gtin', $gtin)->exists()
            || ! $publication->versions()->where('is_current', true)->with('payloadRecord')->get()
                ->contains(fn (PublicationVersion $live): bool => ($live->payload['identifier']['gtin'] ?? null) === $publication->gtin);
    }

    /**
     * Stores $payload as the new current version for $locale unless its checksum matches the current one.
     *
     * @param  array<string, mixed>  $payload
     */
    private function mintVersion(
        Publication $publication,
        Locale $locale,
        array $payload,
        string $checksum,
        ?int $publishedById,
    ): ?PublicationVersion {
        return DB::transaction(function () use ($publication, $locale, $payload, $checksum, $publishedById): ?PublicationVersion {
            // Lock the row so concurrent workers on the same (publication, locale) can't race the unique index.
            $publication = Publication::query()->whereKey($publication->id)->lockForUpdate()->firstOrFail();

            $this->ensureAcceptsNewVersions($publication);

            $current = $publication->currentVersion($locale->id);

            if ($current?->checksum === $checksum) {
                if ($this->hasPendingGtinSync($publication, $current)) {
                    DB::afterCommit(fn () => PublicationPublished::dispatch($publication, $current));
                }

                return null;
            }

            // MAX(version), not $current->version+1: a sealed redacted version can be higher without being current.
            $nextVersion = $publication->versions()
                ->where('locale_id', $locale->id)
                ->max('version') + 1;

            $current?->markSuperseded();

            $release = $this->mintRelease($publication, $publishedById);

            $version = $publication->versions()->create([
                'locale_id'       => $locale->id,
                'version'         => $nextVersion,
                'release_id'      => $release->id,
                'payload'         => $payload,
                'checksum'        => $checksum,
                'is_current'      => true,
                'published_at'    => $release->published_at,
                'published_by_id' => $publishedById,
            ]);

            // Only Draft auto-promotes; Withdrawn/Redacted are sticky and need an explicit transition, not a publish.
            if ($publication->status === PublicationStatus::Draft) {
                $publication->update(['status' => PublicationStatus::Published]);
            }

            // Dispatch after commit so a slow listener doesn't extend lock hold and sees committed state.
            DB::afterCommit(fn () => PublicationPublished::dispatch($publication, $version));

            return $version;
        });
    }

    /**
     * Rollback by forward-only mint: because versions are immutable, "rolling
     * back" to an older version copies its frozen payload into a NEW current
     * version with a fresh version number, leaving the source row untouched.
     *
     * Returns null when the source is already the live version (nothing to do).
     * Refuses on a redacted publication or a redacted source — the payload bytes
     * are gone, so there is nothing to republish.
     */
    public function republishFrom(PublicationVersion $source, ?int $publishedById = null): ?PublicationVersion
    {
        return DB::transaction(function () use ($source, $publishedById): ?PublicationVersion {
            // Lock the row so a concurrent publish/republish on the same (publication, locale) can't race the unique index.
            $publication = Publication::query()->whereKey($source->publication_id)->lockForUpdate()->firstOrFail();

            if (! $publication->status->acceptsNewVersions()) {
                throw new InvalidPublicationTransitionException(
                    'Publication '.$publication->id.' is '.$publication->status->value.'; reinstate it before republishing a version.'
                );
            }

            $payload = $source->payload;

            if ($source->redacted_at !== null || $payload === null) {
                throw new InvalidPublicationTransitionException(
                    'Version '.$source->id.' has no payload to republish.'
                );
            }

            $localeId = (int) $source->locale_id;

            $current = $publication->currentVersion($localeId);

            if ($current !== null && $current->getKey() === $source->getKey()) {
                return null;
            }

            // MAX(version)+1, mirroring publish(): a sealed redacted version can be higher without being current.
            $nextVersion = $publication->versions()
                ->where('locale_id', $localeId)
                ->max('version') + 1;

            $current?->markSuperseded();

            $release = $this->mintRelease($publication, $publishedById);

            $version = $publication->versions()->create([
                'locale_id'       => $localeId,
                'version'         => $nextVersion,
                'release_id'      => $release->id,
                'payload'         => $payload,
                'checksum'        => $source->checksum,
                'is_current'      => true,
                'published_at'    => $release->published_at,
                'published_by_id' => $publishedById,
            ]);

            // Only Draft auto-promotes; Withdrawn/Redacted are sticky and need an explicit transition, not a republish.
            if ($publication->status === PublicationStatus::Draft) {
                $publication->update(['status' => PublicationStatus::Published]);
            }

            DB::afterCommit(fn () => PublicationPublished::dispatch($publication, $version));

            return $version;
        });
    }

    /**
     * Marks the publication Withdrawn. Reversible via reinstate(); throws when the
     * publication is not published, so a redacted one can never be walked back to
     * withdrawn and a no-op withdrawal cannot pass for a real state change.
     */
    public function withdraw(Publication $publication): void
    {
        $this->transition(
            publication: $publication,
            from: PublicationStatus::Published,
            to: PublicationStatus::Withdrawn,
            message: 'is not published; only a published publication can be withdrawn.',
            event: PublicationWithdrawn::class,
        );
    }

    /**
     * Returns a withdrawn publication to Published; throws when not withdrawn, so redaction stays one-way.
     */
    public function reinstate(Publication $publication): void
    {
        $this->transition(
            publication: $publication,
            from: PublicationStatus::Withdrawn,
            to: PublicationStatus::Published,
            message: 'is not withdrawn; only a withdrawn publication can be reinstated.',
            event: PublicationReinstated::class,
        );
    }

    /**
     * Move the publication between statuses under a row lock. The status is re-read from the locked row,
     * not taken from the passed model, so a stale instance (e.g. one loaded before a concurrent redaction)
     * can never overwrite the current status. The caller's model is refreshed to the stored state.
     *
     * @param  class-string<PublicationWithdrawn|PublicationReinstated>  $event
     */
    private function transition(Publication $publication, PublicationStatus $from, PublicationStatus $to, string $message, string $event): void
    {
        DB::transaction(function () use ($publication, $from, $to, $message, $event): void {
            $locked = Publication::query()->whereKey($publication->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== $from) {
                $publication->setRawAttributes($locked->getAttributes(), true);

                throw new InvalidPublicationTransitionException('Publication '.$publication->id.' '.$message);
            }

            $locked->update(['status' => $to]);

            $publication->setRawAttributes($locked->getAttributes(), true);

            DB::afterCommit(fn (): mixed => $event::dispatch($publication));
        });
    }

    /**
     * GDPR Art. 17 erasure: redacts every not-yet-redacted version of the publication, superseded ones
     * included, and flips the publication to Redacted (sticky).
     *
     * Versions redacted individually earlier are left as they are. The versions are walked by id in
     * batches, so a long version history never sits in memory at once.
     */
    public function redactAll(Publication $publication, int $redactedById, string $reason): void
    {
        DB::transaction(function () use ($publication, $redactedById, $reason): void {
            // Re-fetch under lock so two concurrent calls can't both pass the check below.
            $publication = Publication::query()->whereKey($publication->id)->lockForUpdate()->firstOrFail();

            if ($publication->status === PublicationStatus::Redacted) {
                throw new InvalidPublicationTransitionException(
                    'Publication '.$publication->id.' is already redacted.'
                );
            }

            $redactedAny = false;

            foreach ($publication->versions()->whereNull('redacted_at')->lazyById(200) as $version) {
                $version->redact($redactedById, $reason);

                $redactedAny = true;
            }

            if (! $redactedAny) {
                throw new InvalidPublicationTransitionException(
                    'Publication '.$publication->id.' has no versions left to redact.'
                );
            }

            $publication->update(['status' => PublicationStatus::Redacted]);

            DB::afterCommit(fn () => PublicationRedacted::dispatch($publication, $reason));
        });
    }

    /**
     * Withdrawn and Redacted are sticky: publishing into either needs an explicit transition first.
     * A row created a moment ago has no status loaded yet; the column defaults to Draft.
     */
    private function ensureAcceptsNewVersions(Publication $publication): void
    {
        $status = $publication->status ?? PublicationStatus::Draft;

        if (! $status->acceptsNewVersions()) {
            throw new InvalidPublicationTransitionException(
                'Publication '.$publication->id.' is '.$status->value.'; reinstate it before publishing a locale.'
            );
        }
    }

    /**
     * A type without a gate publishes unconditionally; the engine itself has no
     * notion of what makes a publication complete.
     */
    private function gateFor(PublicationType $definition): ?PublicationGate
    {
        if ($definition->gate === null) {
            return null;
        }

        $gate = resolve($definition->gate);

        if (! $gate instanceof PublicationGate) {
            throw new InvalidArgumentException(
                'Publication type ['.$definition->code.'] declares gate ['.$definition->gate.'], which does not implement '.PublicationGate::class.'.'
            );
        }

        return $gate;
    }

    /**
     * Canonical `/{routePrefix}/{uuid}/{locale}` URL for the public tier.
     */
    private function canonicalUrl(PublicationType $definition, string $uuid, Channel $channel, Locale $locale): string
    {
        $base = core()->getConfigData('general.publication.settings.base_url', $channel->code) ?: config('app.url');

        return rtrim((string) $base, '/')."/{$definition->routePrefix}/{$uuid}/{$locale->code}";
    }

    /**
     * Recursively sorts keys/list items so identical payloads hash identically regardless of row order (hashing only).
     *
     * @param  array<array-key, mixed>  $payload
     * @return array<array-key, mixed>
     */
    private function canonicalize(array $payload): array
    {
        $payload = array_map(
            fn (mixed $value): mixed => is_array($value) ? $this->canonicalize($value) : $value,
            $payload,
        );

        if (array_is_list($payload)) {
            return $this->sortListForHashing($payload);
        }

        ksort($payload);

        return $payload;
    }

    /**
     * Sorts by each item's `code`, falling back to canonical JSON so the sort stays stable for any shape.
     *
     * @param  array<int, mixed>  $items
     * @return array<int, mixed>
     */
    private function sortListForHashing(array $items): array
    {
        $sortKey = fn (mixed $item): string => is_array($item) && array_key_exists('code', $item)
            ? (string) $item['code']
            : json_encode($item, JSON_THROW_ON_ERROR);

        usort($items, fn (mixed $a, mixed $b): int => $sortKey($a) <=> $sortKey($b));

        return $items;
    }

    /**
     * Mints the release a newly minted version belongs to. Callers hold the publication row lock,
     * so MAX(sequence)+1 cannot race, for the same reason version numbers cannot.
     */
    private function mintRelease(Publication $publication, ?int $publishedById): PublicationRelease
    {
        $sequence = (int) $publication->releases()->max('sequence') + 1;

        return $publication->releases()->create([
            'sequence'        => $sequence,
            'published_at'    => now(),
            'published_by_id' => $publishedById,
        ]);
    }
}
