<?php

namespace Webkul\AdminApi\Http\Requests\Catalog;

use Webkul\AdminApi\Http\Requests\ApiFormRequest;
use Webkul\Attribute\Rules\ValidationTypes;
use Webkul\Core\Rules\ValidRegexPattern;

class UpdateAttributeRequest extends ApiFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $rules = [
            'is_required'      => ['sometimes', 'boolean'],
            'enable_wysiwyg'   => ['sometimes', 'boolean'],
            'enable_templates' => ['sometimes', 'boolean'],
        ];

        if (! empty($this->input('validation'))) {
            $rules['validation'] = [new ValidationTypes];
        }

        if ($this->input('validation') === 'regex') {
            $rules['regex_pattern'] = ['nullable', 'string', new ValidRegexPattern];
        }

        return $rules;
    }
}
