<?php

namespace Webkul\Core\Helpers;

/**
 * Encodes stored values for places where they are read as JavaScript: a Vue binding
 * (compiled as an expression) or an inline script.
 *
 * Blade's `{{ }}` only escapes HTML. The browser decodes that escaping before Vue
 * compiles a binding, so a quote in a stored value ends a hand-quoted string, and
 * a raw `json_encode()` echoed into a script leaves `<!--<script>` free to change
 * how the HTML parser reads it. The hex flags turn quotes, angle brackets and
 * ampersands into unicode escapes, so the value stays one literal in both.
 */
class JsLiteral
{
    public const FLAGS = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR;

    /**
     * Any JSON-encodable value as a literal.
     */
    public static function encode(mixed $value): string
    {
        return json_encode($value, self::FLAGS);
    }

    /**
     * A scalar as a string literal, so a stored null or number can never turn into
     * anything but text.
     */
    public static function string(mixed $value): string
    {
        return self::encode((string) $value);
    }
}
