<?php

namespace Webkul\Publication\Validators;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Webkul\Core\Contracts\Validator\ConfigValidator;

class PublicationSettingsValidator implements ConfigValidator
{
    private const BASE_URL_CODE = 'general.publication.settings.base_url';

    /**
     * The form rule for the publication base URL, shared with the carrier issuance check.
     *
     * @return list<string>
     */
    public static function baseUrlRules(): array
    {
        return ['nullable', 'string', 'url:http,https', 'regex:/\A[^?#\s<>"\'`{}\\\\]*\z/'];
    }

    /**
     * Whether a stored base URL passes the same rule the settings form enforces.
     */
    public static function isValidBaseUrl(?string $baseUrl): bool
    {
        return Validator::make(['base_url' => $baseUrl], ['base_url' => self::baseUrlRules()])->passes();
    }

    /**
     * Validate the posted publication settings server-side. Neither save route runs the per-field `validation`
     * string, and the base URL is printed into issued QR codes and shown in the admin, so it must be an http(s)
     * URL without markup characters, query strings or fragments (blank falls back to `app.url`).
     *
     * The value checked is the one the save path stores: both routes flatten the request with `Arr::dot()` and
     * let a later key win, so a literal dotted key beside the nested one would otherwise replace the validated
     * value. An array posted under the code is refused outright.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $data, array $options = []): array
    {
        $flat = Arr::dot(Arr::except($data, ['_token', 'admin_locale']));

        $nested = collect(array_keys($flat))->contains(fn (string $code): bool => str_starts_with($code, self::BASE_URL_CODE.'.'));

        $validator = Validator::make(['base_url' => $nested ? [] : ($flat[self::BASE_URL_CODE] ?? null)], [
            'base_url' => self::baseUrlRules(),
        ], [], [
            'base_url' => trans('publication::app.configuration.publication.settings.base-url'),
        ]);

        if ($validator->fails()) {
            throw ValidationException::withMessages([self::BASE_URL_CODE => $validator->errors()->get('base_url')]);
        }

        return $data;
    }
}
