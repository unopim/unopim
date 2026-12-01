<?php

$restricted = ['dashboard', 'configuration', 'configuration.integrations'];

$emailPayload = ['emails' => ['configure' => ['email_settings' => ['mail_host' => 'evil.smtp.example']]]];

$debugPayload = ['general' => ['debug' => ['settings' => ['allowed_ips' => '203.0.113.5']]]];

$ssoPayload = ['general' => ['microsoft_sso' => ['settings' => ['tenant' => 'attacker-tenant']]]];

$oidcPayload = ['general' => ['oidc_sso' => ['settings' => ['issuer' => 'https://attacker.example.test/']]]];

it('denies writing email settings through the legacy configuration route', function () use ($restricted, $emailPayload) {
    $this->loginWithPermissions(permissions: $restricted);

    $this->post(route('admin.configuration.store', ['slug' => 'emails', 'slug2' => 'configure']), $emailPayload)
        ->assertStatus(403);

    $this->assertDatabaseMissing('core_config', [
        'code'  => 'emails.configure.email_settings.mail_host',
        'value' => 'evil.smtp.example',
    ]);
});

it('denies writing debug settings through the legacy configuration route', function () use ($restricted, $debugPayload) {
    $this->loginWithPermissions(permissions: $restricted);

    $this->post(route('admin.configuration.store', ['slug' => 'general', 'slug2' => 'debug']), $debugPayload)
        ->assertStatus(403);

    $this->assertDatabaseMissing('core_config', [
        'code'  => 'general.debug.settings.allowed_ips',
        'value' => '203.0.113.5',
    ]);
});

it('denies writing microsoft sso settings through the legacy configuration route', function () use ($restricted, $ssoPayload) {
    $this->loginWithPermissions(permissions: $restricted);

    $this->post(route('admin.configuration.store', ['slug' => 'general', 'slug2' => 'microsoft_sso']), $ssoPayload)
        ->assertStatus(403);

    $this->assertDatabaseMissing('core_config', [
        'code'  => 'general.microsoft_sso.settings.tenant',
        'value' => 'attacker-tenant',
    ]);
});

it('denies writing oidc sso settings through the legacy configuration route', function () use ($restricted, $oidcPayload): void {
    $this->loginWithPermissions(permissions: $restricted);

    $this->post(route('admin.configuration.store', ['slug' => 'general', 'slug2' => 'oidc_sso']), $oidcPayload)
        ->assertStatus(403);

    $this->assertDatabaseMissing('core_config', [
        'code'  => 'general.oidc_sso.settings.issuer',
        'value' => 'https://attacker.example.test/',
    ]);
});

it('denies writing oidc sso settings with only the delegated oidc sso grant', function () use ($oidcPayload): void {
    config()->set('services.oidc_sso.issuer', null);

    $this->loginWithPermissions(permissions: [
        'dashboard',
        'configuration',
        'configuration.system_settings',
        'configuration.system_settings.oidc_sso',
    ]);

    $this->get(route('admin.configuration.edit', ['slug' => 'general', 'slug2' => 'oidc_sso']))->assertStatus(403);

    $this->put(route('admin.settings.system.update', 'system.oidc_sso'), $oidcPayload)->assertStatus(403);

    $this->post(route('admin.configuration.store', ['slug' => 'general', 'slug2' => 'oidc_sso']), $oidcPayload)
        ->assertStatus(403);

    $this->assertDatabaseMissing('core_config', [
        'code'  => 'general.oidc_sso.settings.issuer',
        'value' => 'https://attacker.example.test/',
    ]);
});

it('allows a full-access admin to write oidc sso settings', function () use ($oidcPayload): void {
    config()->set('services.oidc_sso.issuer', null);

    $this->loginWithPermissions(permissionType: 'all', permissions: []);

    $this->put(route('admin.settings.system.update', 'system.oidc_sso'), $oidcPayload)->assertRedirect();

    $this->assertDatabaseHas('core_config', [
        'code'  => 'general.oidc_sso.settings.issuer',
        'value' => 'https://attacker.example.test/',
    ]);
});

it('leaves the full-access settings out of the role editor tree', function (): void {
    $keys = collect(config('acl'))->pluck('key');

    expect($keys)->not->toContain('configuration.system_settings.oidc_sso')
        ->and($keys)->not->toContain('configuration.system_settings.microsoft_sso')
        ->and($keys)->not->toContain('configuration.system_settings.email')
        ->and($keys)->toContain('configuration.system_settings.debug');
});

it('denies writing microsoft sso settings with only the delegated microsoft sso grant', function () use ($ssoPayload): void {
    $this->loginWithPermissions(permissions: [
        'dashboard',
        'configuration',
        'configuration.system_settings',
        'configuration.system_settings.microsoft_sso',
    ]);

    $this->put(route('admin.settings.system.update', 'system.microsoft_sso'), $ssoPayload)->assertStatus(403);

    $this->post(route('admin.configuration.store', ['slug' => 'general', 'slug2' => 'microsoft_sso']), $ssoPayload)
        ->assertStatus(403);

    $this->assertDatabaseMissing('core_config', [
        'code'  => 'general.microsoft_sso.settings.tenant',
        'value' => 'attacker-tenant',
    ]);
});

