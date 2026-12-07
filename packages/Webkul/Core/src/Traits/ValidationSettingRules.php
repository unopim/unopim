<?php

namespace Webkul\Core\Traits;

use Illuminate\Contracts\Validation\ValidationRule;
use Webkul\Core\Helpers\StoredValidationTypes;
use Webkul\Core\Rules\Decimal;
use Webkul\Core\Rules\StoredRegexPattern;

/**
 * Turns a field's `validation` / `regex_pattern` settings into the server-side
 * Laravel rule.
 *
 * Both settings are editable data, so neither may become an arbitrary rule.
 * Only the known validation types map to a rule; any other stored value is
 * ignored instead of being handed to the validator, where something like
 * `exists:admin_users,email` would run a query. The pattern goes to the
 * validator as a rule object rather than a `regex:` string, so it never
 * reaches Laravel's rule-string parser. `numeric` is the legacy spelling of
 * `number` that seeded demo attributes still carry.
 *
 * @property string|null $validation
 * @property string|null $regex_pattern
 */
trait ValidationSettingRules
{
    /**
     * The server-side rule for the configured validation, or null when there
     * is none or the stored type is not one this application offers.
     */
    protected function serverValidationRule(): string|ValidationRule|null
    {
        return match (StoredValidationTypes::canonical($this->validation)) {
            'regex'        => new StoredRegexPattern((string) $this->regex_pattern),
            'number'       => 'numeric',
            'decimal'      => new Decimal,
            'email', 'url' => $this->validation,
            default        => null,
        };
    }

    /**
     * The server-side rule for the configured validation as a list, empty when
     * there is none, so callers can spread it onto their own rules.
     *
     * @return array<int, string|ValidationRule>
     */
    protected function serverValidationRules(): array
    {
        $rule = $this->serverValidationRule();

        return $rule === null ? [] : [$rule];
    }
}
