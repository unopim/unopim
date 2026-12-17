<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Laravel\Passport\Client;
use Webkul\User\Models\Admin;

/**
 * Read the value printed beside a two-column label in console output.
 */
function printedDetail(string $output, string $label): string
{
    preg_match('/'.preg_quote($label, '/').'\s*\.*\s*(\S+)/', $output, $matches);

    return $matches[1] ?? '';
}

it('creates a password client for the admin and prints its credentials once', function (): void {
    $admin = Admin::factory()->create();

    $exitCode = Artisan::call('unopim:passport:client', [
        '--user_name'      => $admin->email,
        '--name'           => 'Command test client',
        '--no-interaction' => true,
    ]);

    $output = Artisan::output();

    $client = Client::query()->where('name', 'Command test client')->firstOrFail();

    $printedId = printedDetail($output, trans('admin::app.configuration.integrations.edit.client-id'));
    $printedSecret = printedDetail($output, trans('admin::app.configuration.integrations.edit.secret-key'));

    expect($exitCode)->toBe(0)
        ->and($printedId)->toBe((string) $client->getKey())
        ->and($printedSecret)->not->toBe('')
        ->and($printedSecret)->not->toBe($client->secret)
        ->and(Hash::check($printedSecret, $client->secret))->toBeTrue()
        ->and(substr_count($output, $printedSecret))->toBe(1)
        ->and($output)->toContain(trans('admin::app.configuration.integrations.secret-shown-once'))
        ->and($client->owner_type)->toBe(Admin::class)
        ->and((int) $client->owner_id)->toBe($admin->id)
        ->and((int) $client->user_id)->toBe($admin->id)
        ->and($client->confidential())->toBeTrue();
});

it('fails without creating a client when the admin does not exist', function (): void {
    expect(fn (): int => $this->artisan('unopim:passport:client', [
        '--user_name'      => 'missing-admin@example.com',
        '--name'           => 'Orphan client',
        '--no-interaction' => true,
    ])->run())->toThrow(RuntimeException::class);

    expect(Client::query()->where('name', 'Orphan client')->exists())->toBeFalse();
});
