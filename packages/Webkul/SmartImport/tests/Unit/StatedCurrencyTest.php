<?php

use Webkul\SmartImport\Recipe\StatedCurrency;

it('tells when an amount names another currency than the one it is saved in', function (string $value, string $currency, bool $differs) {
    expect(StatedCurrency::differs($value, $currency))->toBe($differs);
})->with([
    'leading code, same'      => ['EUR 12.50', 'EUR', false],
    'leading code, other'     => ['USD 12.50', 'EUR', true],
    'trailing code, other'    => ['12.50 GBP', 'EUR', true],
    'trailing code, same'     => ['12,50 EUR', 'EUR', false],
    'code inside a word'      => ['EURO12', 'USD', false],
    'unique symbol, other'    => ['£12.50', 'EUR', true],
    'shared symbol, matching' => ['$12.50', 'USD', false],
    'plain number'            => ['12.50', 'EUR', false],
]);
