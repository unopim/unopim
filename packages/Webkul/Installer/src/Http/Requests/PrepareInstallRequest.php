<?php

namespace Webkul\Installer\Http\Requests;

/**
 * Validates the administrator nested under `admin` in the prepare payload.
 */
class PrepareInstallRequest extends AdminCredentialsRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return $this->credentialRules('admin.') + [
            'enable_elasticsearch' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return $this->credentialAttributes('admin.');
    }
}
