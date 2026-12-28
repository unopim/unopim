<?php

use Webkul\Core\Platform\ModuleGate;

/**
 * Rebuild the admin menu for the logged-in admin and return its top-level items.
 */
function adminMenuItems(): array
{
    app()->forgetScopedInstances();

    return app('unopim.admin.menu')['tree']->items;
}

it('hides a leaf whose route needs a narrower permission than the item key, and its emptied parent', function (): void {
    $this->loginWithPermissions('custom', ['dashboard', 'settings', 'settings.users']);

    $items = adminMenuItems();

    expect($items)->not->toHaveKey('settings')
        ->and($items)->toHaveKey('dashboard');

    $this->get(route('admin.settings.users.index'))->assertForbidden();
});

it('keeps the leaf and its parent once the route permission is granted', function (): void {
    $this->loginWithPermissions('custom', ['dashboard', 'settings', 'settings.users', 'settings.users.users']);

    expect(adminMenuItems()['settings']['children'])->toHaveKey('users');
});

it('hides the measurements item from a role without the measurement families permission', function (): void {
    $this->loginWithPermissions('custom', ['dashboard', 'catalog', 'catalog.measurements']);

    expect(adminMenuItems())->not->toHaveKey('catalog');
});

it('lets an also_authorizes permission open a route that has its own narrower permission', function (): void {
    $this->loginWithPermissions('custom', ['dashboard', 'catalog', 'catalog.families', 'catalog.families.completeness']);

    expect(bouncer()->canAccessRoute('admin.catalog.families.edit'))->toBeTrue();

    $this->loginWithPermissions('custom', ['dashboard', 'catalog', 'catalog.families']);

    expect(bouncer()->canAccessRoute('admin.catalog.families.edit'))->toBeFalse();
});

it('denies a route without an ACL entry to a custom role', function (): void {
    $this->loginWithPermissions('custom', ['dashboard']);

    expect(bouncer()->canAccessRoute('admin.route.without.acl'))->toBeFalse()
        ->and(bouncer()->canAccessRoute(null))->toBeFalse();
});

it('points the parent at the next allowed child when the first child is denied by its route', function (): void {
    $this->loginWithPermissions('custom', ['dashboard', 'settings', 'settings.users', 'settings.locales']);

    $items = adminMenuItems();

    expect($items['settings']['children'])->not->toHaveKey('users')
        ->and($items['settings']['children'])->toHaveKey('locales')
        ->and($items['settings']['url'])->toBe(route('admin.settings.locales.index'));
});

it('lands on the first item the role can open, skipping one its route denies', function (): void {
    $this->loginWithPermissions('custom', ['settings', 'settings.users', 'settings.locales']);

    app()->forgetScopedInstances();

    expect(app('unopim.admin.menu')['landingUrl'])
        ->toBe(route('admin.settings.locales.index'))
        ->not->toBe(route('admin.settings.users.index'));
});

it('ignores an also_authorizes permission whose module is switched off', function (): void {
    $this->loginWithPermissions('custom', ['dashboard', 'catalog', 'catalog.families', 'catalog.families.completeness']);

    $gate = Mockery::mock(resolve(ModuleGate::class));
    $gate->shouldReceive('allowsKey')->andReturnUsing(fn (string $key): bool => $key !== 'catalog.families.completeness');

    app()->instance(ModuleGate::class, $gate);

    expect(bouncer()->canAccessRoute('admin.catalog.families.edit'))->toBeFalse();
});
