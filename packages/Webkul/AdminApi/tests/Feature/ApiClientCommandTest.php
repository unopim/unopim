<?php

use Laravel\Passport\Client;
use Webkul\User\Models\Admin;

it('prints the client id and the plain secret once after creating a client', function (): void {
    $admin = Admin::factory()->create();

    $this->artisan('unopim:passport:client', [
        '--user_name' => $admin->email,
        '--name'      => 'Command client',
    ])
        ->expectsOutputToContain('Client ID')
        ->expectsOutputToContain('Client Secret')
        ->assertSuccessful();

    $client = Client::query()->where('name', 'Command client')->sole();

    expect($client->user_id)->toEqual($admin->id)
        ->and($client->owner_type)->toBe(Admin::class)
        ->and($client->owner_id)->toEqual($admin->id)
        ->and($client->confidential())->toBeTrue();
});

it('fails without creating a client when the user does not exist', function (): void {
    expect(fn (): mixed => $this->artisan('unopim:passport:client', [
        '--user_name' => 'missing@example.com',
        '--name'      => 'Orphan client',
    ])->run())->toThrow(RuntimeException::class, 'User not found.');

    expect(Client::query()->where('name', 'Orphan client')->exists())->toBeFalse();
});
