<?php

namespace Webkul\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Webkul\Core\Rules\PasswordWithoutSurroundingWhitespace;

class ResetPasswordForm extends FormRequest
{
    /**
     * Allow guests to submit the form.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Validate the submitted credentials.
     */
    public function rules(): array
    {
        return [
            'token'    => 'required|string',
            'email'    => 'required|email',
            'password' => ['required', 'string', 'confirmed', 'min:'.config('admin.auth.password_min'), new PasswordWithoutSurroundingWhitespace],
        ];
    }
}
