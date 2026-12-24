<?php

namespace Webkul\Installer\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectIfInstalled
{
    public function __construct(private readonly CanInstall $installer) {}

    /**
     * Redirect completed installations to the admin dashboard.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->installer->isInstallationCompleted()) {
            return to_route('admin.dashboard.index');
        }

        return $next($request);
    }
}
