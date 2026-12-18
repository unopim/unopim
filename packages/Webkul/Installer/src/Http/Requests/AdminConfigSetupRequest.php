<?php

namespace Webkul\Installer\Http\Requests;

/**
 * Validates the administrator sent at the top level of the admin-config-setup payload.
 */
class AdminConfigSetupRequest extends AdminCredentialsRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return $this->credentialRules();
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return $this->credentialAttributes();
    }
}
