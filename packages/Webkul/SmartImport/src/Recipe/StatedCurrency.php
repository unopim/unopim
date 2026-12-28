<?php

namespace Webkul\SmartImport\Recipe;

use Symfony\Component\Intl\Currencies;

/**
 * Reads the currency an amount or a column name states: an ISO code in any letter case, a symbol,
 * or a word from "smart_import.currency_words", such as "Rs" for INR.
 */
class StatedCurrency
{
    /**
     * Currencies by symbol, the one most often meant first.
     */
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
     * A code, symbol or word of up to four letters.
     */
    protected const string TOKEN = '(\p{Sc}|[\p{L}.]{1,4})';

    /**
     * Digits with the marks that group them or end their whole part.
     */
    protected const string NUMBER = '[+-]?\d[\d.,\s\x{00A0}\x{202F}\'’]*';

    /**
     * The currency an amount states before or after its number, as in "24 USD", "usd 24", "₹24" or "Rs 24".
     *
     * @param  list<string>  $preferred  Currencies a shared symbol such as "$" is read as first
     * @param  bool  $anyCase  Whether a code may be written in small letters; off where the amount may hold a unit, as "5 kgs"
     */
    public static function ofAmount(string $value, array $preferred = [], bool $anyCase = true): ?string
    {
        $value = trim($value);

        if (preg_match('/^'.self::TOKEN.'\s*'.self::NUMBER.'$/u', $value, $match) || preg_match('/^'.self::NUMBER.'(?<=[\d\s])'.self::TOKEN.'$/u', $value, $match)) {
            return self::read($match[1], $preferred, $anyCase);
        }

        return null;
    }

    /**
     * The currency a column name states, as in "Price (EUR)", "Cost [€]", "Price_INR", "Price (rs)" or "INR Price".
     * Outside brackets a code must be written in capitals, so a word such as "top" or "All" is not read as one.
     *
     * @param  list<string>  $preferred
     * @param  bool  $anyCase  Whether a code in brackets may be written in small letters, as in "Price (inr)" but not "Weight (kgs)"
     */
    public static function ofName(string $name, array $preferred = [], bool $anyCase = true): ?string
    {
        $name = trim($name);

        return match (true) {
            preg_match('/[(\[]'.self::TOKEN.'[)\]]$/u', $name, $match) === 1   => self::read($match[1], $preferred, $anyCase),
            preg_match('/[\s_-]([A-Z]{3}|\p{Sc})$/u', $name, $match) === 1     => self::read($match[1], $preferred),
            preg_match('/^([A-Z]{3}|\p{Sc})[\s_-]/u', $name, $match) === 1     => self::read($match[1], $preferred),
            default                                                            => null,
        };
    }

    /**
     * The amount without the currency it states.
     */
    public static function strip(string $value): string
    {
        $token = self::ofAmount($value) === null ? '([A-Z]{3}|\p{Sc})' : self::TOKEN;

        return (string) preg_replace(['/^'.$token.'\s*(?=[+-]?\d)/u', '/(?<=\d)\s*'.$token.'$/u'], '', trim($value));
    }

    /**
     * Whether an amount names a currency other than the one it would be saved in.
     */
    public static function differs(string $value, string $currency): bool
    {
        $stated = self::ofAmount($value, [$currency]);

        return $stated !== null && $stated !== $currency;
    }

    /**
     * @param  list<string>  $preferred
     */
    protected static function read(string $token, array $preferred, bool $anyCase = true): ?string
    {
        if (isset(self::SYMBOLS[$token])) {
            return array_find(self::SYMBOLS[$token], fn (string $code): bool => in_array($code, $preferred, true)) ?? self::SYMBOLS[$token][0];
        }

        $word = mb_strtolower(rtrim($token, '.'));
        $named = array_change_key_case((array) config('smart_import.currency_words', []))[$word] ?? null;

        if ($named !== null) {
            return (string) $named;
        }

        $code = $anyCase ? mb_strtoupper($word) : $token;

        return preg_match('/^[A-Z]{3}$/', $code) === 1 && Currencies::exists($code) ? $code : null;
    }
}
