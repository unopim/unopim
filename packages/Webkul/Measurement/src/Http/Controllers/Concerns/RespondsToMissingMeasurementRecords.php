<?php

namespace Webkul\Measurement\Http\Controllers\Concerns;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Webkul\Measurement\Models\MeasurementFamily;

/**
 * Answers requests for a measurement family or unit that no longer exists, such as one
 * deleted from another tab. JSON responses are returned rather than thrown with abort(),
 * because with APP_DEBUG off the core exception handler drops the abort message and the
 * admin toasts read `message` from the response body.
 */
trait RespondsToMissingMeasurementRecords
{
    /**
     * Send the user back to the families listing with a "family not found" flash.
     */
    protected function redirectForMissingFamily(): RedirectResponse
    {
        session()->flash('error', trans('measurement::app.messages.family.not_found'));

        return to_route('admin.measurement.families.index');
    }

    /**
     * A 404 JSON response carrying the given message.
     */
    protected function notFoundResponse(string $message): JsonResponse
    {
        return new JsonResponse(['message' => $message], JsonResponse::HTTP_NOT_FOUND);
    }

    /**
     * Whether the family still holds a unit with the given code.
     */
    protected function familyHasUnit(MeasurementFamily $family, string $code): bool
    {
        return collect($family->units ?? [])->contains('code', $code);
    }
}
