<?php

use Webkul\AiAgent\Http\Controllers\ChatController;
use Webkul\Core\Models\Channel;
use Webkul\Core\Models\Locale;

/**
 * Call a protected scope resolver on the chat controller.
 */
function resolveChatScope(string $method, mixed $pageCode): string
{
    return (new ReflectionMethod(ChatController::class, $method))->invoke(app(ChatController::class), $pageCode);
}

it('keeps the page locale when it is active', function (): void {
    Locale::whereIn('code', ['en_US', 'de_DE'])->update(['status' => 1]);

    expect(resolveChatScope('resolveActiveLocaleCode', 'de_DE'))->toBe('de_DE');
});

it('replaces an inactive or unknown page locale with the catalog scope', function (?string $pageLocale): void {
    Locale::where('code', 'en_US')->update(['status' => 1]);
    Locale::where('code', 'de_DE')->update(['status' => 0]);

    $resolved = resolveChatScope('resolveActiveLocaleCode', $pageLocale === 'inactive' ? 'de_DE' : $pageLocale);

    expect($resolved)->not->toBe('de_DE')
        ->and($resolved)->not->toBe('xx_XX')
        ->and(Locale::where('code', $resolved)->value('status'))->toBe(1);
})->with(['inactive', 'xx_XX', null]);

it('keeps the page channel when it exists', function (): void {
    $channel = Channel::factory()->create();

    expect(resolveChatScope('resolveExistingChannelCode', $channel->code))->toBe($channel->code);
});

it('replaces an unknown page channel with an existing channel', function (?string $pageChannel): void {
    $resolved = resolveChatScope('resolveExistingChannelCode', $pageChannel);

    expect(Channel::where('code', $resolved)->exists())->toBeTrue();
})->with(['no_such_channel', null]);

it('accepts only an active page locale as the page scope', function (?string $pageLocale, bool $accepted): void {
    Locale::whereIn('code', ['en_US', 'de_DE'])->update(['status' => 1]);
    Locale::where('code', 'nl_NL')->update(['status' => 0]);

    $result = (new ReflectionMethod(ChatController::class, 'activeLocaleCode'))->invoke(app(ChatController::class), $pageLocale);

    expect($result !== null)->toBe($accepted);
})->with([['de_DE', true], ['nl_NL', false], ['xx_XX', false], [null, false]]);
