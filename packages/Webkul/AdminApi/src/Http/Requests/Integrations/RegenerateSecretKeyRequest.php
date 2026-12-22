<?php

namespace Webkul\AdminApi\Http\Requests\Integrations;

use Illuminate\Foundation\Http\FormRequest;
use Webkul\AdminApi\Http\Requests\Integrations\Concerns\RefusesUnheldAccess;
use Webkul\AdminApi\Models\Apikey;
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
     * Issuing credentials hands out the key's access, so the client must belong to an API key the admin can grant.
     */
    protected function passedValidation(): void
    {
        $apiKey = app(ApiKeyRepository::class)->findOneByField('oauth_client_id', $this->validated('oauth_client_id'));

        if (! $apiKey instanceof Apikey) {
            $this->failedAuthorization();
        }

        $this->refuseUnheldAccess($apiKey);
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
