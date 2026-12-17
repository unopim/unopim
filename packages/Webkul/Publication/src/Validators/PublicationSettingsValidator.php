<?php

namespace Webkul\Publication\Validators;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Webkul\Core\Contracts\Validator\ConfigValidator;

class PublicationSettingsValidator implements ConfigValidator
{
    private const BASE_URL_CODE = 'general.publication.settings.base_url';

    /**
     * Validate the posted publication settings server-side. The system settings hub saves straight from the
     * request, so the per-field `validation` string never runs there. The base URL is printed into issued
     * QR codes and shown in the admin, so only an http(s) URL is accepted (blank falls back to `app.url`).
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $data, array $options = []): array
    {
        $validator = Validator::make($data, [
            self::BASE_URL_CODE => ['nullable', 'url:http,https'],
        ], [], [
            self::BASE_URL_CODE => trans('publication::app.configuration.publication.settings.base-url'),
        ]);

        throw_if($validator->fails(), ValidationException::class, $validator);

        return $validator->validated();
    }
}
