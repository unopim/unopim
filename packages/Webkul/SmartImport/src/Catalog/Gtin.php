<?php

namespace Webkul\SmartImport\Catalog;

use Webkul\Publication\Rules\Gs1CheckDigit;

class Gtin
{
    protected const array LENGTHS = [8, 12, 13, 14];

    /**
     * @var array<string, int>|null
     */
    protected ?array $codes = null;

    /**
     * Whether the attribute holds a barcode.
     */
    public function isGtinAttribute(string $code): bool
    {
        $this->codes ??= array_flip(config('smart_import.gtin_attributes', []));

        return isset($this->codes[mb_strtolower($code)]);
    }

    /**
     * Whether the value is a barcode with a correct check digit.
     */
    public function isValid(string $value): bool
    {
        $valid = true;

        (new Gs1CheckDigit)->validate('gtin', $value, function () use (&$valid): object {
            $valid = false;

            return new class
            {
                public function translate(): void {}
            };
        });

        return $valid;
    }

    /**
     * Restore leading zeros a spreadsheet dropped, when that gives a valid code.
     */
    public function repair(string $value): string
    {
        $digits = str_replace([' ', '-'], '', $value);

        if (! ctype_digit($digits)) {
            return $value;
        }

        foreach ($this->isValid($digits) ? [] : self::LENGTHS as $length) {
            $padded = str_pad($digits, $length, '0', STR_PAD_LEFT);

            if ($length > strlen($digits) && $this->isValid($padded)) {
                return $padded;
            }
        }

        return $digits;
    }

    /**
     * Form used to compare codes, since one code may be written with several lengths.
     */
    public function comparable(string $value): string
    {
        return ctype_digit($value) ? str_pad($value, 14, '0', STR_PAD_LEFT) : $value;
    }
}
