<?php

namespace Webkul\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Webkul\Attribute\Models\AttributeProxy;
use Webkul\Attribute\Rules\AttributeTypes;
use Webkul\Attribute\Rules\NotSupportedAttributes;
use Webkul\Attribute\Rules\SwatchTypes;
use Webkul\Attribute\Rules\ValidationTypes;
use Webkul\Core\Rules\Code;

class AttributeForm extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request. An update for an attribute
     * that no longer exists gets no rules, so the controller can answer with not found
     * instead of a validation error.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $id = $this->route('id');

        $validation = ['nullable', Rule::in([...ValidationTypes::VALIDATION_TYPES, 'none'])];

        if ($id) {
            $storedType = AttributeProxy::modelClass()::query()->whereKey($id)->value('type');

            if ($storedType === null) {
                return [];
            }

            return [
                'code'        => ['required', Rule::unique('attributes', 'code')->ignore($id), new Code],
                'type'        => ['required'],
                'swatch_type' => in_array($storedType, ['select', 'multiselect'], true)
                    ? ['nullable', new SwatchTypes]
                    : ['prohibited'],
                'validation'  => $validation,
            ];
        }

        return [
            'code'        => ['required', 'unique:attributes,code', new Code, new NotSupportedAttributes],
            'type'        => ['required', new AttributeTypes],
            'swatch_type' => [
                'required_if:type,select,multiselect',
                'prohibited_unless:type,select,multiselect',
                new SwatchTypes,
            ],
            'validation'  => $validation,
        ];
    }
}
