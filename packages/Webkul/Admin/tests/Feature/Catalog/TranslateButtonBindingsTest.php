<?php

use Webkul\Core\Repositories\CoreConfigRepository;

/**
 * Store Magic AI translation settings through the same repository the settings form uses.
 *
 * @param  array<string, string>  $values
 */
function storeTranslationConfig(array $values): void
{
    app(CoreConfigRepository::class)->create([
        'general' => ['magic_ai' => ['translation' => $values]],
    ]);
}

/**
 * Render the translate button the way the product form includes it.
 *
 * @param  array<string, string>  $overrides
 */
function renderTranslateButton(array $overrides = []): string
{
    $data = array_merge([
        'code'               => 'name',
        'fieldLabel'         => 'Name',
        'fieldType'          => 'text',
        'model'              => 'gpt-4o',
        'currentLocaleCode'  => 'en_US',
        'currentChannelCode' => 'default',
    ], $overrides);

    return view('admin::catalog.products.edit.fields.translate-button', [
        'field'                    => (object) ['code' => $data['code']],
        'value'                    => 'Stored value',
        'fieldLabel'               => $data['fieldLabel'],
        'fieldType'                => $data['fieldType'],
        'currentLocaleCode'        => $data['currentLocaleCode'],
        'currentChannelCode'       => $data['currentChannelCode'],
        'globaltranslationEnabled' => 1,
        'channelValue'             => 'default',
        'localeValue'              => 'en_US',
        'targetChannel'            => 'default',
        'targetlocales'            => json_encode(['de_DE']),
        'model'                    => $data['model'],
    ])->render();
}

/**
 * The JavaScript value Vue would compile from one `:prop` binding, after the
 * browser has decoded the HTML attribute.
 */
function translateButtonBinding(string $html, string $prop): mixed
{
    expect(preg_match("/\\s:{$prop}='([^']*)'/", $html, $match))->toBe(1, "binding :{$prop} not found as a JSON literal");

    return json_decode(html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5), flags: JSON_THROW_ON_ERROR);
}

dataset('translate button bindings', [
    'attribute name'  => ['field', 'fieldLabel'],
    'attribute code'  => ['id', 'code'],
    'attribute type'  => ['field-type', 'fieldType'],
    'ai model'        => ['model', 'model'],
    'locale code'     => ['current-local-code', 'currentLocaleCode'],
    'channel code'    => ['current-channel', 'currentChannelCode'],
]);

it('keeps a stored value with quotes and markup a single string literal', function (string $prop, string $key): void {
    $hostile = "x'+alert(document.domain)+'\"</v-translate-form><img src=x onerror=alert(1)>\\";

    $html = renderTranslateButton([$key => $hostile]);

    expect(translateButtonBinding($html, $prop))->toBe($hostile)
        ->and($html)->not->toContain("'+alert(document.domain)+'")
        ->and($html)->not->toContain('<img src=x');
})->with('translate button bindings');

it('still passes ordinary values through unchanged', function (string $prop, string $key): void {
    $html = renderTranslateButton();

    $expected = [
        'fieldLabel'         => 'Name',
        'code'               => 'name',
        'fieldType'          => 'text',
        'model'              => 'gpt-4o',
        'currentLocaleCode'  => 'en_US',
        'currentChannelCode' => 'default',
    ][$key];

    expect(translateButtonBinding($html, $prop))->toBe($expected);
})->with('translate button bindings');

it('keeps a stored ai model a single string literal in the more actions translate menu', function (): void {
    $hostile = "x'+alert(document.domain)+'\"</v-translate-attribute><img src=x onerror=alert(1)>\\";

    storeTranslationConfig(['ai_model' => $hostile]);

    $html = view('admin::catalog.products.edit.more-actions.translate-action')->render();

    expect(translateButtonBinding($html, 'model'))->toBe($hostile)
        ->and($html)->not->toContain("'+alert(document.domain)+'")
        ->and($html)->not->toContain('<img src=x');
});

it('keeps stored source locale and target channel single string literals in the target locale setting', function (string $prop, string $key): void {
    $hostile = "x'+alert(document.domain)+'\"</v-translation-target-locale><img src=x onerror=alert(1)>\\";

    storeTranslationConfig([$key => $hostile]);

    $html = view('admin::configuration.magic-ai.field.target-locale', [
        'item'  => ['key' => 'general.magic_ai.translation'],
        'field' => ['name' => 'target_locale', 'title' => 'Target locales'],
    ])->render();

    expect(translateButtonBinding($html, $prop))->toBe($hostile)
        ->and($html)->not->toContain("'+alert(document.domain)+'")
        ->and($html)->not->toContain('<img src=x');
})->with([
    'source locale'  => ['source-locale', 'source_locale'],
    'target channel' => ['target-channel', 'target_channel'],
]);

it('still binds ordinary translation settings unchanged', function (): void {
    storeTranslationConfig([
        'ai_model'       => 'gpt-4o',
        'source_locale'  => 'en_US',
        'target_channel' => 'default',
    ]);

    $menu = view('admin::catalog.products.edit.more-actions.translate-action')->render();

    $setting = view('admin::configuration.magic-ai.field.target-locale', [
        'item'  => ['key' => 'general.magic_ai.translation'],
        'field' => ['name' => 'target_locale', 'title' => 'Target locales'],
    ])->render();

    expect(translateButtonBinding($menu, 'model'))->toBe('gpt-4o')
        ->and(translateButtonBinding($setting, 'source-locale'))->toBe('en_US')
        ->and(translateButtonBinding($setting, 'target-channel'))->toBe('default');
});
