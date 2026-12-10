<?php

namespace Webkul\ProductPassport\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Webkul\Publication\Rules\Gs1CheckDigit;

class PublishPassportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return bouncer()->hasPermission('catalog.passport.publish');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'channel_id'   => ['required', 'integer', 'exists:channels,id'],
            'locale_ids'   => ['required', 'array', 'list', 'min:1'],
            'locale_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('channel_locales', 'locale_id')
                    ->where('channel_id', $this->integer('channel_id')),
            ],
            'gtin'         => ['nullable', 'string', new Gs1CheckDigit],
        ];
    }
}
