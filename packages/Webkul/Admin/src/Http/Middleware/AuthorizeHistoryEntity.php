<?php

namespace Webkul\Admin\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Webkul\Admin\SystemSettings;
use Webkul\AdminApi\Models\ApikeyProxy;
use Webkul\Core\Models\CoreConfigProxy;
use Webkul\Core\Platform\ModuleGate;
use Webkul\DataTransfer\Models\JobInstancesProxy;
use Webkul\Publication\Models\PublicationProxy;
use Webkul\User\Models\AdminProxy;

class AuthorizeHistoryEntity
{
    public function handle(Request $request, Closure $next): Response
    {
        $entity = $request->route('entity');
        $id = $request->route('id');

        $permissions = match ($entity) {
            'job_instance' => match (JobInstancesProxy::query()->whereKey($id)->value('type')) {
                'import' => ['data_transfer.imports'],
                'export' => ['data_transfer.exports'],
                default  => [],
            },
            'publication' => PublicationProxy::query()->whereKey($id)->value('type') === 'dpp' ? ['catalog.passport.view'] : [],
            'core-config' => $this->configurationPermissions($id),
            default       => (array) (config('history.permissions')[$entity] ?? []),
        };

        abort_if($permissions === [], 403);

        foreach ($permissions as $permission) {
            abort_unless(app(ModuleGate::class)->allowsKey($permission) && bouncer()->hasPermission($permission), 403);
        }

        if ($entity === 'admin') {
            abort_unless(AdminProxy::query()->humans()->whereKey($id)->exists(), 403);
        } elseif ($entity === 'Apikey') {
            abort_unless(ApikeyProxy::query()->whereKey($id)->where('revoked', false)->exists(), 403);
        }

        return $next($request);
    }

    private function configurationPermissions(string $id): array
    {
        $code = CoreConfigProxy::query()->whereKey($id)->value('code');

        return $code === null ? [] : ['configuration', ...app(SystemSettings::class)->aclKeysForConfigCodes([$code])];
    }
}
