<?php

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\ClientRepository;
use Webkul\AdminApi\Models\Apikey;
use Webkul\User\Models\Admin;
use Webkul\User\Tests\Concerns\UserAssertions;

uses(UserAssertions::class);

function apiKeyGrantManagerPermissions(array $extra = []): array
{
    return [
        'dashboard',
        'configuration',
        'configuration.integrations',
        'configuration.integrations.create',
        'configuration.integrations.edit',
        ...$extra,
    ];
}

beforeEach(function (): void {
    $this->withoutMiddleware(PreventRequestForgery::class);
});

it('forbids a limited admin from creating an all-access API key', function (): void {
    $this->loginWithPermissions('custom', apiKeyGrantManagerPermissions());

    $name = 'ZZ-Test-'.uniqid();

    $this->post(route('admin.configuration.integrations.store'), [
        'name'            => $name,
        'permission_type' => 'all',
    ])->assertForbidden();

    expect(Apikey::where('name', $name)->exists())->toBeFalse();
});

it('forbids a limited admin from giving an API key scopes it does not hold', function (): void {
    $this->loginWithPermissions('custom', apiKeyGrantManagerPermissions());

    $this->post(route('admin.configuration.integrations.store'), [
        'name'            => 'ZZ-Test-'.uniqid(),
        'permission_type' => 'custom',
        'permissions'     => ['api', 'api.catalog', 'api.catalog.products', 'api.catalog.products.delete'],
    ])->assertForbidden();
});

it('lets a limited admin give an API key scopes it holds', function (): void {
    $this->loginWithPermissions('custom', apiKeyGrantManagerPermissions(['catalog', 'catalog.products']));

    $name = 'ZZ-Test-'.uniqid();

    $this->post(route('admin.configuration.integrations.store'), [
        'name'            => $name,
        'permission_type' => 'custom',
        'permissions'     => ['api', 'api.catalog', 'api.catalog.products'],
    ])->assertRedirect();

    expect(Apikey::where('name', $name)->value('permission_type'))->toBe('custom');
});

it('forbids a limited admin from switching an existing API key to all access', function (): void {
    $this->loginWithPermissions('custom', apiKeyGrantManagerPermissions());

    $robot = Admin::factory()->create(['type' => 'api']);

    $apiKey = Apikey::factory()->create(['admin_id' => $robot->id, 'permission_type' => 'custom', 'permissions' => []]);

    $this->put(route('admin.configuration.integrations.update', $apiKey->id), [
        'name'            => $apiKey->name,
        'permission_type' => 'all',
    ])->assertForbidden();

    expect($apiKey->fresh()->permission_type)->toBe('custom');
});

it('forbids a limited admin from issuing credentials for an all-access API key', function (): void {
    $this->loginWithPermissions('custom', apiKeyGrantManagerPermissions());

    $robot = Admin::factory()->create(['type' => 'api']);

    $apiKey = Apikey::factory()->create([
        'admin_id'        => $robot->id,
        'permission_type' => 'all',
    ]);

    $this->post(route('admin.configuration.integrations.generate_key'), [
        'name'  => $apiKey->name,
        'apiId' => $apiKey->id,
    ])->assertForbidden();

    expect($apiKey->fresh()->oauth_client_id)->toBeNull();
});

it('checks every admin permission a shared scope declares when its name differs', function (array $held, int $status): void {
    $this->loginWithPermissions('custom', apiKeyGrantManagerPermissions(['catalog', ...$held]));

    $this->post(route('admin.configuration.integrations.store'), [
        'name'            => 'ZZ-Test-'.uniqid(),
        'permission_type' => 'custom',
        'permissions'     => ['api', 'api.catalog', 'api.catalog.measurements', 'api.catalog.measurements.create'],
    ])->assertStatus($status);
})->with([
    'held'                   => [['catalog.measurements', 'catalog.measurements.families', 'catalog.measurements.families.create', 'catalog.measurements.units', 'catalog.measurements.units.create', 'catalog.attributes', 'catalog.attributes.edit'], 302],
    'missing unit create'    => [['catalog.measurements', 'catalog.measurements.families', 'catalog.measurements.families.create', 'catalog.attributes', 'catalog.attributes.edit'], 403],
    'missing attribute edit' => [['catalog.measurements', 'catalog.measurements.families', 'catalog.measurements.families.create', 'catalog.measurements.units', 'catalog.measurements.units.create'], 403],
    'missing family create'  => [['catalog.measurements', 'catalog.measurements.families', 'catalog.measurements.units', 'catalog.measurements.units.create', 'catalog.attributes', 'catalog.attributes.edit'], 403],
    'not held'               => [['catalog.measurements'], 403],
]);

