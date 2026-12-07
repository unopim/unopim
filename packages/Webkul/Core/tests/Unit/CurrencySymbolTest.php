<?php

use Illuminate\Support\Facades\DB;
use Webkul\Core\Models\Currency;
use Webkul\Core\Repositories\CurrencyRepository;
use Webkul\Core\RequestMemo;

beforeEach(function (): void {
    app()->setLocale('en_US');
    currencySymbolTestResetCore();
});

/**
 * Drop the core singleton so the next call builds it again.
 */
function currencySymbolTestResetCore(): void
{
    app()->forgetInstance('core');
}

/**
 * Store the given symbol on the currency row with the given code and return that currency.
 */
function currencySymbolTestCurrency(string $code, string $symbol): Currency
{
    $currency = Currency::updateOrCreate(['code' => $code], ['symbol' => $symbol]);

    currencySymbolTestResetCore();

    return $currency;
}

it('returns the stored symbol for a code the locale only knows by its ISO code', function (): void {
    currencySymbolTestCurrency('UAH', '₴');

    expect(core()->currencySymbol('UAH'))->toBe('₴');
});

it('returns the stored symbol for a currency model', function (): void {
    $currency = currencySymbolTestCurrency('UAH', '₴');

    expect(core()->currencySymbol($currency))->toBe('₴');
});

it('falls back to the locale symbol when no symbol is stored', function (): void {
    $currency = currencySymbolTestCurrency('EUR', '');

    expect(core()->currencySymbol('EUR'))->toBe('€')
        ->and(core()->currencySymbol($currency))->toBe('€');
});

it('reads the stored symbols once per request', function (): void {
    currencySymbolTestCurrency('UAH', '₴');

    core()->currencySymbol('UAH');

    DB::enableQueryLog();

    core()->currencySymbol('UAH');
    core()->currencySymbol('EUR');

    expect(DB::getQueryLog())->toBeEmpty();
});

it('falls back to the locale symbol for a code that has no currency row', function (): void {
    Currency::where('code', 'JPY')->delete();

    currencySymbolTestResetCore();

    expect(core()->currencySymbol('JPY'))->toBe('¥');
});

it('keeps applying a stored symbol the locale does not use when formatting a price', function (): void {
    currencySymbolTestCurrency('UAH', '₴');

    expect(core()->formatPrice(10, 'UAH'))->toContain('₴')
        ->not->toContain('UAH');
});

it('keeps applying a stored base currency symbol the locale does not use', function (): void {
    currencySymbolTestCurrency('UAH', '₴');

    config()->set('app.currency', 'UAH');

    currencySymbolTestResetCore();

    expect(core()->formatBasePrice(10))->toContain('₴')
        ->not->toContain('UAH');
});

it('formats a price with the locale pattern when the stored symbol matches the locale symbol', function (): void {
    currencySymbolTestCurrency('EUR', '€');

    expect(core()->formatPrice(10, 'EUR'))->toBe((new NumberFormatter('en_US', NumberFormatter::CURRENCY))->formatCurrency(10, 'EUR'));
});

it('falls back to the locale symbol when the stored symbol is the ISO code', function (): void {
    $currency = currencySymbolTestCurrency('AUD', 'AUD');

    expect(core()->currencySymbol('AUD'))->toBe('A$')
        ->and(core()->currencySymbol($currency))->toBe('A$');
});

it('sees a symbol saved after the stored symbols were read', function (): void {
    $currency = currencySymbolTestCurrency('UAH', '₴');

    core()->currencySymbol('UAH');

    app(CurrencyRepository::class)->update(['symbol' => 'грн'], $currency->id);

    expect(core()->currencySymbol('UAH'))->toBe('грн');
});

it('reads the stored symbols from the database rather than the cached currency list', function (): void {
    currencySymbolTestCurrency('UAH', '₴');

    app(CurrencyRepository::class)->all();

    Currency::query()->where('code', 'UAH')->toBase()->update(['symbol' => 'грн']);

    expect(core()->currencySymbol('UAH'))->toBe('грн');
});

it('forgets the stored symbols when a currency is deleted', function (): void {
    $currency = currencySymbolTestCurrency('UAH', '₴');

    core()->currencySymbol('UAH');

    app(CurrencyRepository::class)->delete($currency->id);

    expect(app(RequestMemo::class)->has('core.currency_symbols'))->toBeFalse();
});
