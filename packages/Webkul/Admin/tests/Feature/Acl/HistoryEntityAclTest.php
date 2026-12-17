<?php

use Webkul\Core\Models\CoreConfig;
use Webkul\DataTransfer\Models\JobInstances;
use Webkul\User\Models\Admin;

it('requires the matching entity permission to list or read history', function (string $entity): void {
    $this->loginWithPermissions(permissions: ['history', 'history.view', 'catalog.products']);

    $this->getJson(route('admin.history.index', [$entity, 1]), ['X-Requested-With' => 'XMLHttpRequest'])->assertForbidden();
    $this->getJson(route('admin.history.version.view', [$entity, 1, 1]))->assertForbidden();
})->with(['admin', 'role', 'category', 'unregistered']);

it('allows the matching entity history for a restricted role', function (string $entity, string $permission): void {
    $this->loginWithPermissions(permissions: ['history', 'history.view', $permission]);

    $this->getJson(route('admin.history.index', [$entity, 1]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
    $this->getJson(route('admin.history.version.view', [$entity, 1, 1]))->assertOk();
})->with([
    ['admin', 'settings.users.users'],
    ['role', 'settings.roles'],
    ['product', 'catalog.products'],
]);

it('applies the matching job permission to each history record', function (): void {
    $this->loginWithPermissions(permissions: ['history.view', 'data_transfer.imports']);
    $import = JobInstances::factory()->importJob()->create();
    $export = JobInstances::factory()->exportJob()->create();

    $this->getJson(route('admin.history.version.view', ['job_instance', $import->id, 1]))->assertOk();
    $this->getJson(route('admin.history.version.view', ['job_instance', $export->id, 1]))->assertForbidden();
});

it('requires the inline system settings section permission for core config history', function (): void {
    $config = CoreConfig::query()->create(['code' => 'system.measurement.strategy', 'value' => 'round']);

    $this->loginWithPermissions(permissions: ['history.view', 'configuration']);

    $this->getJson(route('admin.history.version.view', ['core-config', $config->id, 1]))->assertForbidden();

    $this->loginWithPermissions(permissions: ['history.view', 'configuration', 'configuration.system_settings.measurement']);

    $this->getJson(route('admin.history.version.view', ['core-config', $config->id, 1]))->assertOk();
});

it('scopes user management history to human accounts', function (): void {
    $this->loginWithPermissions(permissions: ['history.view', 'settings.users.users']);
    $robot = Admin::factory()->create(['type' => 'api']);

    $this->getJson(route('admin.history.version.view', ['admin', $robot->id, 1]))->assertForbidden();
});
