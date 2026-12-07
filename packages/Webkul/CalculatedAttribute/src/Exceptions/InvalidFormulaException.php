<?php

namespace Webkul\CalculatedAttribute\Exceptions;

use RuntimeException;

/**
 * Raised when a formula cannot be accepted: bad syntax, an unknown variable, a
 * function outside the whitelist, or a circular dependency.
 *
 * The message is written to be shown to an admin as-is, so the named static
 * constructors carry the wording rather than the call sites.
 */
class InvalidFormulaException extends RuntimeException
{
    /**
     * The attribute codes forming a dependency cycle, in order, or an empty
     * array when this exception is not about circularity.
     *
     * @var array<int, string>
     */
    protected array $cycle = [];

    /**
     * Create an exception for a formula that does not parse.
     *
     * The parser's own message is English only, so only the position is
     * carried over into the translated text.
     */
    public static function syntax(int $position): self
    {
        return new self(trans('calculated_attribute::app.formula.errors.syntax', ['position' => $position]));
    }

    /**
     * Create an exception for a name that is neither an attribute nor a system variable.
     */
    public static function unknownVariable(string $name): self
    {
        return new self(trans('calculated_attribute::app.formula.errors.unknown-variable', ['name' => $name]));
    }

    /**
     * Create an exception for a function outside the whitelist.
     */
    public static function disallowedFunction(string $name): self
    {
        return new self(trans('calculated_attribute::app.formula.errors.disallowed-function', ['name' => $name]));
    }

    /**
     * Create an exception for an operator a formula may not use.
     */
    public static function disallowedOperator(string $name): self
    {
        return new self(trans('calculated_attribute::app.formula.errors.disallowed-operator', ['name' => $name]));
    }

    /**
     * Create an exception for a name reserved for internal context keys.
     */
    public static function reservedVariable(string $name): self
    {
        return new self(trans('calculated_attribute::app.formula.errors.reserved-variable', ['name' => $name]));
    }

    /**
     * Create an exception for a formula over the length limit.
     */
    public static function tooLong(int $max): self
    {
        return new self(trans('calculated_attribute::app.formula.errors.too-long', ['max' => $max]));
    }

    /**
     * Create an exception for a calculated attribute without a formula.
     */
    public static function blank(): self
    {
        return new self(trans('calculated_attribute::app.formula.errors.empty'));
    }

    /**
     * Create an exception for a formula that closes a dependency cycle.
     *
     * @param  array<int, string>  $cycle  the cycle, already closed (first code repeated last)
     */
    public static function circular(array $cycle): self
    {
        $exception = new self(trans('calculated_attribute::app.formula.errors.circular', [
            'cycle' => implode(' -> ', $cycle),
        ]));

        $exception->cycle = $cycle;

        return $exception;
    }

    /**
     * Get the attribute codes that form the reported cycle, in order.
     *
     * @return array<int, string>
     */
    public function cycle(): array
    {
        return $this->cycle;
    }
}
