<?php

namespace Webkul\SmartImport\Transforms;

use Webkul\SmartImport\Contracts\CellTransform;
use Webkul\SmartImport\Exceptions\CannotTransformException;
use Webkul\SmartImport\Recipe\StatedCurrency;

/**
 * Reads numbers in any notation. Without a stated decimal mark, a value such as "1.234"
 * could mean two things and is refused, unless the file stored it as a number.
 * Fractions such as "5-1/2" are read only when they convert exactly, so no value is rounded.
 */
class NumberTransform implements CellTransform
{
    /**
     * A proper fraction with an optional whole part, as in "1/4", "5-1/2" or "5 1/2".
     */
    protected const string FRACTION = '/^([+-]?)(?:(\d{1,9})[\s-]+)?(\d{1,6})\/(\d{1,6})$/';

    /**
     * Most decimal places a fraction may need.
     */
    protected const int PLACES = 6;

    /**
     * Validation rules for the options this transform accepts.
     */
    public function rules(): array
    {
        return ['decimal' => ['sometimes', 'in:".",","']];
    }

    /**
     * Clean a filled cell value.
     */
    public function apply(string $value, array $options): string
    {
        if (preg_match(self::FRACTION, trim($value), $parts)) {
            return $this->fraction(...array_slice($parts, 1, 4));
        }

        $number = preg_replace('/(?<=\d)[\s\x{00A0}\x{202F}\'’](?=\d{3})/u', '', StatedCurrency::strip($value));

        if (! preg_match('/^[+-]?[\d.,]*\d[.,]?$/', (string) $number)) {
            throw new CannotTransformException;
        }

        $decimal = ($options['stored_number'] ?? false) ? '.' : $options['decimal'] ?? $this->decimalMark($number);
        $thousands = $decimal === ',' ? '.' : ',';
        $whole = explode($decimal, $number)[0];

        if (
            substr_count($number, $decimal) > 1
            || str_contains(strstr($number, $decimal) ?: '', $thousands)
            || (str_contains($whole, $thousands) && ! preg_match('/^[+-]?\d{1,3}(?:'.preg_quote($thousands, '/').'\d{3})+$/', $whole))
        ) {
            throw new CannotTransformException;
        }

        $clean = rtrim(str_replace([$thousands, $decimal], ['', '.'], $number), '.');

        return str_starts_with($clean, '.') ? '0'.$clean : ltrim($clean, '+');
    }

    /**
     * @throws CannotTransformException
     */
    protected function decimalMark(string $number): string
    {
        $dot = strrpos($number, '.');
        $comma = strrpos($number, ',');

        if ($dot !== false && $comma !== false) {
            return $dot > $comma ? '.' : ',';
        }

        if ($dot === false && $comma === false) {
            return '.';
        }

        $mark = $dot !== false ? '.' : ',';

        if (substr_count($number, $mark) > 1) {
            return $mark === '.' ? ',' : '.';
        }

        if (preg_match('/^[+-]?[1-9]\d{0,2}[.,]\d{3}$/', $number)) {
            throw new CannotTransformException;
        }

        return $mark;
    }

    /**
     * @throws CannotTransformException
     */
    protected function fraction(string $sign, string $whole, string $top, string $bottom): string
    {
        $top = (int) $top;
        $bottom = (int) $bottom;

        if ($bottom === 0 || $top >= $bottom) {
            throw new CannotTransformException;
        }

        for ($places = 0; $places <= self::PLACES; $places++) {
            $scaled = $top * 10 ** $places;

            if ($scaled % $bottom === 0) {
                $digits = str_pad((string) ((int) $whole * 10 ** $places + intdiv($scaled, $bottom)), $places + 1, '0', STR_PAD_LEFT);
                $number = $places === 0 ? $digits : substr($digits, 0, -$places).'.'.substr($digits, -$places);

                return ($sign === '-' ? '-' : '').$number;
            }
        }

        throw new CannotTransformException;
    }
}
