<?php

namespace Webkul\Admin\Sso;

use Closure;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Webkul\Core\Contracts\Validator\ConfigValidator;
use Webkul\User\Repositories\RoleRepository;

class OidcSettingsValidator implements ConfigValidator
{
    protected const ROLE_MAP = 'general.oidc_sso.settings.role_map';

    protected const DEFAULT_ROLE = 'general.oidc_sso.settings.default_role';

    public function __construct(protected RoleRepository $roleRepository) {}

    /**
     * Reject a role map that is not a JSON object of group names to role names,
     * and role names that do not exist, so a typo surfaces on save instead of
     * as every SSO sign-in being refused.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $data, array $options = []): array
    {
        $validator = Validator::make($data, [
            self::ROLE_MAP     => ['nullable', 'string', $this->roleMapRule()],
            self::DEFAULT_ROLE => ['nullable', 'string', $this->roleExistsRule()],
        ], [], [
            self::ROLE_MAP     => trans('admin::app.configuration.index.general.oidc-sso.settings.role-map'),
            self::DEFAULT_ROLE => trans('admin::app.configuration.index.general.oidc-sso.settings.default-role'),
        ]);

        throw_if($validator->fails(), ValidationException::class, $validator);

        return $validator->validated();
    }

    /**
     * The map must decode to a JSON object whose keys and values are non-empty
     * strings, and every value must name an existing role.
     */
    protected function roleMapRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (trim((string) $value) === '') {
                return;
            }

            $map = json_decode((string) $value, true);

            if (! is_array($map) || $map === [] || array_is_list($map)) {
                $fail('validation.json')->translate();

                return;
            }

            foreach ($map as $group => $role) {
                if (! is_string($role) || trim($role) === '' || trim((string) $group) === '') {
                    $fail('validation.json')->translate();

                    return;
                }

                if (! $this->roleExists($role)) {
                    $fail('validation.exists')->translate(['attribute' => $role]);
                }
            }
        };
    }

    /**
     * The value, when given, must name an existing role.
     */
    protected function roleExistsRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (trim((string) $value) !== '' && ! $this->roleExists((string) $value)) {
                $fail('validation.exists')->translate();
            }
        };
    }

    /**
     * Whether a role with exactly this name exists.
     */
    protected function roleExists(string $name): bool
    {
        return $this->roleRepository->findOneByField('name', trim($name)) !== null;
    }
}
