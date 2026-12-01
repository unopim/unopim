<?php

namespace Webkul\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Webkul\Attribute\Rules\NotSupportedAttributes;
use Webkul\Attribute\Rules\SwatchTypes;
use Webkul\Attribute\Rules\ValidationTypes;
use Webkul\Attribute\Support\AttributeValidationRules;
use Webkul\Core\Rules\Code;

/**
 * Validates the admin attribute create form.
 *
 * Rules a package contributes arrive through {@see AttributeValidationRules},
 * which the REST create endpoint runs as well, so a field added by a package is
 * validated the same way however it is submitted.
 */
class AttributeStoreForm extends FormRequest
{
    /**
     * Determine if the request is authorized.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return AttributeValidationRules::extend([
            'code'        => ['required', 'unique:attributes,code', new Code, new NotSupportedAttributes],
            'type'        => 'required',
            'swatch_type' => [
                'required_if:type,select,multiselect',
                'prohibited_unless:type,select,multiselect',
                new SwatchTypes,
            ],
            'validation'  => ['nullable', Rule::in([...ValidationTypes::VALIDATION_TYPES, 'none'])],
        ], $this->all());
    }
}
