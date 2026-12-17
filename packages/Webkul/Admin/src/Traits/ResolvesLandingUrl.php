<?php

namespace Webkul\Admin\Traits;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Webkul\Core\Platform\ModuleGate;

trait ResolvesLandingUrl
{
    /**
     * Resolve the landing URL for the authenticated admin: the first menu item,
     * top level first and then by sort, whose page the user may open.
     *
     * A menu item's own key is not enough: the destination route is gated by its
     * own ACL key (menu key "settings" routes to admin.settings.locales.index,
     * gated by "settings.locales"), so both are checked. Routes a redirect cannot
     * open (non-GET or with required parameters) are skipped. The acl config is
     * only a last resort and limited to "*.index" routes, because it also lists
     * ajax endpoints that are not pages. Entries of a
     * switched-off module are skipped. Falls back to logging the
     * user out when no page is reachable.
     */
    protected function firstAllowedUrl(): string
    {
        $items = array_filter(config('menu.admin') ?? [], fn (array $item): bool => ! empty($item['key']));

        usort($items, fn (array $a, array $b): int => [substr_count($a['key'], '.'), $a['sort'] ?? 0] <=> [substr_count($b['key'], '.'), $b['sort'] ?? 0]);

        $gate = resolve(ModuleGate::class);

        foreach ($items as $item) {
            if ($this->canLandOn($item, $gate)) {
                return route($item['route']);
            }
        }

        foreach (config('acl') ?? [] as $aclItem) {
            if (str_ends_with($aclItem['route'] ?? '', '.index') && $this->canLandOn($aclItem, $gate)) {
                return route($aclItem['route']);
            }
        }

        auth()->guard('admin')->logout();

        session()->flash('error', trans('admin::app.errors.403.message'));

        return route('admin.session.create');
    }

    /**
     * Determine whether the user may be sent to the item's route: it must be
     * reachable by a redirect and both the item's ACL key and the route's own
     * permission (or an `also_authorizes` alternate) must be granted.
     *
     * @param  array{key?: string, route?: string}  $item
     */
    protected function canLandOn(array $item, ModuleGate $gate): bool
    {
        if (empty($item['key']) || empty($item['route']) || ! $this->isLandableRoute($item['route'])) {
            return false;
        }

        if (! $gate->allowsKey($item['key']) || ! $gate->allowsRoute($item['route'])) {
            return false;
        }

        return bouncer()->hasPermission($item['key'])
            && bouncer()->canAccessRoute($item['route']);
    }

    /**
     * Determine whether the named route can be opened by a redirect: a GET
     * route with no required parameter in its URI or domain.
     */
    protected function isLandableRoute(string $name): bool
    {
        $route = Route::getRoutes()->getByName($name);

        return $route !== null
            && in_array('GET', $route->methods(), true)
            && preg_match('/\{\w+\}/', ($route->getDomain() ?? '').'/'.$route->uri()) === 0;
    }

    /**
     * Consume the remembered page and return it when safe, else the landing URL.
     */
    protected function intendedOrLandingUrl(): string
    {
        return $this->safeIntendedUrl(session()->pull('url.intended')) ?? $this->firstAllowedUrl();
    }

    /**
     * Return the URL when it is safe to send a freshly signed-in admin to it:
     * same scheme, host and port as the current request, no credentials, and
     * resolving to a GET route behind the admin middleware. Otherwise null.
     */
    protected function safeIntendedUrl(mixed $url): ?string
    {
        if (! is_string($url) || $url === '') {
            return null;
        }

        $target = parse_url($url);
        $app = parse_url(request()->getSchemeAndHttpHost());

        if (
            ! is_array($target)
            || ! is_array($app)
            || isset($target['user'])
            || isset($target['pass'])
            || $this->originOf($target) !== $this->originOf($app)
        ) {
            return null;
        }

        $basePath = rtrim((string) parse_url((string) config('app.url'), PHP_URL_PATH), '/');
        $path = $target['path'] ?? '/';

        if ($basePath !== '') {
            if (! str_starts_with($path, $basePath.'/')) {
                return null;
            }

            $path = substr($path, strlen($basePath));
        }

        try {
            $route = Route::getRoutes()->match(Request::create($path, 'GET'));
        } catch (HttpExceptionInterface) {
            return null;
        }

        $name = $route->getName();

        if (! $name || ! in_array('admin', $route->gatherMiddleware(), true) || ! resolve(ModuleGate::class)->allowsRoute($name)) {
            return null;
        }

        if (auth()->guard('admin')->check() && ! bouncer()->canAccessRoute($name)) {
            return null;
        }

        return $url;
    }

    /**
     * Build a comparable scheme://host:port origin, filling in the default port.
     *
     * @param  array{scheme?: string, host?: string, port?: int}  $parts
     */
    private function originOf(array $parts): string
    {
        $scheme = strtolower($parts['scheme'] ?? '');

        $port = $parts['port'] ?? match ($scheme) {
            'https' => 443,
            'http'  => 80,
            default => 0,
        };

        return $scheme.'://'.strtolower($parts['host'] ?? '').':'.$port;
    }
}
