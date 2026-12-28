<?php

namespace Webkul\User;

use Webkul\Core\Platform\ModuleGate;

class Bouncer
{
    /**
     * Checks if user allowed or not for certain action
     *
     * @param  string  $permission
     */
    public function hasPermission($permission): bool
    {
        if (auth()->guard('admin')->check()
        && auth()->guard('admin')->user()->role->permission_type == 'all') {
            return true;
        }

        return auth()->guard('admin')->check() && auth()->guard('admin')->user()->hasPermission($permission);
    }

    /**
     * Determine whether the user may open a named route. A route that neither
     * an ACL entry nor the `route_access` config names is open to full access
     * roles only. The middleware and the menu share this rule.
     */
    public function canAccessRoute(?string $routeName): bool
    {
        if ($this->hasFullAccess()) {
            return true;
        }

        $acl = resolve('acl');

        $gate = resolve(ModuleGate::class);

        foreach ($acl->alternateRoles[$routeName] ?? [] as $permission) {
            if ($gate->allowsKey($permission) && $this->hasPermission($permission)) {
                return true;
            }
        }

        if (isset($acl->roles[$routeName])) {
            return $this->hasPermission($acl->roles[$routeName]);
        }

        $access = config('route_access')[$routeName] ?? [];

        if ($access === '*') {
            return auth()->guard('admin')->check();
        }

        return array_any(
            $access,
            fn (string $permission): bool => $gate->allowsKey($permission) && $this->hasPermission($permission),
        );
    }

    /**
     * Determine whether the signed-in admin's role grants every permission.
     */
    protected function hasFullAccess(): bool
    {
        return auth()->guard('admin')->user()?->role?->permission_type === 'all';
    }

    /**
     * Checks if user allowed or not for certain action
     *
     * Kept for extensions that still call it; core no longer does.
     *
     * @deprecated Use {@see self::canAccessRoute()} for route checks, or `hasPermission()` for a permission key.
     *
     * @param  string  $permission
     */
    public static function allow($permission): void
    {
        abort_if(! auth()->guard('admin')->check()
        || ! auth()->guard('admin')->user()->hasPermission($permission), 403);
    }
}
