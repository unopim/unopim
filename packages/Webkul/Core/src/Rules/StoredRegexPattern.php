<?php

namespace Webkul\Core\Rules;

use Closure;
use ErrorException;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Matches a value against a regex pattern an administrator stored on a field.
 *
 * The pattern is wrapped in the same `"` delimiters the former `regex: "..."`
 * string rule used, so existing patterns behave as before. Being a rule object,
 * the pattern can never be parsed into further rule names or modifiers, and a
 * pattern that does not compile fails the field instead of raising a warning.
 */
class StoredRegexPattern implements ValidationRule
{
    public function __construct(protected string $pattern) {}

    /**
     * Run the validation rule.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ((! is_string($value) && ! is_numeric($value)) || ! $this->matches((string) $value)) {
            $fail('validation.regex')->translate();
        }
    }

    /**
     * Whether a pattern compiles with the delimiters the stored patterns are wrapped in.
     * A pattern containing a double quote, or invalid syntax, never does.
     */
    public static function compiles(string $pattern): bool
    {
        return self::run(static fn (): int|false => preg_match('"'.$pattern.'"', '')) !== null;
    }

    /**
     * Whether the value matches the stored pattern.
     */
    protected function matches(string $value): bool
    {
        return self::run(fn (): int|false => preg_match('"'.$this->pattern.'"', $value)) === 1;
    }

    /**
     * Run a preg call. A pattern that does not compile raises a warning; it is turned
     * into an exception around this one call only, so no other warning is hidden.
     * Returns null when the pattern does not compile.
     */
    protected static function run(callable $call): ?int
    {
        set_error_handler(static function (int $severity, string $message): never {
            throw new ErrorException($message, 0, $severity);
        });

        try {
            $result = $call();

            return $result === false ? null : $result;
        } catch (ErrorException) {
            return null;
        } finally {
            restore_error_handler();
        }
    }
}
