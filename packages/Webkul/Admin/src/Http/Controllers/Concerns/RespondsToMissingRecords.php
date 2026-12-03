<?php

namespace Webkul\Admin\Http\Controllers\Concerns;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

/**
 * Answers requests for a record that no longer exists, such as one deleted from another tab.
 *
 * Responses are returned rather than thrown with abort() or findOrFail(): with APP_DEBUG off the
 * core exception handler renders its full-screen error page for page routes and keeps only
 * `error` and `description` for JSON routes, while the admin toasts read `message`.
 */
trait RespondsToMissingRecords
{
    /**
     * Send the user to the given route with an error flash.
     *
     * @param  array<int|string, mixed>  $parameters
     */
    protected function redirectWithError(string $route, string $message, array $parameters = []): RedirectResponse
    {
        session()->flash('error', $message);

        return to_route($route, $parameters);
    }

    /**
     * Return a 404 JSON response carrying the given message.
     */
    protected function notFoundResponse(string $message): JsonResponse
    {
        return new JsonResponse(['message' => $message], JsonResponse::HTTP_NOT_FOUND);
    }
}
