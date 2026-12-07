<?php

namespace Webkul\Attribute\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Webkul\Core\Helpers\StoredValidationTypes;

class ValidationTypes implements ValidationRule
{
    const VALIDATION_TYPES = StoredValidationTypes::OFFERED;

    /**
     * Run the validation rule.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! in_array($value, self::VALIDATION_TYPES, true)) {
            $fail('core::validation.validation-type')->translate();
        }
    }
}
