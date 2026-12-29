<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Webkul\User\Models\Admin;

beforeEach(function () {
    Cache::flush();
});

function gravatarCacheEntry(array $overrides = []): array
{
    return array_merge([
        'found'         => true,
        'body'          => 'old-bytes',
        'content_type'  => 'image/png',
        'last_modified' => 'Fri, 08 May 2026 14:58:59 GMT',
        'fetched_at'    => now()->getTimestamp(),
    ], $overrides);
}

describe('Gravatar revalidation', function () {
    it('keeps avatar requests separate from the OAuth token rate limit', function (): void {
        $hash = hash('sha256', 'avatar@example.com');
        $url = route('admin.avatar.public', ['hash' => $hash]);

        Cache::put("admin.gravatar.{$hash}", gravatarCacheEntry(), 86400);
        Http::fake();

        $this->get($url)->assertOk()->assertHeader('X-RateLimit-Remaining', '119');
        $this->postJson('/oauth/token', [])->assertBadRequest();
        $this->get($url)->assertOk()->assertHeader('X-RateLimit-Remaining', '118');
    });

    it('does not contact gravatar while the cached payload is fresh', function () {
        $hash = hash('sha256', 'fresh@example.com');

        Cache::put("admin.gravatar.{$hash}", gravatarCacheEntry(), 86400);

        Http::fake();

        $response = $this->get(route('admin.avatar.public', ['hash' => $hash]));

        expect($response->getContent())->toBe('old-bytes');

        Http::assertNothingSent();
    });

    it('renders the admin header and caches a miss when a proxy refuses the Gravatar lookup', function (): void {
        $admin = Admin::factory()->create([
            'email'        => 'blocked@example.com',
            'image'        => null,
            'use_gravatar' => true,
        ]);
        $hash = hash('sha256', $admin->email);

        Http::fake([
            "gravatar.com/avatar/{$hash}*" => fn (): never => throw Http::failedRequest('', 403),
        ]);

        $this->loginAsAdmin($admin);

        $this->get(route('admin.account.edit'))
            ->assertOk()
            ->assertDontSee(route('admin.avatar.public', ['hash' => $hash]), false);

        expect(Cache::get("admin.gravatar.{$hash}")['found'])->toBeFalse();
    });

    it('preserves the cached avatar when a proxy refuses revalidation', function (): void {
        $hash = hash('sha256', 'blocked-refresh@example.com');

        Cache::put("admin.gravatar.{$hash}", gravatarCacheEntry([
            'fetched_at' => now()->getTimestamp() - 400,
        ]), 86400);

        Http::fake([
            "gravatar.com/avatar/{$hash}*" => fn (): never => throw Http::failedRequest('', 403),
        ]);

        Admin::refreshStaleGravatarPayload($hash);

        $cached = Cache::get("admin.gravatar.{$hash}");

        expect($cached['found'])->toBeTrue();
        expect($cached['body'])->toBe('old-bytes');
        expect($cached['fetched_at'])->toBeGreaterThan(now()->getTimestamp() - 10);
    });

    it('serves stale bytes immediately and revalidates conditionally in the background', function () {
        $hash = hash('sha256', 'stale@example.com');

        Cache::put("admin.gravatar.{$hash}", gravatarCacheEntry([
            'fetched_at' => now()->getTimestamp() - 400,
        ]), 86400);

        Http::fake([
            "gravatar.com/avatar/{$hash}*" => Http::response('new-bytes', 200, [
                'Content-Type'  => 'image/png',
                'Last-Modified' => 'Sat, 09 May 2026 10:00:00 GMT',
            ]),
        ]);

        $stale = $this->get(route('admin.avatar.public', ['hash' => $hash]));

        expect($stale->getContent())->toBe('old-bytes');

        Http::assertSent(fn ($request) => $request->header('If-Modified-Since') === ['Fri, 08 May 2026 14:58:59 GMT']);

        $fresh = $this->get(route('admin.avatar.public', ['hash' => $hash]));

        expect($fresh->getContent())->toBe('new-bytes');
        expect($fresh->headers->get('Last-Modified'))->toBe('Sat, 09 May 2026 10:00:00 GMT');
    });

    it('keeps the cached bytes when the upstream answers 304', function () {
        $hash = hash('sha256', 'unchanged@example.com');

        Cache::put("admin.gravatar.{$hash}", gravatarCacheEntry([
            'fetched_at' => now()->getTimestamp() - 400,
        ]), 86400);

        Http::fake([
            "gravatar.com/avatar/{$hash}*" => Http::response('', 304),
        ]);

        $this->get(route('admin.avatar.public', ['hash' => $hash]));

        $cached = Cache::get("admin.gravatar.{$hash}");

        expect($cached['body'])->toBe('old-bytes');
        expect($cached['found'])->toBeTrue();
        expect($cached['fetched_at'])->toBeGreaterThan(now()->getTimestamp() - 10);
    });

    it('revalidates a stale miss so a newly created gravatar surfaces', function () {
        $hash = hash('sha256', 'new-gravatar@example.com');

        Cache::put("admin.gravatar.{$hash}", [
            'found'        => false,
            'body'         => '',
            'content_type' => 'image/png',
            'fetched_at'   => now()->getTimestamp() - 400,
        ], 600);

        Http::fake([
            "gravatar.com/avatar/{$hash}*" => Http::response('img-bytes', 200, ['Content-Type' => 'image/png']),
        ]);

        $this->get(route('admin.avatar.public', ['hash' => $hash]))->assertStatus(404);

        $this->get(route('admin.avatar.public', ['hash' => $hash]))->assertOk();
    });

    it('revalidates a legacy cache entry that predates freshness tracking', function () {
        $hash = hash('sha256', 'legacy@example.com');

        Cache::put("admin.gravatar.{$hash}", [
            'found'        => true,
            'body'         => 'old-bytes',
            'content_type' => 'image/png',
        ], 86400);

        Http::fake([
            "gravatar.com/avatar/{$hash}*" => Http::response('new-bytes', 200, ['Content-Type' => 'image/png']),
        ]);

        $this->get(route('admin.avatar.public', ['hash' => $hash]));

        expect(Cache::get("admin.gravatar.{$hash}")['body'])->toBe('new-bytes');
    });

    it('refreshes a given hash at most once per freshness window', function () {
        $hash = hash('sha256', 'throttled@example.com');

        Cache::put("admin.gravatar.{$hash}", gravatarCacheEntry([
            'fetched_at' => now()->getTimestamp() - 400,
        ]), 86400);

        Http::fake([
            "gravatar.com/avatar/{$hash}*" => Http::response('', 304),
        ]);

        $this->get(route('admin.avatar.public', ['hash' => $hash]));
        $this->get(route('admin.avatar.public', ['hash' => $hash]));

        Http::assertSentCount(1);
    });
});

