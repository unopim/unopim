<?php

namespace Webkul\AdminApi\Http\Requests\Integrations;

use Illuminate\Foundation\Http\FormRequest;
use Webkul\AdminApi\Http\Requests\Integrations\Concerns\RefusesUnheldAccess;
use Webkul\AdminApi\Repositories\ApiKeyRepository;
use Webkul\AdminApi\Services\ApiKeyAccessGuard;

class UpdateApiKeyRequest extends FormRequest
{
    use RefusesUnheldAccess;

    /**
     * Determine if the user is authorized to make this request.
     *
     * A non full-access admin may only give the key API scopes it holds as admin permissions.
     */
    public function authorize(): bool
    {
        $guard = app(ApiKeyAccessGuard::class);

        $actor = auth()->guard('admin')->user();

        $apiKey = $this->route('id') ? app(ApiKeyRepository::class)->find((int) $this->route('id')) : null;

        return $guard->currentAccessError($actor, $apiKey) === null
            && $guard->grantError(
                $actor,
                $this->input('permission_type'),
                (array) $this->input('permissions', [])
            ) === null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name'            => 'required',
            'permission_type' => 'required|in:all,custom',
            'permissions'     => 'array',
        ];
    }
}
