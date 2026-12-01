<?php

namespace Webkul\Completeness\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Webkul\Completeness\Rules\AttributeInFamily;

/**
 * Validates the single-attribute completeness update, including that the attribute belongs to the family.
 */
class UpdateCompletenessRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'familyId'             => ['required', 'integer', 'exists:attribute_families,id'],
            'attributeId'          => ['required', 'integer', new AttributeInFamily($this->integer('familyId'))],
            'channel_requirements' => ['nullable', 'string'],
        ];
    }
}
