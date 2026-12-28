<?php

namespace Webkul\AdminApi\Http\Requests\Catalog;

use Illuminate\Validation\Rule;
use Webkul\AdminApi\Http\Requests\ApiFormRequest;
use Webkul\AdminApi\Http\Requests\Concerns\ValidatesCategoryAdditionalData;

class PartialUpdateCategoryRequest extends ApiFormRequest
{
    use ValidatesCategoryAdditionalData;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            ...$this->additionalDataRules(),
            'parent'          => ['sometimes', 'nullable', 'string', Rule::exists('categories', 'code')],
        ];
    }
}
