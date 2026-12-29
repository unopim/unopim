<?php

namespace Webkul\Publication\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use Webkul\Publication\Services\CarrierSvg;
use Webkul\Publication\Services\Gs1DigitalLink;
use Webkul\Publication\Services\PublicationResolver;

class PublicationCarrierController extends Controller
{
    public function __construct(
        private readonly PublicationResolver $resolver,
        private readonly Gs1DigitalLink $gs1,
        private readonly CarrierSvg $svg,
    ) {}

    /**
     * Emits an SVG QR code of the passport's public URL, gated by the same resolvable-status and channel-enabled checks.
     * Encodes the GS1 Digital Link only when this publication owns a routable GTIN; otherwise the passport URL, which always resolves.
     * `type` is read via the Request, not a parameter: route defaults are appended after URI captures.
     */
    public function show(Request $request, string $uuid): Response
    {
        $type = (string) $request->route('type');

        $publication = $this->resolver->findPublication($uuid, $type);

        if (
            $publication === null
            || ! $publication->status->isPubliclyResolvable()
            || ! $this->resolver->isChannelEnabled($publication)
        ) {
            return response()->view('publication::errors.404', [], 404);
        }

        $target = $this->gs1->for($publication)
            ?: route('publication.public.'.$type.'.show', ['uuid' => $uuid]);

        try {
            $content = $this->svg->render($target);
        } catch (Throwable $exception) {
            Log::error('Publication carrier could not be rendered', [
                'publication_id' => $publication->id,
                'exception'      => $exception,
            ]);

            return response()->view('publication::errors.404', [], 404);
        }

        return response($content)
            ->header('Content-Type', 'image/svg+xml')
            ->header('Cache-Control', 'public, max-age=0, s-maxage=86400, must-revalidate');
    }
}