it('requires family, unit, and attribute permissions for measurement edit scope', function (array $held, int $status): void {
    $this->loginWithPermissions('custom', apiKeyGrantManagerPermissions(['catalog', ...$held]));

    $this->post(route('admin.configuration.integrations.store'), [
        'name'            => 'ZZ-Test-'.uniqid(),
        'permission_type' => 'custom',
        'permissions'     => ['api', 'api.catalog', 'api.catalog.measurements', 'api.catalog.measurements.edit'],
    ])->assertStatus($status);
})->with([
    'held'                   => [['catalog.measurements', 'catalog.measurements.families', 'catalog.measurements.families.edit', 'catalog.measurements.units', 'catalog.measurements.units.create', 'catalog.measurements.units.edit', 'catalog.measurements.units.delete', 'catalog.attributes', 'catalog.attributes.edit'], 302],
    'missing unit create'    => [['catalog.measurements', 'catalog.measurements.families', 'catalog.measurements.families.edit', 'catalog.measurements.units', 'catalog.measurements.units.edit', 'catalog.measurements.units.delete', 'catalog.attributes', 'catalog.attributes.edit'], 403],
    'missing unit edit'      => [['catalog.measurements', 'catalog.measurements.families', 'catalog.measurements.families.edit', 'catalog.measurements.units', 'catalog.measurements.units.create', 'catalog.measurements.units.delete', 'catalog.attributes', 'catalog.attributes.edit'], 403],
    'missing unit delete'    => [['catalog.measurements', 'catalog.measurements.families', 'catalog.measurements.families.edit', 'catalog.measurements.units', 'catalog.measurements.units.create', 'catalog.measurements.units.edit', 'catalog.attributes', 'catalog.attributes.edit'], 403],
    'missing attribute edit' => [['catalog.measurements', 'catalog.measurements.families', 'catalog.measurements.families.edit', 'catalog.measurements.units', 'catalog.measurements.units.create', 'catalog.measurements.units.edit', 'catalog.measurements.units.delete'], 403],
    'missing family edit'    => [['catalog.measurements', 'catalog.measurements.families', 'catalog.measurements.units', 'catalog.measurements.units.create', 'catalog.measurements.units.edit', 'catalog.measurements.units.delete', 'catalog.attributes', 'catalog.attributes.edit'], 403],
]);

it('refuses granting measurement read scope with only the container permission', function (array $held, int $status): void {
    $this->loginWithPermissions('custom', apiKeyGrantManagerPermissions(['catalog', ...$held]));

    $this->post(route('admin.configuration.integrations.store'), [
        'name'            => 'ZZ-Test-'.uniqid(),
        'permission_type' => 'custom',
        'permissions'     => ['api', 'api.catalog', 'api.catalog.measurements'],
    ])->assertStatus($status);
})->with([
    'held'                   => [['catalog.measurements', 'catalog.measurements.families', 'catalog.attributes', 'catalog.attributes.edit'], 302],
    'container only'         => [['catalog.measurements'], 403],
    'missing attribute edit' => [['catalog.measurements', 'catalog.measurements.families'], 403],
    'missing families'       => [['catalog.measurements', 'catalog.attributes', 'catalog.attributes.edit'], 403],
]);

it('declares only admin permissions that exist', function (): void {
    $adminPermissions = array_column(config('acl'), 'key');

    $declared = array_filter(array_column(config('api-acl'), 'admin_permission'));

    expect($declared)->not->toBeEmpty()
        ->and(array_diff($declared, $adminPermissions))->toBe([]);
});

it('forbids a limited admin from renewing the credentials of an all-access API key', function (): void {
    $this->loginWithPermissions('custom', apiKeyGrantManagerPermissions());

    $robot = Admin::factory()->create(['type' => 'api']);

    $apiKey = Apikey::factory()->create(['admin_id' => $robot->id, 'permission_type' => 'all']);

    $this->post(route('admin.configuration.integrations.re_generate_password'), [
        'apiId' => $apiKey->id,
    ])->assertForbidden();

    expect($robot->fresh()->password)->toBe($robot->password);
});

it('forbids a limited admin from downgrading an existing all-access API key', function (): void {
    $this->loginWithPermissions('custom', apiKeyGrantManagerPermissions());

    $robot = Admin::factory()->create(['type' => 'api']);

    $apiKey = Apikey::factory()->create(['admin_id' => $robot->id, 'permission_type' => 'all', 'permissions' => []]);

    $this->put(route('admin.configuration.integrations.update', $apiKey->id), [
        'name'            => 'ZZ-Downgraded-'.uniqid(),
        'permission_type' => 'custom',
        'permissions'     => [],
    ])->assertForbidden();

    $fresh = $apiKey->fresh();

    expect($fresh->permission_type)->toBe('all')
        ->and($fresh->name)->toBe($apiKey->name);
});

