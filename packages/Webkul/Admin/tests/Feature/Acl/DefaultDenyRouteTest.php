<?php

use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Webkul\User\Http\Middleware\Bouncer as BouncerMiddleware;

it('classifies every admin route so none is denied by oversight', function (): void {
    $unclassified = collect(app('router')->getRoutes())
        ->filter(fn (RoutingRoute $route): bool => in_array(BouncerMiddleware::class, app('router')->gatherRouteMiddleware($route), true))
        ->reject(fn (RoutingRoute $route): bool => isset(app('acl')->roles[$route->getName()])
            || isset(app('acl')->alternateRoles[$route->getName()])
            || isset(config('route_access')[$route->getName()]))
        ->map(fn (RoutingRoute $route): string => $route->uri())
        ->values()
        ->all();

    expect($unclassified)->toBe([]);
});

it('denies a data endpoint to a role that opens no page using it', function (string $route, array $parameters): void {
    $this->loginWithPermissions(permissions: ['dashboard']);

    $this->getJson(route($route, $parameters))->assertForbidden();
})->with([
    'attribute options' => ['admin.catalog.options.fetch-all', ['entityName' => 'attribute']],
    'select options'    => ['admin.vue_js_select.select.options', ['entityName' => 'attribute']],
    'family groups'     => ['admin.catalog.families.groups', ['id' => 1]],
    'category tree'     => ['admin.catalog.categories.descendants', ['id' => 1]],
    'job stats'         => ['admin.settings.data_transfer.jobs.stats', ['id' => 1]],
    'measurement units' => ['admin.measurement.family.units', ['family' => 'length']],
]);

it('opens a shared endpoint to a role holding one of the pages that use it', function (string $permission): void {
    $this->loginWithPermissions(permissions: ['dashboard', $permission]);

    $this->getJson(route('admin.catalog.options.fetch-all', ['entityName' => 'attribute']))->assertOk();
})->with(['catalog.products', 'catalog.products.edit', 'data_transfer.export.create', 'catalog.passport.template.view']);

it('keeps the account and notification routes open to every role', function (): void {
    $this->loginWithPermissions(permissions: ['dashboard']);

    $this->get(route('admin.account.edit'))->assertOk();
    $this->get(route('admin.notification.get_notification'))->assertOk();
    $this->getJson(route('admin.acl.version'))->assertOk();
});

it('denies a route nobody classified, except to a full access role', function (): void {
    Route::middleware(['web', 'admin'])->get('admin/test-unclassified', fn (): string => 'ok')->name('admin.test.unclassified');

    $this->loginWithPermissions(permissions: ['dashboard']);

    $this->get('admin/test-unclassified')->assertForbidden();

    $this->loginAsAdmin();

    $this->get('admin/test-unclassified')->assertOk();
});

it('opens a route an extension adds to the access map', function (): void {
    Route::middleware(['web', 'admin'])->get('admin/test-extension', fn (): string => 'ok')->name('admin.test.extension');

    config()->set('route_access', config('route_access') + ['admin.test.extension' => '*']);

    $this->loginWithPermissions(permissions: ['dashboard']);

    $this->get('admin/test-extension')->assertOk();
});
