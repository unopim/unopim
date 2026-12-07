<?php

namespace Webkul\Core\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Refuses a regex pattern that can never match, so a field is not saved with a
 * pattern that makes every value of it fail without a hint. Patterns are checked
 * the way they are applied, see StoredRegexPattern.
 */
class ValidRegexPattern implements ValidationRule
{
    /**
     * Run the validation rule.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! StoredRegexPattern::compiles($value)) {
            $fail('validation.regex')->translate();
        }
    }
}
