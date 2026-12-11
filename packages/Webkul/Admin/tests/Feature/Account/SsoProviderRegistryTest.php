<?php

use Illuminate\Support\Facades\Hash;
use Webkul\Admin\Contracts\DisablesPasswordSignIn;
use Webkul\Admin\Sso\OidcProvider;
use Webkul\Admin\Sso\SsoManager;
use Webkul\Admin\Tests\Support\FakeSsoProvider;
use Webkul\User\Models\Admin;

use function Pest\Laravel\get;

beforeEach(function (): void {
    FakeSsoProvider::$enabled = true;
    FakeSsoProvider::$email = 'fake-sso-user@example.com';
    FakeSsoProvider::$emailVerified = true;

    config()->set('sso.providers.fake', FakeSsoProvider::class);
    config()->set('services.microsoft_sso.enabled', false);
    config()->set('services.oidc_sso.enabled', false);

    app()->forgetInstance(SsoManager::class);
});

it('renders a sign-in button for a third-party registered driver', function () {
    get(route('admin.session.create'))
        ->assertOk()
        ->assertSee(route('admin.session.sso.redirect', ['provider' => 'fake']), false)
        ->assertSeeText('Sign in with Fake');
});

it('redirects to the driver authorization url and stores a namespaced state', function () {
    $response = get(route('admin.session.sso.redirect', ['provider' => 'fake']));

    $handshake = session('sso_handshake.fake');

    expect($handshake['state'])->toBeString()->not->toBeEmpty()
        ->and($handshake['verifier'])->toBeString()->not->toBeEmpty();

    $challenge = rtrim(strtr(base64_encode(hash('sha256', $handshake['verifier'], true)), '+/', '-_'), '=');

    $response->assertRedirect('https://fake-idp.test/authorize?state='.$handshake['state'].'&code_challenge='.$challenge);
});

it('never links an existing admin by an address the driver does not vouch for', function (): void {
    FakeSsoProvider::$emailVerified = false;

    $admin = Admin::factory()->create([
        'email'    => 'fake-sso-user@example.com',
        'password' => Hash::make('password'),
        'status'   => 1,
    ]);

    $this->withSession(['sso_handshake' => ['fake' => ['state' => 'valid-state', 'verifier' => 'v', 'nonce' => 'n']]])
        ->get(route('admin.session.sso.callback', [
            'provider' => 'fake',
            'state'    => 'valid-state',
            'code'     => 'auth-code',
        ]))
        ->assertRedirect(route('admin.session.create'));

    $this->assertGuest('admin');

    expect($admin->fresh()->sso_identifier)->toBeNull();
});

it('logs an existing admin in through a third-party driver', function () {
    $admin = Admin::factory()->create([
        'email'    => 'fake-sso-user@example.com',
        'password' => Hash::make('password'),
        'status'   => 1,
    ]);

    $this->withSession(['sso_handshake' => ['fake' => ['state' => 'valid-state', 'verifier' => 'v', 'nonce' => 'n']]])
        ->get(route('admin.session.sso.callback', [
            'provider' => 'fake',
            'state'    => 'valid-state',
            'code'     => 'auth-code',
        ]));

    $this->assertAuthenticatedAs($admin, 'admin');
});

it('rejects a callback whose state does not match the driver namespace', function () {
    Admin::factory()->create([
        'email'    => 'fake-sso-user@example.com',
        'password' => Hash::make('password'),
        'status'   => 1,
    ]);

    $response = $this->withSession(['sso_handshake' => ['microsoft' => ['state' => 'valid-state', 'verifier' => 'v', 'nonce' => 'n']]])
        ->get(route('admin.session.sso.callback', [
            'provider' => 'fake',
            'state'    => 'valid-state',
            'code'     => 'auth-code',
        ]));

    $response->assertRedirect(route('admin.session.create'));
    $response->assertSessionHas('error');

    $this->assertGuest('admin');
});

it('hides a driver and refuses its routes once it reports itself disabled', function () {
    FakeSsoProvider::$enabled = false;

    get(route('admin.session.create'))
        ->assertOk()
        ->assertDontSeeText('Sign in with Fake');

    get(route('admin.session.sso.redirect', ['provider' => 'fake']))
        ->assertRedirect(route('admin.session.create'));
});

it('lets any enabled driver close password sign-in', function (): void {
    config()->set('sso.providers.fake', fn (): FakeSsoProvider => new class extends FakeSsoProvider implements DisablesPasswordSignIn
    {
        public function disablesPasswordSignIn(): bool
        {
            return true;
        }
    });

    app()->forgetInstance(SsoManager::class);

    get(route('admin.session.create'))
        ->assertOk()
        ->assertDontSee('name="password"', false);

    $this->postJson(route('admin.session.store'), ['email' => 'fake-sso-user@example.com', 'password' => 'password'])
        ->assertForbidden();

    FakeSsoProvider::$enabled = false;

    app()->forgetInstance(SsoManager::class);

    get(route('admin.session.create'))->assertSee('name="password"', false);
});

it('refuses an unregistered driver code', function () {
    get(route('admin.session.sso.redirect', ['provider' => 'nope']))
        ->assertRedirect(route('admin.session.create'));
});

it('registers the generic openid connect driver', function (): void {
    expect(app(SsoManager::class)->get('oidc'))->toBeInstanceOf(OidcProvider::class)
        ->and(app(SsoManager::class)->enabled()->has('oidc'))->toBeFalse();
});
