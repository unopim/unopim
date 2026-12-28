<?php

namespace Webkul\Completeness\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Webkul\Attribute\Repositories\AttributeFamilyRepository;

/**
 * Completeness settings are family-scoped, so a setting for an attribute the family does not
 * hold could never be satisfied and would pull every product's score down.
 */
class AttributeInFamily implements ValidationRule
{
    /**
     * Bind the rule to the family whose attributes are allowed.
     */
    public function __construct(
        private readonly int $familyId
    ) {}

    /**
     * Fail when any given attribute id is not assigned to the family; values the integer rule rejects are left to it, and the rest are checked as the integers it accepts.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $ids = array_filter(
            array_map(fn (mixed $id): int|false => filter_var($id, FILTER_VALIDATE_INT), is_array($value) ? $value : [$value]),
            fn (int|false $id): bool => $id !== false,
        );

        $outside = resolve(AttributeFamilyRepository::class)->attributeIdsOutsideFamily($this->familyId, $ids);

        if ($outside !== []) {
            $fail('validation.exists')->translate();
        }
    }
}
