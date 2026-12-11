<?php

namespace Webkul\Measurement\Http\Controllers\Concerns;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

trait RespondsToMissingFamily
{
    /**
     * Answer a request for a family that no longer exists: a 404 for JSON callers,
     * otherwise a redirect to the families listing with an error flash.
     */
    private function familyNotFound(): JsonResponse|RedirectResponse
    {
        return $this->respondError(trans('measurement::app.messages.family.not_found'), JsonResponse::HTTP_NOT_FOUND, route('admin.measurement.families.index'));
    }
}
