<?php

namespace Webkul\AdminApi\Services;

use Illuminate\Support\Str;
use Webkul\AdminApi\Models\Apikey;
use Webkul\User\Contracts\Admin;
use Webkul\User\Services\RoleAccessGuard;

/**
 * Who may give an API key access. The API scope `api.<key>` mirrors the admin
 * permission `<key>`, so an admin may only grant scopes whose admin permission it
 * holds. An `api-acl` entry whose admin permission is named differently declares it as
 * `admin_permission`; full access and scopes without an admin twin need a full-access admin.
 */
class ApiKeyAccessGuard
{
    public const SCOPE_ROOT = 'api';

    public function __construct(protected RoleAccessGuard $roleAccessGuard) {}

    /**
     * Translation key explaining why the actor cannot give an API key this access, or null when it can.
     *
     * @param  array<int, mixed>  $permissions
     */
    public function grantError(?Admin $actor, mixed $permissionType, array $permissions): ?string
    {
        return $this->roleAccessGuard->grantError($actor, $permissionType, $this->toAdminPermissions($permissions));
    }

    /**
     * Translation key explaining why the actor cannot issue credentials carrying the key's current access, or null when it can.
     */
    public function currentAccessError(?Admin $actor, mixed $apiKey): ?string
    {
        if (! $apiKey instanceof Apikey) {
            return null;
        }

        return $this->grantError($actor, $apiKey->permission_type, (array) ($apiKey->permissions ?? []));
    }

    /**
     * Map API scopes to every admin permission required to grant them.
     *
     * @param  array<int, mixed>  $permissions
     * @return list<mixed>
     */
    protected function toAdminPermissions(array $permissions): array
    {
        $declared = $this->declaredAdminPermissions();

        $adminPermissions = [];

        foreach ($permissions as $permission) {
            if ($permission === self::SCOPE_ROOT) {
                continue;
            }

            if (! is_string($permission)) {
                $adminPermissions[] = $permission;

                continue;
            }

            foreach ($declared[$permission] ?? [Str::chopStart($permission, self::SCOPE_ROOT.'.')] as $adminPermission) {
                $adminPermissions[] = $adminPermission;
            }
        }

        return $adminPermissions;
    }

    /**
     * Admin permissions declared by the `api-acl` entries, keyed by scope.
     *
     * @return array<string, list<string>>
     */
    protected function declaredAdminPermissions(): array
    {
        $declared = [];

        foreach ((array) config('api-acl') as $scope) {
            if (! isset($scope['key'], $scope['admin_permission'])) {
                continue;
            }

            $declared[$scope['key']][] = $scope['admin_permission'];
        }

        return $declared;
    }
}
