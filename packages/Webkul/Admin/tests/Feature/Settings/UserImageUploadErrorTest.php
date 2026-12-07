<?php

use Illuminate\Http\UploadedFile;
use Webkul\User\Models\Admin;

it('reports a rejected user image under the field the form renders', function (string $method, string $route): void {
    $this->loginAsAdmin();

    $this->json($method, route($route), [
        'id'    => Admin::factory()->create()->id,
        'image' => [UploadedFile::fake()->create('avatar.txt', 4, 'text/plain')],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['image'])
        ->assertJsonMissingValidationErrors(['image.0']);
})->with([
    'store'  => ['POST', 'admin.settings.users.store'],
    'update' => ['PUT', 'admin.settings.users.update'],
]);
