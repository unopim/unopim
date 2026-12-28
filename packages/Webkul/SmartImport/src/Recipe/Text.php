<?php

namespace Webkul\SmartImport\Recipe;

class Text
{
    protected const string BLANK = '[\p{Z}\p{Cc}\x{00AD}\x{200B}-\x{200F}\x{2060}\x{FEFF}]+';

    /**
     * Strip blanks from both ends, including the invisible ones spreadsheets and web pages leave behind.
     */
    public static function trim(?string $value): string
    {
        return preg_replace('/\A'.self::BLANK.'|'.self::BLANK.'\z/u', '', (string) $value) ?? trim((string) $value);
    }

    /**
     * Trim, then drop the empty list entries exports leave at the end, as in "Nicaraguan|||".
     * One flat class keeps the match linear; a group repeating a repeated class backtracks without end on long blank runs.
     */
    public static function tidy(?string $value): string
    {
        return self::trim(preg_replace('/[\p{Z}\p{Cc}\x{00AD}\x{200B}-\x{200F}\x{2060}\x{FEFF}|;]+\z/u', '', self::trim($value)) ?? self::trim($value));
    }

    /**
     * Whether a cell only says that there is no value, as "N/A" or "-" do.
     */
    public static function isPlaceholder(string $value): bool
    {
        return in_array(mb_strtolower(self::trim($value)), config('smart_import.empty_values', []), true);
    }

    /**
     * Whether a name holds one of the words, also inside CamelCase as in "RetailPrice".
     *
     * @param  list<string>  $words
     */
    public static function hasWord(string $name, array $words): bool
    {
        $parts = preg_split('/[^\p{L}]+/u', mb_strtolower((string) preg_replace('/(?<=\p{Ll})(?=\p{Lu})/u', ' ', $name)), flags: PREG_SPLIT_NO_EMPTY) ?: [];

        return array_intersect($parts, $words) !== [];
    }

    /**
     * Whether a column name speaks of a price, as "Price", "MSRP" or "Preis" do.
     */
    public static function isPriceName(string $name): bool
    {
        return self::hasWord($name, config('smart_import.price_words', []));
    }
}
