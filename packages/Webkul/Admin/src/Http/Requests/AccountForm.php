<?php

namespace Webkul\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Webkul\Core\Rules\AlphaNumericSpace;
use Webkul\Core\Rules\FileMimeExtensionMatch;
use Webkul\Core\Rules\PasswordWithoutSurroundingWhitespace;

class AccountForm extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $user = auth()->guard('admin')->user();

        $this->merge([
            'timezone'     => $this->input('timezone') ?: core()->resolveTimezone($user?->timezone),
            'ui_locale_id' => $this->input('ui_locale_id') ?: $user?->ui_locale_id,
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * The name uses the same rule as UserForm. It is only checked when the
     * name changes, so an admin whose stored name predates the rule can
     * still save the rest of their profile.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $user = auth()->guard('admin')->user();

        $passwordMin = config('admin.auth.password_min');

        if (! is_numeric($passwordMin)) {
            $passwordMin = 8;
        }

        $imageRules = [
            'nullable',
            'image',
            'mimes:'.implode(',', UserForm::PROFILE_IMAGE_EXTENSIONS),
            'max:2048',
            new FileMimeExtensionMatch,
        ];

        return [
            'name'               => [
                'bail',
                'required',
                'string',
                Rule::when($this->input('name') !== $user?->name, [new AlphaNumericSpace]),
            ],
            'email'              => ['email', Rule::unique('admins', 'email')->ignore($user?->id, 'id')],
            'password'           => ['nullable', 'confirmed', 'min:'.$passwordMin, new PasswordWithoutSurroundingWhitespace],
            'current_password'   => Rule::when(
                $this->filled('password'),
                ['required', 'current_password:admin'],
                ['nullable'],
            ),
            'image'              => $this->file('image') instanceof UploadedFile ? $imageRules : ['nullable'],
            'image.*'            => $imageRules,
            'timezone'           => ['required', 'timezone:all_with_bc'],
            'ui_locale_id'       => 'required',
            'catalog_locale_id'  => 'nullable|integer|exists:locales,id,status,1',
            'default_channel_id' => 'nullable|integer|exists:channels,id',
            'use_gravatar'       => 'boolean',
        ];
    }
}