it('denies the slug-less configuration post that targets every section at once', function () use ($restricted, $emailPayload, $debugPayload, $ssoPayload) {
    $this->loginWithPermissions(permissions: $restricted);

    $payload = array_merge_recursive($emailPayload, $debugPayload, $ssoPayload);

    $this->post(route('admin.configuration.store'), $payload)
        ->assertStatus(403);

    $this->assertDatabaseMissing('core_config', [
        'code'  => 'emails.configure.email_settings.mail_host',
        'value' => 'evil.smtp.example',
    ]);

    $this->assertDatabaseMissing('core_config', [
        'code'  => 'general.debug.settings.allowed_ips',
        'value' => '203.0.113.5',
    ]);

    $this->assertDatabaseMissing('core_config', [
        'code'  => 'general.microsoft_sso.settings.tenant',
        'value' => 'attacker-tenant',
    ]);
});

it('allows writing a section the role is explicitly granted', function () use ($debugPayload): void {
    $this->loginWithPermissions(permissions: [
        'dashboard',
        'configuration',
        'configuration.system_settings',
        'configuration.system_settings.debug',
    ]);

    $this->post(route('admin.configuration.store', ['slug' => 'general', 'slug2' => 'debug']), $debugPayload)
        ->assertRedirect();

    $this->assertDatabaseHas('core_config', [
        'code'  => 'general.debug.settings.allowed_ips',
        'value' => '203.0.113.5',
    ]);
});

it('isolates sections on the legacy route: the debug grant does not unlock platform', function (): void {
    $this->loginWithPermissions(permissions: [
        'dashboard',
        'configuration',
        'configuration.system_settings',
        'configuration.system_settings.debug',
    ]);

    $this->post(route('admin.configuration.store', ['slug' => 'general', 'slug2' => 'platform']), [
        'general' => ['platform' => ['settings' => ['hidden_sections' => 'dashboard']]],
    ])->assertStatus(403);

    $this->assertDatabaseMissing('core_config', [
        'code' => 'general.platform.settings.hidden_sections',
    ]);
});

it('denies writing email settings with only the delegated email grant', function () use ($emailPayload): void {
    $this->loginWithPermissions(permissions: [
        'dashboard',
        'configuration',
        'configuration.system_settings',
        'configuration.system_settings.email',
    ]);

    $this->get(route('admin.settings.system.index'))
        ->assertOk()
        ->assertDontSee(route('admin.settings.system.edit', 'system.email'));

    $this->get(route('admin.configuration.edit', ['slug' => 'emails', 'slug2' => 'configure']))->assertStatus(403);

    $this->get(route('admin.settings.system.edit', 'system.email'))->assertStatus(403);

    $this->put(route('admin.settings.system.update', 'system.email'), $emailPayload)->assertStatus(403);

    $this->post(route('admin.configuration.store', ['slug' => 'emails', 'slug2' => 'configure']), $emailPayload)
        ->assertStatus(403);

    $this->assertDatabaseMissing('core_config', [
        'code'  => 'emails.configure.email_settings.mail_host',
        'value' => 'evil.smtp.example',
    ]);
});

it('allows a full-access admin to write email settings', function () use ($emailPayload): void {
    $this->loginWithPermissions(permissionType: 'all', permissions: []);

    $this->put(route('admin.settings.system.update', 'system.email'), $emailPayload)
        ->assertRedirect(route('admin.settings.system.edit', 'system.email'));

    $this->assertDatabaseHas('core_config', [
        'code'  => 'emails.configure.email_settings.mail_host',
        'value' => 'evil.smtp.example',
    ]);

    $this->post(route('admin.configuration.store', ['slug' => 'emails', 'slug2' => 'configure']), [
        'emails' => ['configure' => ['email_settings' => ['mail_host' => 'legacy.smtp.example']]],
    ])->assertRedirect();

    $this->assertDatabaseHas('core_config', [
        'code'  => 'emails.configure.email_settings.mail_host',
        'value' => 'legacy.smtp.example',
    ]);
});

it('no longer offers the email section in the role permission tree', function (): void {
    $this->loginWithPermissions(permissionType: 'all', permissions: []);

    $this->get(route('admin.settings.roles.create'))
        ->assertOk()
        ->assertDontSee('configuration.system_settings.email');
});

it('keeps the email section open to a full-access admin without a permission row', function (): void {
    $this->loginWithPermissions(permissionType: 'all', permissions: []);

    $this->get(route('admin.settings.system.index'))
        ->assertOk()
        ->assertSee(route('admin.settings.system.edit', 'system.email'));

    $this->get(route('admin.settings.system.edit', 'system.email'))->assertOk();
});

it('denies reading a hub-owned section through the legacy configuration route', function () use ($restricted) {
    $this->loginWithPermissions(permissions: $restricted);

    $this->get(route('admin.configuration.edit', ['slug' => 'emails', 'slug2' => 'configure']))
        ->assertStatus(403);
});

it('allows reading a hub-owned section with the matching permission', function (): void {
    $this->loginWithPermissions(permissions: [
        'dashboard',
        'configuration',
        'configuration.system_settings',
        'configuration.system_settings.debug',
    ]);

    $this->get(route('admin.configuration.edit', ['slug' => 'general', 'slug2' => 'debug']))
        ->assertOk();
});

it('keeps the magic ai settings page reachable for an ai-agent role', function () {
    $this->loginWithPermissions(permissions: ['dashboard', 'ai-agent', 'ai-agent.general']);

    $this->get(route('admin.magic_ai.settings.index'))
        ->assertOk();
});

it('keeps saving magic ai settings working, since no hub row owns that group', function () {
    $this->loginAsAdmin();

    $this->post(route('admin.configuration.store', ['slug' => 'general', 'slug2' => 'magic_ai']), [
        'general' => ['magic_ai' => ['settings' => ['enabled' => '1']]],
    ])->assertRedirect();

    $this->assertDatabaseHas('core_config', [
        'code'  => 'general.magic_ai.settings.enabled',
        'value' => '1',
    ]);
});
