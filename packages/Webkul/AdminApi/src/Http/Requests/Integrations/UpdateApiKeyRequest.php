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

        if ($guard->currentAccessError($actor, $apiKey) !== null) {
            return false;
        }

        $permissions = $this->input('permissions', []);

        if (! is_array($permissions)) {
            return $this->input('permission_type') !== 'all'
                && $guard->grantError($actor, 'custom', []) === null;
        }

        return $guard->grantError(
            $actor,
            $this->input('permission_type'),
            $permissions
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
