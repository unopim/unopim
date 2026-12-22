<?php

namespace Webkul\AdminApi\Http\Requests\Catalog;

use Webkul\AdminApi\Http\Requests\ApiFormRequest;
use Webkul\Attribute\Rules\AttributeTypes;
use Webkul\Attribute\Rules\ConfinedSwatchPath;
use Webkul\Attribute\Rules\NotSupportedAttributes;
use Webkul\Attribute\Rules\SwatchTypes;
use Webkul\Attribute\Rules\ValidationTypes;
use Webkul\Core\Rules\Code;
use Webkul\Core\Rules\ValidRegexPattern;
use Webkul\Core\Rules\WithoutUploadedFiles;

class StoreAttributeRequest extends ApiFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $rules = [
            'type' => [
                'required',
                new AttributeTypes,
            ],
            'code' => [
                'required',
                sprintf('unique:%s,code', 'attributes'),
                new Code,
                new NotSupportedAttributes,
            ],
            'swatch_type' => [
                'nullable',
                new SwatchTypes,
            ],
            'options.*.swatch_value' => [
                new WithoutUploadedFiles,
                new ConfinedSwatchPath(null, is_string($this->input('swatch_type')) ? $this->input('swatch_type') : ''),
            ],
        ];

        if ($this->input('validation')) {
            $rules['validation'] = [new ValidationTypes];
        }

        if ($this->input('validation') === 'regex') {
            $rules['regex_pattern'] = ['nullable', 'string', new ValidRegexPattern];
        }

        return $rules;
    }
}