describe('Gravatar proxy cache headers', function () {
    it('sends a short revalidating cache header and the upstream last-modified date', function () {
        $hash = hash('sha256', 'headers@example.com');

        Cache::put("admin.gravatar.{$hash}", gravatarCacheEntry(), 86400);

        Http::fake();

        $response = $this->get(route('admin.avatar.public', ['hash' => $hash]));

        expect($response->headers->get('Cache-Control'))->toContain('public');
        expect($response->headers->get('Cache-Control'))->toContain('max-age=300');
        expect($response->headers->get('Cache-Control'))->toContain('must-revalidate');
        expect($response->headers->get('Last-Modified'))->toBe('Fri, 08 May 2026 14:58:59 GMT');
    });

    it('answers 304 when the browser revalidates an unchanged avatar', function () {
        $hash = hash('sha256', 'conditional@example.com');

        Cache::put("admin.gravatar.{$hash}", gravatarCacheEntry(), 86400);

        Http::fake();

        $response = $this->get(
            route('admin.avatar.public', ['hash' => $hash]),
            ['If-Modified-Since' => 'Fri, 08 May 2026 14:58:59 GMT'],
        );

        $response->assertStatus(304);

        expect($response->getContent())->toBe('');
    });

    it('sends the bytes when the browser holds an older copy', function () {
        $hash = hash('sha256', 'outdated-copy@example.com');

        Cache::put("admin.gravatar.{$hash}", gravatarCacheEntry(), 86400);

        Http::fake();

        $response = $this->get(
            route('admin.avatar.public', ['hash' => $hash]),
            ['If-Modified-Since' => 'Mon, 04 May 2026 10:00:00 GMT'],
        );

        $response->assertOk();

        expect($response->getContent())->toBe('old-bytes');
    });
});

describe('Gravatar cache invalidation on admin writes', function () {
    it('forgets the cached gravatar when the admin email changes', function () {
        $admin = Admin::factory()->create(['email' => 'before@example.com']);

        Cache::put('admin.gravatar.'.hash('sha256', 'before@example.com'), gravatarCacheEntry(), 86400);

        $admin->update(['email' => 'after@example.com']);

        expect(Cache::has('admin.gravatar.'.hash('sha256', 'before@example.com')))->toBeFalse();
    });

    it('forgets the cached gravatar when the gravatar toggle changes', function () {
        $admin = Admin::factory()->create([
            'email'        => 'toggled@example.com',
            'use_gravatar' => false,
        ]);

        Cache::put('admin.gravatar.'.hash('sha256', 'toggled@example.com'), gravatarCacheEntry(), 86400);

        $admin->update(['use_gravatar' => true]);

        expect(Cache::has('admin.gravatar.'.hash('sha256', 'toggled@example.com')))->toBeFalse();
    });

    it('keeps the cached gravatar when an unrelated field changes', function () {
        $admin = Admin::factory()->create(['email' => 'stable@example.com']);

        Cache::put('admin.gravatar.'.hash('sha256', 'stable@example.com'), gravatarCacheEntry(), 86400);

        $admin->update(['name' => 'Renamed Admin']);

        expect(Cache::has('admin.gravatar.'.hash('sha256', 'stable@example.com')))->toBeTrue();
    });
});
