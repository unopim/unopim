<?php

namespace Webkul\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Webkul\Attribute\Rules\SwatchTypes;
use Webkul\Attribute\Rules\ValidationTypes;
use Webkul\Attribute\Support\AttributeValidationRules;
use Webkul\Core\Rules\Code;

/**
 * Validates the admin attribute edit form.
 *
 * Rules a package contributes arrive through {@see AttributeValidationRules},
 * which the REST update endpoint runs as well. Listeners are given the id of
 * the attribute being saved, because the type is immutable after creation and
 * only the stored row can say what it is.
 */
class AttributeUpdateForm extends FormRequest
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
        $id = $this->attributeId();

        return AttributeValidationRules::extend([
            'code'        => ['required', 'unique:attributes,code,'.$id, new Code],
            'type'        => 'required',
            'swatch_type' => [
                'required_if:type,select,multiselect',
                'prohibited_unless:type,select,multiselect',
                new SwatchTypes,
            ],
            'validation'  => ['nullable', Rule::in([...ValidationTypes::VALIDATION_TYPES, 'none'])],
        ], $this->all(), $id);
    }

    /**
     * Get the id of the attribute being updated, if the route carries one.
     */
    protected function attributeId(): ?int
    {
        $id = $this->route('id');

        return is_numeric($id) ? (int) $id : null;
    }
}
