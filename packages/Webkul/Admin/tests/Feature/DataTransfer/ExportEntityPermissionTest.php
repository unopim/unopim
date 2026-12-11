<?php

use Webkul\DataTransfer\Models\JobInstances;

use function Pest\Laravel\get;
use function Pest\Laravel\postJson;

it('refuses to create or download a users export for a role without the users permission', function () {
    $this->loginWithPermissions(permissions: [
        'data_transfer',
        'data_transfer.export',
        'data_transfer.export.create',
        'data_transfer.export.execute',
    ]);

    $code = 'users_export_'.fake()->unique()->numberBetween(1000, 9999);

    postJson(route('admin.settings.data_transfer.exports.store'), [
        'code'            => $code,
        'entity_type'     => 'users',
        'field_separator' => ',',
        'filters'         => ['file_format' => 'Csv'],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('entity_type');

    $this->assertDatabaseMissing($this->getFullTableName(JobInstances::class), ['code' => $code]);

    $usersExport = JobInstances::factory()->exportJob()->create(['entity_type' => 'users']);

    get(route('admin.settings.data_transfer.exports.download', $usersExport->id))->assertForbidden();
});
