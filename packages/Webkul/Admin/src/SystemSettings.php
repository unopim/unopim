<?php

namespace Webkul\Admin;

use Webkul\Core\Platform\ModuleGate;
use Webkul\Core\Tree;
use Webkul\User\Services\RoleAccessGuard;

class SystemSettings
{
    /**
     * Memoised ACL-filtered tree, built once per request instance. The class is
     * resolved per request (never a singleton), so the per-admin ACL result never
     * leaks across requests under Octane.
     */
    protected ?Tree $tree = null;

    /**
     * Build the ACL-filtered settings tree from config('system_settings').
     */
    public function tree(): Tree
    {
        if ($this->tree !== null) {
            return $this->tree;
        }

        $tree = Tree::create();

        foreach ($this->accessibleItems() as $item) {
            $tree->add($item);
        }

        $tree->items = core()->sortItems($tree->items);

        return $this->tree = $tree;
    }

    /**
     * Find a raw registry entry by its dot key.
     *
     * @return array<string, mixed>|null
     */
    public function find(string $key): ?array
    {
        /** @var array<int, array<string, mixed>> $registry */
        $registry = config('system_settings', []);

        foreach ($registry as $item) {
            if (($item['key'] ?? null) === $key) {
                return $item;
            }
        }

        return null;
    }

    /**
     * Resolve the field group a `fields` row edits. A row may either declare its
     * fields inline (`fields`) or reference an existing `config('core')` group by
     * key (`config_group`) — the latter keeps the group's config codes intact, so
     * migrating an existing settings group into the hub never relocates saved data.
     *
     * @param  array<string, mixed>  $entry
     * @return array<string, mixed>|null
     */
    public function formGroup(array $entry): ?array
    {
        if (! empty($entry['config_group'])) {
            /** @var array<string, mixed>|null $group */
            $group = collect((array) config('core', []))->firstWhere('key', $entry['config_group']);

            return $group;
        }

        if (! empty($entry['fields'])) {
            return $entry;
        }

        return null;
    }

    /**
     * @param  array<int, string>  $codes
     * @return array<int, string>
     */
    public function aclKeysForConfigCodes(array $codes): array
    {
        $keys = [];

        foreach ($this->configGroupOwners() as $configGroup => $acl) {
            foreach ($codes as $code) {
                if ($code === $configGroup || str_starts_with($code, $configGroup.'.')) {
                    $keys[] = $acl;

                    break;
                }
            }
        }

        return array_values(array_unique($keys));
    }

    /**
     * @return array<int, string>
     */
    public function aclKeysForConfigGroup(string $groupKey): array
    {
        if ($groupKey === '') {
            return [];
        }

        $keys = [];

        foreach ($this->configGroupOwners() as $configGroup => $acl) {
            if (
                $configGroup === $groupKey
                || str_starts_with($configGroup, $groupKey.'.')
                || str_starts_with($groupKey, $configGroup.'.')
            ) {
                $keys[] = $acl;
            }
        }

        return array_values(array_unique($keys));
    }

    /**
     * Config groups keyed to the ACL key that owns them, from settings registry
     * rows and from core config sections that declare an `acl`.
     *
     * @return array<string, string>
     */
    protected function configGroupOwners(): array
    {
        $owners = [];

        foreach ((array) config('system_settings', []) as $item) {
            if (empty($item['acl'])) {
                continue;
            }

            $configGroup = (string) ($item['config_group'] ?? '');

            if ($configGroup === '' && ! empty($item['fields'])) {
                $configGroup = (string) ($item['key'] ?? '');
            }

            if ($configGroup === '') {
                continue;
            }

            $owners[$configGroup] = (string) $item['acl'];
        }

        foreach ((array) config('core', []) as $section) {
            if (! empty($section['key']) && ! empty($section['acl'])) {
                $owners[(string) $section['key']] ??= (string) $section['acl'];
            }
        }

        return $owners;
    }

    /**
     * Whether a registry row belongs to a switched-off platform module, by its own
     * `module` tag or by the module owning its `acl` key.
     *
     * @param  array<string, mixed>  $item
     */
    public function isHidden(array $item): bool
    {
        $gate = app(ModuleGate::class);

        if ($gate->filter([$item]) === []) {
            return true;
        }

        return ! empty($item['acl']) && ! $gate->allowsKey((string) $item['acl']);
    }

    /**
     * Registry rows the current admin may see. Rows of a switched-off module and
     * rows carrying an `acl` the admin lacks are dropped; sections and acl-less
     * rows always pass.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function accessibleItems(): array
    {
        /** @var array<int, array<string, mixed>> $registry */
        $registry = config('system_settings', []);

        return array_values(array_filter($registry, function (array $item): bool {
            if ($this->isHidden($item)) {
                return false;
            }

            return $this->allows($item);
        }));
    }

    /**
     * Whether the current admin may open a registry row. Its `acl` must be granted,
     * and a row flagged `full_access` is reserved for admins whose role grants every
     * permission: such a row holds a trust anchor, like the identity provider that
     * decides who signs in with which role, so a delegated permission on it would
     * let its holder grant themselves any role.
     *
     * @param  array<string, mixed>  $item
     */
    public function allows(array $item): bool
    {
        if (! empty($item['acl']) && ! bouncer()->hasPermission((string) $item['acl'])) {
            return false;
        }

        return empty($item['full_access']) || $this->currentAdminHasFullAccess();
    }

    /**
     * Whether a registry row owning this ACL key is reserved for full-access admins.
     */
    public function requiresFullAccess(string $aclKey): bool
    {
        foreach ((array) config('system_settings', []) as $item) {
            if (($item['acl'] ?? null) === $aclKey && ! empty($item['full_access'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the signed-in admin's role grants every permission.
     */
    public function currentAdminHasFullAccess(): bool
    {
        return app(RoleAccessGuard::class)->hasFullAccess(auth()->guard('admin')->user()?->role);
    }
}
