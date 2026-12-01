<?php

use Laravel\Passport\Client;
use Webkul\User\Models\Admin;

it('creates a password client for the admin and prints its credentials once', function () {
    $admin = Admin::factory()->create();

    $this->artisan('unopim:passport:client', [
        '--user_name'      => $admin->email,
        '--name'           => 'Command test client',
        '--no-interaction' => true,
    ])
        ->expectsOutputToContain(trans('admin::app.configuration.integrations.edit.client-id'))
        ->expectsOutputToContain(trans('admin::app.configuration.integrations.edit.secret-key'))
        ->expectsOutputToContain(trans('admin::app.configuration.integrations.secret-shown-once'))
        ->assertSuccessful();

    $client = Client::query()->where('name', 'Command test client')->firstOrFail();

    expect($client->owner_type)->toBe(Admin::class)
        ->and((int) $client->owner_id)->toBe($admin->id)
        ->and((int) $client->user_id)->toBe($admin->id)
        ->and($client->confidential())->toBeTrue();
});

it('fails without creating a client when the admin does not exist', function () {
    expect(fn () => $this->artisan('unopim:passport:client', [
        '--user_name'      => 'missing-admin@example.com',
        '--name'           => 'Orphan client',
        '--no-interaction' => true,
    ])->run())->toThrow(RuntimeException::class);

    expect(Client::query()->where('name', 'Orphan client')->exists())->toBeFalse();
});
