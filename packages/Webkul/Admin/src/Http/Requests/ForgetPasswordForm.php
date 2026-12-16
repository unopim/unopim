<?php

namespace Webkul\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ForgetPasswordForm extends FormRequest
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
            'email' => 'required|email',
        ];
    }
}
