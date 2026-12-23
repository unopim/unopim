<?php

namespace Webkul\AdminApi\Http\Requests\Integrations;

use Illuminate\Foundation\Http\FormRequest;
use Webkul\AdminApi\Http\Requests\Integrations\Concerns\RefusesUnheldAccess;
use Webkul\AdminApi\Repositories\ApiKeyRepository;

class RegenerateSecretKeyRequest extends FormRequest
{
    use RefusesUnheldAccess;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Issuing credentials hands out the key's access, so the admin must be able to grant it.
     */
    protected function passedValidation(): void
    {
        $this->refuseUnheldAccess(app(ApiKeyRepository::class)->findOneByField('oauth_client_id', $this->validated('oauth_client_id')));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'oauth_client_id' => ['required', 'string', 'exists:oauth_clients,id'],
        ];
    }
}
