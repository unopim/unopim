<?php

namespace Webkul\AdminApi\Http\Requests\Integrations\Concerns;

use Illuminate\Auth\Access\AuthorizationException;
use Webkul\AdminApi\Services\ApiKeyAccessGuard;

trait RefusesUnheldAccess
{
    /**
     * Refuse an API key whose current access the admin could not grant.
     *
     * @throws AuthorizationException
     */
    protected function refuseUnheldAccess(mixed $apiKey): void
    {
        $error = app(ApiKeyAccessGuard::class)->currentAccessError(auth()->guard('admin')->user(), $apiKey);

        if ($error !== null) {
            $this->failedAuthorization();
        }
    }

    /**
     * Handle a failed authorization attempt.
     *
     * @throws AuthorizationException
     */
    protected function failedAuthorization(): void
    {
        throw new AuthorizationException(trans('admin::app.settings.roles.cannot-grant-unheld-permissions'));
    }
}
