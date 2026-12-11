<?php

beforeEach(fn () => $this->loginAsAdmin());

it('never renders a stored password setting into the page and keeps it on a masked save', function () {
    $secret = 'smtp-secret-'.uniqid();

    $this->put(route('admin.settings.system.update', 'system.email'), [
        'emails' => ['configure' => ['email_settings' => ['mail_password' => $secret]]],
    ])->assertSessionDoesntHaveErrors();

    $this->get(route('admin.settings.system.edit', 'system.email'))
        ->assertOk()
        ->assertDontSee($secret, false)
        ->assertSee('value="********"', false);

    $this->put(route('admin.settings.system.update', 'system.email'), [
        'emails' => ['configure' => ['email_settings' => ['mail_password' => '********']]],
    ])->assertSessionDoesntHaveErrors();

    expect(core()->getConfigData('emails.configure.email_settings.mail_password'))->toBe($secret);
});
