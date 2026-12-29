<?php

use Webkul\User\Models\Admin;

/**
 * Build a profile update with the submitted name and the admin's current email.
 */
function accountNamePayload(Admin $admin, mixed $name): array
{
    return [
        'name'         => $name,
        'email'        => $admin->email,
        'timezone'     => 'Asia/Kolkata',
        'ui_locale_id' => $admin->ui_locale_id ?: 1,
    ];
}

/**
 * Build a user edit request that preserves the target's password and status.
 */
function userNamePayload(Admin $user, string $name): array
{
    return [
        ...accountNamePayload($user, $name),
        'id'       => $user->id,
        'role_id'  => $user->role_id,
        'password' => null,
        'status'   => $user->status,
    ];
}

dataset('rejected account names', [
    'curly braces'  => ['{{ name }}'],
    'open brace'    => ['Admin {'],
    'angle bracket' => ['<b>Admin</b>'],
    'less than'     => ['Admin < User'],
    'double quote'  => ['Admin "User"'],
    'backtick'      => ['Admin `User`'],
    'too long'      => [str_repeat('a', 61)],
]);

dataset('names user form accepts', [
    'letters'    => ['Jane Doe'],
    'digits'     => ['Admin 42'],
    'apostrophe' => ["Jane O'Brien"],
    'arabic'     => ['مدير النظام'],
    'sixty'      => [str_repeat('a', 60)],
]);

dataset('names user form rejects', [
    'accent' => ['José Müller'],
    'hyphen' => ['Jean-Luc'],
    'period' => ['Dr. Smith'],
]);

it('rejects a new account name outside the user form rule', function (string $name): void {
    $admin = $this->loginAsAdmin();
    $previous = $admin->name;

    $this->putJson(route('admin.account.update'), accountNamePayload($admin, $name))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('name');

    expect($admin->fresh()->name)->toBe($previous);
})->with('rejected account names');

it('rejects a name that is not a string', function (): void {
    $admin = $this->loginAsAdmin();

    $this->putJson(route('admin.account.update'), accountNamePayload($admin, ['Jane']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('name');
});

it('saves a normal account name', function (): void {
    $admin = $this->loginAsAdmin();

    $this->put(route('admin.account.update'), accountNamePayload($admin, 'Jane Doe'))
        ->assertSessionHasNoErrors();

    expect($admin->fresh()->name)->toBe('Jane Doe');
});

it('accepts every name the user form accepts', function (string $name): void {
    $admin = $this->loginAsAdmin();

    $this->putJson(route('admin.account.update'), accountNamePayload($admin, $name))
        ->assertOk();

    expect($admin->fresh()->name)->toBe($name);

    $other = Admin::factory()->create(['ui_locale_id' => $admin->ui_locale_id ?: 1]);

    $this->putJson(route('admin.settings.users.update'), userNamePayload($other, $name))
        ->assertOk();

    expect($other->fresh()->name)->toBe($name);
})->with('names user form accepts');

it('rejects a new name the user form rejects', function (string $name): void {
    $admin = $this->loginAsAdmin();

    $this->putJson(route('admin.account.update'), accountNamePayload($admin, $name))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('name');

    $other = Admin::factory()->create(['ui_locale_id' => $admin->ui_locale_id ?: 1]);

    $this->putJson(route('admin.settings.users.update'), userNamePayload($other, $name))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('name');
})->with('names user form rejects');

it('still saves the profile when a stored name predates the rule', function (string $name): void {
    $admin = $this->loginAsAdmin();
    $admin->forceFill(['name' => $name])->save();

    $this->put(route('admin.account.update'), [
        ...accountNamePayload($admin, $name),
        'timezone' => 'Europe/Amsterdam',
    ])->assertSessionHasNoErrors();

    $admin->refresh();

    expect($admin->name)->toBe($name)
        ->and($admin->timezone)->toBe('Europe/Amsterdam');
})->with('names user form rejects');

it('renders a stored name in the page heading with v-pre so the admin app never compiles it', function (): void {
    $admin = $this->loginAsAdmin();

    $admin->forceFill(['name' => '{{ 7 * 7 }}'])->save();

    $html = $this->get(route('admin.dashboard.index'))->assertOk()->getContent();

    $heading = preg_quote(trans('admin::app.dashboard.index.user-name', ['user_name' => '{{ 7 * 7 }}']), '/');

    expect($html)->toMatch('/<h1[^>]*\sv-pre\s*>'.$heading.',<\/h1>/');
});
