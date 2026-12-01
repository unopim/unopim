<?php

use Illuminate\Support\Facades\Blade;
use Webkul\Attribute\Models\Attribute;
use Webkul\Core\Models\CoreConfig;

function storeTranslationConfig(string $key, string $value): void
{
    CoreConfig::query()->updateOrCreate(
        ['code' => 'general.magic_ai.translation.'.$key, 'channel_code' => core()->getRequestedChannelCode(), 'locale_code' => core()->getRequestedLocaleCode()],
        ['value' => $value],
    );
}

const HOSTILE_FIELD_LABEL = "x') + alert(document.domain) + ('";

it('binds the stored field label and codes to the translate button as inert JSON string literals', function (): void {
    $this->loginAsAdmin();

    $html = view('admin::catalog.products.edit.fields.translate-button', [
        'field'              => Attribute::factory()->make(['code' => "co'de", 'type' => 'text']),
        'fieldLabel'         => HOSTILE_FIELD_LABEL,
        'fieldType'          => 'text',
        'value'              => '<b>v</b>',
        'model'              => "m'odel",
        'currentLocaleCode'  => "en'_US",
        'currentChannelCode' => "de'fault",
    ])->render();

    preg_match("/\\s:field='([^']*)'/", $html, $match);

    expect($match)->not->toBeEmpty()
        ->and(json_decode($match[1]))->toBe(HOSTILE_FIELD_LABEL)
        ->and($html)
        ->not->toContain("'x')")
        ->not->toContain(":field=\"'")
        ->toContain(":id='\"co\\u0027de\"'")
        ->toContain(":model='\"m\\u0027odel\"'")
        ->toContain(":current-local-code='\"en\\u0027_US\"'")
        ->toContain(":current-channel='\"de\\u0027fault\"'");
});

it('binds the stored model and source locale of the translate menu entry as inert JSON string literals', function (): void {
    $this->loginAsAdmin();

    storeTranslationConfig('ai_model', "x') + alert(1) + ('");
    storeTranslationConfig('source_locale', "en'_US");

    $html = view('admin::catalog.products.edit.more-actions.translate-action')->render();

    preg_match("/\\s:model='([^']*)'/", $html, $model);
    preg_match("/\\s:locale-value='([^']*)'/", $html, $locale);

    expect($model)->not->toBeEmpty()
        ->and(json_decode($model[1]))->toBe("x') + alert(1) + ('")
        ->and($locale)->not->toBeEmpty()
        ->and(json_decode($locale[1]))->toBe("en'_US")
        ->and($html)->not->toContain(":model=\"'");
});

it('binds the source locale of the field translate button as an inert JSON string literal', function (): void {
    $this->loginAsAdmin();

    $html = view('admin::catalog.products.edit.fields.translate-button', [
        'field'              => Attribute::factory()->make(['code' => 'name', 'type' => 'text']),
        'fieldLabel'         => 'Name',
        'fieldType'          => 'text',
        'value'              => '',
        'model'              => 'gpt',
        'currentLocaleCode'  => 'en_US',
        'currentChannelCode' => 'default',
        'localeValue'        => "en'_US",
    ])->render();

    preg_match("/\\s:locale-value='([^']*)'/", $html, $locale);

    expect($locale)->not->toBeEmpty()
        ->and(json_decode($locale[1]))->toBe("en'_US");
});

it('binds the stored translation settings of the settings page as inert JSON string literals', function (): void {
    $this->loginAsAdmin();

    storeTranslationConfig('source_locale', "en'_US");
    storeTranslationConfig('target_channel', "de') + alert(1) + ('");

    $html = view('admin::configuration.magic-ai.field.target-locale', [
        'item'  => ['key' => 'general.magic_ai.translation'],
        'field' => ['name' => 'target_locale', 'title' => 'Target locale'],
    ])->render();

    preg_match("/\\s:source-locale='([^']*)'/", $html, $locale);
    preg_match("/\\s:target-channel='([^']*)'/", $html, $channel);

    expect($locale)->not->toBeEmpty()
        ->and(json_decode($locale[1]))->toBe("en'_US")
        ->and($channel)->not->toBeEmpty()
        ->and(json_decode($channel[1]))->toBe("de') + alert(1) + ('")
        ->and($html)->not->toContain(":source-locale=\"'")
        ->not->toContain(":target-channel=\"'");
});

it('keeps a channel name from breaking out of the translate panel script', function (): void {
    $this->loginAsAdmin();

    $channel = core()->getAllChannels()->first();
    $original = $channel->name;

    $channel->update(['name' => '<!--<script>alert(1)</script>']);

    try {
        $html = Blade::render("@include('admin::catalog.products.edit.more-actions.translate-action')@stack('scripts')");
    } finally {
        $channel->update(['name' => $original]);
    }

    expect($html)
        ->toContain('channelOptions: ')
        ->not->toContain('<!--<script>alert(1)')
        ->toContain('\u003C!--\u003Cscript\u003E');
});
