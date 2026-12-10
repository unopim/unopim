<?php

namespace Webkul\SmartImport\Recipe;

class StatedCurrency
{
    protected const array SYMBOLS = [
        '€' => ['EUR'],
        '£' => ['GBP', 'EGP', 'GIP', 'FKP', 'SHP'],
        '$' => ['USD', 'AUD', 'CAD', 'NZD', 'SGD', 'HKD', 'MXN', 'ARS', 'CLP', 'COP', 'TWD', 'BRL'],
        '¥' => ['JPY', 'CNY'],
        '₹' => ['INR'],
        '₺' => ['TRY'],
        '₽' => ['RUB'],
        '₩' => ['KRW'],
        '₴' => ['UAH'],
        '₫' => ['VND'],
        '₱' => ['PHP'],
    ];

    /**
     * The only currency a symbol stands for, if it stands for one alone.
     */
    public static function ofSymbol(string $symbol): ?string
    {
        $currencies = self::SYMBOLS[$symbol] ?? [];

        return count($currencies) === 1 ? $currencies[0] : null;
    }

    /**
     * Whether an amount names a currency other than the one it would be saved in.
     */
    public static function differs(string $value, string $currency): bool
    {
        if (preg_match('/(?:^[A-Z]{3}(?=[\s\d]))|(?:(?<=[\s\d])[A-Z]{3}$)/', $value, $match)) {
            return $match[0] !== $currency;
        }

        return preg_match('/\p{Sc}/u', $value, $match) === 1
            && isset(self::SYMBOLS[$match[0]])
            && ! in_array($currency, self::SYMBOLS[$match[0]], true);
    }
}
