<?php

namespace Webkul\Core\Helpers;

/**
 * The validation types an attribute, category field or association type field may
 * store, kept in one place so the admin forms, the API, the importers and the
 * client- and server-side rules cannot drift apart.
 *
 * `numeric` is the legacy spelling of `number` that seeded demo attributes still
 * carry; `none` is what the admin forms send to clear the setting.
 */
class StoredValidationTypes
{
    /**
     * Types the admin forms offer.
     */
    public const OFFERED = ['number', 'email', 'decimal', 'url', 'regex'];

    public const LEGACY_NUMERIC = 'numeric';

    public const NONE = 'none';

    /**
     * The offered type a stored value stands for, or null when it is empty or not
     * one this application offers.
     */
    public static function canonical(mixed $validation): ?string
    {
        if ($validation === self::LEGACY_NUMERIC) {
            return 'number';
        }

        return in_array($validation, self::OFFERED, true) ? $validation : null;
    }

    /**
     * Values a form or import may submit: the offered types and the two spellings
     * that are accepted but mean something else.
     *
     * @return array<int, string>
     */
    public static function accepted(): array
    {
        return [...self::OFFERED, self::LEGACY_NUMERIC, self::NONE];
    }

    /**
     * A submitted value as it is stored: `none` and the empty string clear the
     * setting, `numeric` becomes `number`, anything else is left for validation.
     */
    public static function normalize(mixed $validation): mixed
    {
        if (is_string($validation) && in_array($validation, ['', self::NONE], true)) {
            return null;
        }

        return $validation === self::LEGACY_NUMERIC ? 'number' : $validation;
    }
}
