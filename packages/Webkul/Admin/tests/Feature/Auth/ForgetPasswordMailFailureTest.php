<?php

use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Mailer\Exception\TransportException;
use Webkul\User\Models\Admin;

beforeEach(function () {
    // Nothing listens on 127.0.0.1:1, so the transport throws on send.
    config([
        'mail.default'      => 'smtp',
        'mail.mailers.smtp' => [
            'transport' => 'smtp',
            'host'      => '127.0.0.1',
            'port'      => 1,
            'timeout'   => 1,
        ],
    ]);
});

it('returns a 200 warning (never a 500) when the reset mail cannot be sent', function () {
    Admin::factory()->create([
        'email'    => 'smtp-broken@example.com',
        'password' => Hash::make('password'),
        'status'   => 1,
    ]);

    $response = $this->postJson(route('admin.forget_password.store'), [
        'email' => 'smtp-broken@example.com',
    ]);

    $response->assertOk();
    $response->assertJson([
        'message' => trans('admin::app.users.forget-password.create.email-settings-error'),
        'type'    => 'warning',
    ]);
});

it('flashes a warning on a non-ajax submit when the reset mail cannot be sent', function () {
    Admin::factory()->create([
        'email'    => 'smtp-broken-web@example.com',
        'password' => Hash::make('password'),
        'status'   => 1,
    ]);

    $response = $this->post(route('admin.forget_password.store'), [
        'email' => 'smtp-broken-web@example.com',
    ]);

    $response->assertRedirect(route('admin.forget_password.create'));
    $response->assertSessionHas('warning', trans('admin::app.users.forget-password.create.email-settings-error'));
});

it('answers a known and an unknown email alike when the mail server is unreachable', function () {
    Admin::factory()->create(['email' => 'smtp-broken@example.com', 'status' => 1]);

    $known = $this->postJson(route('admin.forget_password.store'), ['email' => 'smtp-broken@example.com']);
    $unknown = $this->postJson(route('admin.forget_password.store'), ['email' => 'no-such-admin@example.com']);

    expect($unknown->json())->toBe($known->json())
        ->and($unknown->status())->toBe($known->status());
});

it('answers a known and an unknown email alike when only the send fails', function () {
    config(['mail.default' => 'array']);

    Event::listen(MessageSending::class, fn () => throw new TransportException('Recipient refused'));

    Admin::factory()->create(['email' => 'send-fails@example.com', 'status' => 1]);

    $known = $this->postJson(route('admin.forget_password.store'), ['email' => 'send-fails@example.com']);
    $unknown = $this->postJson(route('admin.forget_password.store'), ['email' => 'no-such-admin@example.com']);

    expect($known->assertOk()->json())->toBe($unknown->assertOk()->json());
});

it('connects to the mail server once for many anonymous requests', function () {
    Exceptions::fake();

    foreach (range(1, 3) as $attempt) {
        $this->postJson(route('admin.forget_password.store'), ['email' => "anonymous-{$attempt}@example.com"])
            ->assertOk()
            ->assertJson(['type' => 'warning']);
    }

    Exceptions::assertReportedCount(1);
});
