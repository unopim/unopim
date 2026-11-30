<?php

use Webkul\Attribute\Models\Attribute;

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