it('forbids a limited admin from updating an API key whose existing scopes it does not hold', function (): void {
    $this->loginWithPermissions('custom', apiKeyGrantManagerPermissions(['catalog', 'catalog.products']));

    $robot = Admin::factory()->create(['type' => 'api']);

    $apiKey = Apikey::factory()->create([
        'admin_id'        => $robot->id,
        'permission_type' => 'custom',
        'permissions'     => ['api', 'api.catalog', 'api.catalog.products', 'api.catalog.products.delete'],
    ]);

    $this->put(route('admin.configuration.integrations.update', $apiKey->id), [
        'name'            => $apiKey->name,
        'permission_type' => 'custom',
        'permissions'     => ['api', 'api.catalog', 'api.catalog.products'],
    ])->assertForbidden();

    expect($apiKey->fresh()->permissions)->toBe(['api', 'api.catalog', 'api.catalog.products', 'api.catalog.products.delete']);
});

it('lets a limited admin update a custom API key whose current and requested scopes it holds', function (): void {
    $this->loginWithPermissions('custom', apiKeyGrantManagerPermissions(['catalog', 'catalog.products']));

    $robot = Admin::factory()->create(['type' => 'api']);

    $apiKey = Apikey::factory()->create([
        'admin_id'        => $robot->id,
        'permission_type' => 'custom',
        'permissions'     => ['api', 'api.catalog', 'api.catalog.products'],
    ]);

    $newName = 'ZZ-Updated-'.uniqid();

    $this->put(route('admin.configuration.integrations.update', $apiKey->id), [
        'name'            => $newName,
        'permission_type' => 'custom',
        'permissions'     => ['api', 'api.catalog', 'api.catalog.products'],
    ])->assertRedirect();

    expect($apiKey->fresh()->name)->toBe($newName);
});

it('rejects non-array permissions when updating an API key', function (): void {
    $this->loginAsAdmin();

    $robot = Admin::factory()->create(['type' => 'api']);

    $apiKey = Apikey::factory()->create([
        'admin_id'        => $robot->id,
        'permission_type' => 'custom',
        'permissions'     => ['api'],
    ]);

    $this->put(route('admin.configuration.integrations.update', $apiKey->id), [
        'name'            => $apiKey->name,
        'permission_type' => 'custom',
        'permissions'     => 'not-an-array',
    ])->assertSessionHasErrors(['permissions']);
});

it('refuses regenerating the secret of an OAuth client not owned by an API key', function (): void {
    $this->loginWithPermissions('custom', apiKeyGrantManagerPermissions());

    $client = app(ClientRepository::class)->createPasswordGrantClient('Unowned Probe Client', 'admins');
    $originalSecret = DB::table('oauth_clients')->where('id', $client->id)->value('secret');

    $this->post(route('admin.configuration.integrations.re_generate_secret_key'), [
        'oauth_client_id' => $client->id,
    ])->assertNotFound();

    expect(DB::table('oauth_clients')->where('id', $client->id)->value('secret'))->toBe($originalSecret);
});

it('requires edit permission alongside create or delete for shared option scopes', function (string $scope, array $held, int $status): void {
    $this->loginWithPermissions('custom', apiKeyGrantManagerPermissions(['catalog', ...$held]));

    $this->post(route('admin.configuration.integrations.store'), [
        'name'            => 'ZZ-Test-'.uniqid(),
        'permission_type' => 'custom',
        'permissions'     => ['api', 'api.catalog', $scope],
    ])->assertStatus($status);
})->with([
    'attribute create held'            => ['api.catalog.attributes.create', ['catalog.attributes', 'catalog.attributes.create', 'catalog.attributes.edit'], 302],
    'attribute create missing edit'    => ['api.catalog.attributes.create', ['catalog.attributes', 'catalog.attributes.create'], 403],
    'attribute delete held'            => ['api.catalog.attributes.delete', ['catalog.attributes', 'catalog.attributes.delete', 'catalog.attributes.edit'], 302],
    'attribute delete missing edit'    => ['api.catalog.attributes.delete', ['catalog.attributes', 'catalog.attributes.delete'], 403],
    'category field create held'       => ['api.catalog.category_fields.create', ['catalog.category_fields', 'catalog.category_fields.create', 'catalog.category_fields.edit'], 302],
    'category field create no edit'    => ['api.catalog.category_fields.create', ['catalog.category_fields', 'catalog.category_fields.create'], 403],
    'category field delete held'       => ['api.catalog.category_fields.delete', ['catalog.category_fields', 'catalog.category_fields.delete', 'catalog.category_fields.edit'], 302],
    'category field delete no edit'    => ['api.catalog.category_fields.delete', ['catalog.category_fields', 'catalog.category_fields.delete'], 403],
]);

it('rejects non-array permissions with 422 for a limited admin on a held key', function (): void {
    $this->loginWithPermissions('custom', apiKeyGrantManagerPermissions());

    $robot = Admin::factory()->create(['type' => 'api']);

    $apiKey = Apikey::factory()->create([
        'admin_id'        => $robot->id,
        'permission_type' => 'custom',
        'permissions'     => ['api'],
    ]);

    $this->put(route('admin.configuration.integrations.update', $apiKey->id), [
        'name'            => $apiKey->name,
        'permission_type' => 'custom',
        'permissions'     => 'not-an-array',
    ])->assertSessionHasErrors(['permissions']);
});
