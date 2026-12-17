<?php

use Illuminate\Support\Facades\Password;

beforeEach(function (): void {
    config(['app.url' => 'https://pim.example.com']);
    url()->forceRootUrl('https://pim.example.com');
    url()->forceScheme('https');
});

it('remembers a referring admin page on the same origin', function (): void {
    $this->withHeader('referer', 'https://pim.example.com/admin/catalog/products')
        ->get(route('admin.session.create'))
        ->assertOk()
        ->assertSessionHas('url.intended', 'https://pim.example.com/admin/catalog/products');
});

it('ignores a referer that is not a safe admin page', function (string $referer): void {
    $this->withHeader('referer', $referer)
        ->get(route('admin.session.create'))
        ->assertOk()
        ->assertSessionMissing('url.intended');
})->with([
    'another port'          => 'https://pim.example.com:6666/admin/catalog/products',
    'another scheme'        => 'http://pim.example.com/admin/catalog/products',
    'another host'          => 'https://evil.example.com/admin/catalog/products',
    'a non-get route'       => 'https://pim.example.com/admin/logout',
    'an unknown path'       => 'https://pim.example.com/admin/does-not-exist',
    'a guest auth page'     => 'https://pim.example.com/admin/forget-password',
    'a page outside /admin' => 'https://pim.example.com/api/v1/rest/locales',
]);

it('ignores an unsafe referer on the forgot password page too', function (): void {
    $this->withHeader('referer', 'https://pim.example.com:6666/admin/catalog/products')
        ->get(route('admin.forget_password.create'))
        ->assertOk()
        ->assertSessionMissing('url.intended');
});

it('sends the admin to the landing page when the remembered page is unsafe', function (): void {
    $admin = $this->createAdminWithPermissions(permissions: ['dashboard']);

    $this->withSession(['url.intended' => 'https://pim.example.com:6666/admin/phish'])
        ->post(route('admin.session.store'), [
            'email'    => $admin->email,
            'password' => 'password',
        ])
        ->assertRedirect(route('admin.dashboard.index'));
});

it('accepts the current port and strips the configured base path before matching', function (): void {
    config(['app.url' => 'https://pim.example.com/unopim']);
    $url = 'https://pim.example.com:8443/unopim/admin/catalog/products';

    $this->withHeader('referer', $url)
        ->get('https://pim.example.com:8443/admin/login')
        ->assertSessionHas('url.intended', $url);
});

it('skips a remembered page the signed-in role cannot open', function (): void {
    $admin = $this->createAdminWithPermissions(permissions: ['dashboard']);

    $this->withSession(['url.intended' => 'https://pim.example.com/admin/catalog/products'])
        ->post(route('admin.session.store'), [
            'email'    => $admin->email,
            'password' => 'password',
        ])
        ->assertRedirect(route('admin.dashboard.index'));
});

it('returns to an allowed remembered page after password reset', function (): void {
    $admin = $this->createAdminWithPermissions(permissions: ['catalog', 'catalog.products']);
    $target = route('admin.catalog.products.index', ['page' => 2]);

    $this->withSession(['url.intended' => $target])
        ->postJson(route('admin.reset_password.store'), [
            'token'                 => Password::broker('admins')->createToken($admin),
            'email'                 => $admin->email,
            'password'              => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])
        ->assertOk()
        ->assertJsonPath('redirect_url', $target)
        ->assertSessionMissing('url.intended');
});
