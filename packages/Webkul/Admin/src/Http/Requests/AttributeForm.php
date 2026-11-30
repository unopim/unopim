<?php

namespace Webkul\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Webkul\Attribute\Rules\AttributeTypes;
use Webkul\Attribute\Rules\NotSupportedAttributes;
use Webkul\Attribute\Rules\SwatchTypes;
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
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $id = $this->route('id');

        $swatchType = [
            'required_if:type,select,multiselect',
            'prohibited_unless:type,select,multiselect',
            new SwatchTypes,
        ];

        if ($id) {
            return [
                'code'        => ['required', 'unique:attributes,code,'.$id, new Code],
                'type'        => ['required'],
                'swatch_type' => $swatchType,
            ];
        }

        return [
            'code'        => ['required', 'unique:attributes,code', new Code, new NotSupportedAttributes],
            'type'        => ['required', 'string', new AttributeTypes],
            'swatch_type' => $swatchType,
        ];
    }
}
