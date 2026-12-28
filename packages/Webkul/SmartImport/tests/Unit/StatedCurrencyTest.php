<?php

use Webkul\SmartImport\Recipe\StatedCurrency;

it('tells when an amount names another currency than the one it is saved in', function (string $value, string $currency, bool $differs): void {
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
    'code in small letters'   => ['24 usd', 'USD', false],
    'word for a currency'     => ['Rs 24', 'USD', true],
]);

it('reads the currency an amount states', function (string $value, ?string $currency): void {
    expect(StatedCurrency::ofAmount($value))->toBe($currency);
})->with([
    'code after'           => ['24 INR', 'INR'],
    'code before'          => ['INR 24', 'INR'],
    'small letters'        => ['24 inr', 'INR'],
    'symbol before'        => ['₹24', 'INR'],
    'symbol after'         => ['24 ₹', 'INR'],
    'word'                 => ['Rs 24', 'INR'],
    'word with a dot'      => ['Rs. 1,299.00', 'INR'],
    'shared symbol'        => ['$24', 'USD'],
    'no currency'          => ['24', null],
    'a unit, not a money'  => ['24 pcs', null],
    'text around a number' => ['Item 24 INR', null],
]);

it('reads the currency a column name states', function (string $name, ?string $currency): void {
    expect(StatedCurrency::ofName($name))->toBe($currency);
})->with([
    'code in brackets'           => ['Price (INR)', 'INR'],
    'code at the end'            => ['Price INR', 'INR'],
    'code after an underscore'   => ['Price_INR', 'INR'],
    'symbol in brackets'         => ['Price (₹)', 'INR'],
    'small letters in brackets'  => ['price (inr)', 'INR'],
    'code before the name'       => ['INR Price', 'INR'],
    'word in brackets'           => ['Price (Rs)', 'INR'],
    'pound sign'                 => ['Price (£)', 'GBP'],
    'dollar sign'                => ['Price ($)', 'USD'],
    'a word in small letters'    => ['Show on top', null],
    'a word before the name'     => ['All Sizes', null],
    'no currency'                => ['Weight', null],
]);

it('takes the amount out of the currency it states', function (string $value, string $amount): void {
    expect(StatedCurrency::strip($value))->toBe($amount);
})->with([
    ['24 usd', '24'],
    ['Rs. 1,299.00', '1,299.00'],
    ['₹24', '24'],
    ['12,50 EUR', '12,50'],
    ['24 pcs', '24 pcs'],
]);

it('reads only capitals, symbols and currency words where a unit could stand', function (string $value, ?string $currency): void {
    expect(StatedCurrency::ofAmount($value, anyCase: false))->toBe($currency);
})->with([
    'a weight'          => ['5 kgs', null],
    'a cup measure'     => ['24 cup', null],
    'a name'            => ['Top 10', null],
    'code in capitals'  => ['24 INR', 'INR'],
    'symbol'            => ['₹24', 'INR'],
    'word for currency' => ['Rs 24', 'INR'],
]);

it('reads a unit in brackets of a name that is no price as no currency', function (string $name, bool $isPrice, ?string $currency): void {
    expect(StatedCurrency::ofName($name, anyCase: $isPrice))->toBe($currency);
})->with([
    'weight in small letters' => ['Weight (kgs)', false, null],
    'price in small letters'  => ['price (inr)', true, 'INR'],
    'weight in capitals'      => ['Weight (EUR)', false, 'EUR'],
]);
