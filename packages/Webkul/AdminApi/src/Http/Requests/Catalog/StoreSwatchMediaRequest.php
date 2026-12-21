<?php

namespace Webkul\AdminApi\Http\Requests\Catalog;

use Webkul\Core\Rules\FileMimeExtensionMatch;

class StoreSwatchMediaRequest extends SwatchMediaRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'file' => [
                'required',
                'file',
                'mimes:jpeg,png,jpg,webp,svg',
                'max:2048',
                new FileMimeExtensionMatch,
            ],
        ];
    }
}
