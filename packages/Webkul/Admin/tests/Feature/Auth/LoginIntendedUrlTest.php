<?php

function loginRefererUrl(string $originType, string $path): string
{
    if ($originType === 'same') {
        return url($path);
    }

    $app = parse_url((string) config('app.url'));
    $scheme = $app['scheme'] ?? 'http';
    $host = $app['host'] ?? 'localhost';
    $port = $app['port'] ?? ($scheme === 'https' ? 443 : 80);

    $origin = match ($originType) {
        'port'   => $scheme.'://'.$host.':'.($port < 65535 ? $port + 1 : $port - 1),
        'scheme' => ($scheme === 'https' ? 'http' : 'https').'://'.$host.':'.$port,
        'host'   => $scheme.'://'.($host === 'localhost' ? '127.0.0.1' : 'localhost').':'.$port,
    };

    $basePath = rtrim($app['path'] ?? '', '/');

    return $origin.$basePath.'/'.ltrim($path, '/');
}

it('remembers a referring admin page on the same origin', function (): void {
    $referer = url('/admin/catalog/products');

    $this->withHeader('referer', $referer)
        ->get(route('admin.session.create'))
        ->assertOk()
        ->assertSessionHas('url.intended', $referer);
});

it('ignores a referer that is not a safe admin page', function (string $originType, string $path): void {
    $this->withHeader('referer', loginRefererUrl($originType, $path))
        ->get(route('admin.session.create'))
        ->assertOk()
        ->assertSessionMissing('url.intended');
})->with([
    'another port'          => ['port', '/admin/catalog/products'],
    'another scheme'        => ['scheme', '/admin/catalog/products'],
    'another host'          => ['host', '/admin/catalog/products'],
    'a non-get route'       => ['same', '/admin/logout'],
    'an unknown path'       => ['same', '/admin/does-not-exist'],
    'a guest auth page'     => ['same', '/admin/forget-password'],
    'a page outside /admin' => ['same', '/api/v1/rest/locales'],
]);

it('ignores an unsafe referer on the forgot password page too', function (): void {
    $this->withHeader('referer', loginRefererUrl('port', '/admin/catalog/products'))
        ->get(route('admin.forget_password.create'))
        ->assertOk()
        ->assertSessionMissing('url.intended');
});

it('sends the admin to the landing page when the remembered page is unsafe', function (): void {
    $admin = $this->createAdminWithPermissions(permissions: ['dashboard']);

    $this->withSession(['url.intended' => loginRefererUrl('port', '/admin/phish')])
        ->post(route('admin.session.store'), [
            'email'    => $admin->email,
            'password' => 'password',
        ])
        ->assertRedirect(route('admin.dashboard.index'));
});

it('falls back to the landing page when the admin lacks permission for the remembered page', function (): void {
    $admin = $this->createAdminWithPermissions(permissions: ['dashboard']);

    $this->withSession(['url.intended' => url('/admin/catalog/products')])
        ->post(route('admin.session.store'), [
            'email'    => $admin->email,
            'password' => 'password',
        ])
        ->assertRedirect(route('admin.dashboard.index'));
});
