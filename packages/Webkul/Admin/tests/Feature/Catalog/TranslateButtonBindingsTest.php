<?php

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
