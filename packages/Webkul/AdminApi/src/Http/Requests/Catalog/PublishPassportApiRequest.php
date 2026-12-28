<?php

namespace Webkul\AdminApi\Http\Requests\Catalog;

use Illuminate\Validation\Rule;
use Webkul\AdminApi\Http\Requests\ApiFormRequest;

class PublishPassportApiRequest extends ApiFormRequest
{
    /**
     * Get the validation rules for an API passport publish, with every locale held by the channel.
     *
     * @return array<string, array<int, mixed>>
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
        ];
    }
}
