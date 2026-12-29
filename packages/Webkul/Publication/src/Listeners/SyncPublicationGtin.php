<?php

namespace Webkul\Publication\Listeners;

use Illuminate\Support\Facades\DB;
use Webkul\Publication\Events\PublicationPublished;
use Webkul\Publication\Models\PublicationGtinProxy;
use Webkul\Publication\Models\PublicationProxy;
use Webkul\Publication\Services\Gs1DigitalLink;

class SyncPublicationGtin
{
    public function __construct(
        private readonly Gs1DigitalLink $gs1
    ) {}

    /**
     * Mirrors the freshly published version's GTIN onto its publication and
     * maintains the canonical GS1 Digital Link alias for the product.
     *
     * `gtin` is non-unique routing metadata: one product on N channels yields N
     * publications sharing a GTIN, so every publication carries it. The GS1
     * Digital Link `<base>/01/<gtin>` is, by contrast, product-scoped — a single
     * URL for all those channels — and cannot live in the UNIQUE
     * `alias_identifier` of more than one row. It is therefore stamped onto
     * exactly one canonical publication (the lowest `channel_id` for the GTIN,
     * mirroring `PublicationResolver::findByGtin`'s undesignated fallback) and
     * cleared from any sibling that still holds it, so the QR carrier on a
     * non-canonical channel falls back to its own per-channel passport URL.
     *
     * A GTIN outside the public route's grammar is stored as routing metadata but
     * never aliased: the link it would produce cannot resolve, and a carrier must
     * not encode a dead URL.
     *
     * Every well-formed GTIN a publication publishes under is also recorded in its history, so a `/01/{gtin}`
     * link printed under an earlier GTIN keeps resolving after a correction. The history only serves that
     * route, which requires a well-formed GTIN, so a GTIN outside the grammar is never recorded there (its
     * column holds at most 14 digits). Taking a GTIN back (A to B to A) refreshes its `recorded_at`, so the
     * fallback's "most recent carrier" reflects the latest time it was carried; `revoked_at` is left alone.
     * A publish that carries the GTIN the publication already has skips these writes. The GTIN update and the
     * history upsert share one transaction: if only the upsert failed, the next publish would see the GTIN as
     * unchanged and the history entry would stay missing.
     *
     * Query-builder writes (not Eloquent saves) keep this event-free: it must
     * neither re-fire PublicationPublished nor touch any immutable version row.
     */
    public function handle(PublicationPublished $event): void
    {
        $gtin = $event->version->payload['identifier']['gtin'] ?? null;

        if ($gtin === null || $gtin === '') {
            return;
        }

        $publication = $event->publication;

        $model = PublicationProxy::modelClass();

        if ($publication->gtin !== $gtin) {
            DB::transaction(function () use ($model, $publication, $gtin): void {
                $model::query()->whereKey($publication->id)->update(['gtin' => $gtin]);

                if ($this->gs1->isWellFormed($gtin)) {
                    PublicationGtinProxy::modelClass()::query()->upsert([[
                        'publication_id' => $publication->id,
                        'gtin'           => $gtin,
                        'recorded_at'    => now(),
                        'created_at'     => now(),
                        'updated_at'     => now(),
                    ]], ['publication_id', 'gtin'], ['recorded_at', 'updated_at']);
                }
            });
        }

        $canonical = $model::query()
            ->where('gtin', $gtin)
            ->where('type', $publication->type)
            ->with('channel')
            ->orderBy('channel_id')
            ->first();

        if ($canonical === null) {
            return;
        }

        if (! $this->gs1->isWellFormed($gtin)) {
            return;
        }

        $link = $this->gs1->build($gtin, $canonical->channel->code);

        $model::query()
            ->where('gtin', $gtin)
            ->where('type', $publication->type)
            ->whereKeyNot($canonical->id)
            ->where('alias_identifier', $link)
            ->update(['alias_identifier' => null]);

        $model::query()->whereKey($canonical->id)->update(['alias_identifier' => $link]);
    }
}
