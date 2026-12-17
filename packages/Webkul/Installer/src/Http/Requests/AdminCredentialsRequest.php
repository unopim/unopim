<?php

namespace Webkul\Installer\Http\Requests;

use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Webkul\Core\Rules\AlphaNumericSpace;
use Webkul\Core\Rules\PasswordWithoutSurroundingWhitespace;

/**
 * Shared rules for the administrator name, email and password collected by the
 * installer wizard and the CLI installer, so every entry point mints an admin
 * account the admin user form would also accept.
 *
 * The password must not open or close with whitespace: every other password
 * entry point applies the same rule, and the login page strips a leading space
 * on the assumption that no stored password starts with one. It is also capped
 * at 72 bytes, the point where bcrypt silently truncates its input.
 */
abstract class AdminCredentialsRequest extends FormRequest
{
    /**
     * Fewest characters a name may have.
     */
    public const int NAME_MIN_LENGTH = 2;

    /**
     * Most characters a name may have.
     */
    public const int NAME_MAX_LENGTH = 60;

    /**
     * Maximum password length in bytes accepted by bcrypt.
     */
    public const PASSWORD_MAX_BYTES = 72;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Rules for the administrator name.
     *
     * @return array<int, mixed>
     */
    public static function nameRules(): array
    {
        return ['bail', 'required', 'string', 'min:'.self::NAME_MIN_LENGTH, 'max:'.self::NAME_MAX_LENGTH, new AlphaNumericSpace];
    }

    /**
     * Rules for the administrator email.
     *
     * @return array<int, mixed>
     */
    public static function emailRules(): array
    {
        return ['required', 'string', 'email:rfc,filter', 'max:191'];
    }

    /**
     * Minimum administrator password length, falling back to 8.
     */
    public static function passwordMin(): int
    {
        return (int) config('admin.auth.password_min', 8) ?: 8;
    }

    /**
     * Rules for the administrator password.
     *
     * @return array<int, mixed>
     */
    public static function passwordRules(): array
    {
        $passwordMin = static::passwordMin();

        return [
            'required',
            'string',
            'min:'.$passwordMin,
            function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && strlen($value) > self::PASSWORD_MAX_BYTES) {
                    $fail('installer::app.installer.index.create-administrator.password-max-bytes')->translate(['max' => self::PASSWORD_MAX_BYTES]);
                }
            },
            new PasswordWithoutSurroundingWhitespace,
        ];
    }

    /**
     * Name, email and password rules keyed under the given payload prefix.
     *
     * @param  string  $prefix  Payload key prefix, e.g. 'admin.' for nested payloads.
     * @return array<string, array<int, mixed>>
     */
    protected function credentialRules(string $prefix = ''): array
    {
        return [
            $prefix.'admin'    => static::nameRules(),
            $prefix.'email'    => static::emailRules(),
            $prefix.'password' => static::passwordRules(),
        ];
    }

    /**
     * Attribute labels shown in the validation messages.
     *
     * @return array<string, string>
     */
    protected function credentialAttributes(string $prefix = ''): array
    {
        $label = fn (string $key): string => trans('installer::app.installer.index.create-administrator.'.$key);

        return [
            $prefix.'admin'    => $label('admin'),
            $prefix.'email'    => $label('email'),
            $prefix.'password' => $label('password'),
        ];
    }

    /**
     * Answer in the JSON shape the installer wizard reads.
     */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(new JsonResponse([
            'error'  => $validator->errors()->first(),
            'errors' => $validator->errors()->toArray(),
        ], 422));
    }
}
