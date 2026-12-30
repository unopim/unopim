<?php

namespace Webkul\Admin\Contracts;

interface DisablesPasswordSignIn
{
    /**
     * Whether this driver, while enabled, closes password sign-in and the
     * password reset flow of the admin UI. API users and the REST API are not
     * affected.
     */
    public function disablesPasswordSignIn(): bool;
}
