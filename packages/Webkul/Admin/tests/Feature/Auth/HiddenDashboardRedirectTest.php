<?php

use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Webkul\Core\Models\CoreConfig;
use Webkul\Core\Platform\ModuleGate;
use Webkul\Core\Tests\Concerns\InteractsWithPlatformModules;

uses(InteractsWithPlatformModules::class);

beforeEach(function (): void {
    config(['platform_modules.records' => ['name' => 'records', 'requires' => []]]);

    CoreConfig::query()->updateOrCreate(['code' => ModuleGate::HIDDEN_SECTIONS_KEY], ['value' => 'dashboard']);

    $this->setPlatformModules('records');

    $this->admin = $this->createAdminWithPermissions(permissions: ['dashboard', 'data_transfer', 'data_transfer.export']);
    $this->landingRoute = route('admin.settings.data_transfer.exports.index');
});

it('lands on an allowed page after resetting a password with the Dashboard hidden', function (bool $ajax): void {
    $payload = [
        'email'                 => $this->admin->email,
        'token'                 => Password::broker('admins')->createToken($this->admin),
        'password'              => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ];

    if ($ajax) {
        $this->postJson(route('admin.reset_password.store'), $payload)
            ->assertOk()
            ->assertJsonPath('redirect_url', $this->landingRoute);
    } else {
        $this->post(route('admin.reset_password.store'), $payload)
            ->assertRedirect($this->landingRoute);
    }

    $this->assertAuthenticatedAs($this->admin, 'admin');
    $this->get($this->landingRoute)->assertOk();
})->with(['AJAX' => [true], 'HTML' => [false]]);

it('lands on an allowed page when signing in after opening Forgot password', function (): void {
    $forgotPasswordUrl = route('admin.forget_password.create');

    $this->get($forgotPasswordUrl)->assertOk()->assertSessionMissing('url.intended');
    $this->from($forgotPasswordUrl)->get(route('admin.session.create'))
        ->assertOk()
        ->assertSessionMissing('url.intended');

    $this->post(route('admin.session.store'), ['email' => $this->admin->email, 'password' => 'password'])
        ->assertRedirect($this->landingRoute);

    $this->get($forgotPasswordUrl)->assertRedirect($this->landingRoute);
});

it('links back to an allowed page from My Account when the Dashboard is hidden', function (): void {
    $this->actingAs($this->admin, 'admin')->get(route('admin.account.edit'))
        ->assertOk()
        ->assertViewHas('backUrl', $this->landingRoute);
});

it('keeps a valid admin return URL through the login form', function (): void {
    $accountUrl = route('admin.account.edit');

    $this->from($accountUrl)->get(route('admin.session.create'))
        ->assertOk()
        ->assertSessionHas('url.intended', $accountUrl);

    $this->postJson(route('admin.session.store'), ['email' => $this->admin->email, 'password' => 'password'])
        ->assertOk()
        ->assertJsonPath('redirect_url', $accountUrl)
        ->assertSessionMissing('url.intended');
});

it('returns to My Account without logging out when no menu page is available', function (): void {
    $admin = $this->createAdminWithPermissions(permissions: ['dashboard']);
    $accountUrl = route('admin.account.edit');

    $this->withSession(['url.intended' => $accountUrl])
        ->post(route('admin.session.store'), ['email' => $admin->email, 'password' => 'password'])
        ->assertRedirect($accountUrl)
        ->assertSessionMissing('url.intended');

    $this->assertAuthenticatedAs($admin, 'admin');
    $this->get($accountUrl)->assertOk();
});

it('keeps a valid admin return URL when the app runs under a subdirectory', function (): void {
    $loginUrl = route('admin.session.store');
    URL::forceRootUrl(url('/').'/pim');
    $accountUrl = route('admin.account.edit');

    $this->withSession(['url.intended' => $accountUrl])
        ->postJson($loginUrl, ['email' => $this->admin->email, 'password' => 'password'])
        ->assertOk()
        ->assertJsonPath('redirect_url', $accountUrl);
});

it('discards a saved return URL when the admin cannot open it', function (string $routeName): void {
    $this->withSession(['url.intended' => route($routeName)])
        ->post(route('admin.session.store'), ['email' => $this->admin->email, 'password' => 'password'])
        ->assertRedirect($this->landingRoute)
        ->assertSessionMissing('url.intended');
})->with([
    'hidden dashboard'  => ['admin.dashboard.index'],
    'forbidden locales' => ['admin.settings.locales.index'],
    'forgot password'   => ['admin.forget_password.create'],
]);

it('keeps My Account usable without a landing page and returns to sign-in after a reset', function (): void {
    $admin = $this->createAdminWithPermissions(permissions: ['dashboard']);

    $this->actingAs($admin, 'admin')->get(route('admin.account.edit'))
        ->assertOk()
        ->assertViewHas('backUrl', route('admin.session.create'));

    $this->assertAuthenticatedAs($admin, 'admin');
    auth()->guard('admin')->logout();

    $this->post(route('admin.reset_password.store'), [
        'email'                 => $admin->email,
        'token'                 => Password::broker('admins')->createToken($admin),
        'password'              => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ])->assertRedirect(route('admin.session.create'))
        ->assertSessionHas('error', trans('admin::app.errors.403.message'));

    $this->assertGuest('admin');
});
