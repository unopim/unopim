<?php

namespace Webkul\Admin\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Webkul\Admin\Console\Commands\RefreshDashboardCacheCommand;
use Webkul\Admin\Fields\FieldConfig;
use Webkul\Admin\Observers\CategoryObserver;
use Webkul\Admin\Observers\ConfigurationObserver;
use Webkul\Admin\Observers\ProductObserver;
use Webkul\Admin\Sso\SsoManager;
use Webkul\Attribute\Models\AttributeFamilyProxy;
use Webkul\Attribute\Models\AttributeGroupProxy;
use Webkul\Attribute\Models\AttributeProxy;
use Webkul\Category\Models\CategoryProxy;
use Webkul\Core\Helpers\MediaMimeTypes;
use Webkul\Core\Models\ChannelProxy;
use Webkul\Core\Models\CurrencyProxy;
use Webkul\Core\Models\LocaleProxy;
use Webkul\Core\Platform\ModuleGate;
use Webkul\Core\Tree;
use Webkul\Product\Models\ProductProxy;

class AdminServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();

        // Every admin `{id}` is an auto-increment primary key, so constrain it to
        // digits group-wide: a non-numeric id yields a clean 404 instead of a 500
        // from the model lookup. Non-numeric identifiers use `code`/`slug` params.
        Route::middleware('web')
            ->where(['id' => '[0-9]+'])
            ->group(__DIR__.'/../Routes/web.php');

        $this->loadTranslationsFrom(__DIR__.'/../Resources/lang', 'admin');

        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'admin');

        Blade::anonymousComponentPath(__DIR__.'/../Resources/views/components', 'admin');

        $this->composeView();

        $this->registerACL();

        $this->app->register(EventServiceProvider::class);

        ProductProxy::observe(ProductObserver::class);

        CategoryProxy::observe(CategoryObserver::class);

        AttributeProxy::observe(ConfigurationObserver::class);
        AttributeGroupProxy::observe(ConfigurationObserver::class);
        AttributeFamilyProxy::observe(ConfigurationObserver::class);
        LocaleProxy::observe(ConfigurationObserver::class);
        ChannelProxy::observe(ConfigurationObserver::class);
        CurrencyProxy::observe(ConfigurationObserver::class);

        Event::listen('unopim.admin.layout.content.before', function ($viewRenderEventManager) {
            if (auth()->guard('admin')->check()) {
                $viewRenderEventManager->addTemplate('admin::promo.bar');
            }
        });

        if ($this->app->runningInConsole()) {
            $this->commands([
                RefreshDashboardCacheCommand::class,
            ]);
        }
    }

    /**
     * Register services.
     */
    public function register(): void
    {
        $this->registerConfig();

        $this->app->singleton(FieldConfig::class);

        $this->app->scoped(SsoManager::class, fn ($app): SsoManager => new SsoManager($app));

        $this->app->scoped('unopim.admin.menu', fn (): array => $this->buildAdminMenu());
    }

    /**
     * Register package config.
     */
    protected function registerConfig(): void
    {
        $this->mergeConfigFrom(
            dirname(__DIR__).'/Config/history_permissions.php',
            'history.permissions'
        );

        $this->mergeConfigFrom(
            dirname(__DIR__).'/Config/menu.php',
            'menu.admin'
        );

        $this->mergeConfigFrom(
            dirname(__DIR__).'/Config/acl.php',
            'acl'
        );

        $this->mergeConfigFrom(
            dirname(__DIR__).'/Config/system.php',
            'core'
        );

        $this->mergeConfigFrom(
            dirname(__DIR__).'/Config/system_settings.php',
            'system_settings'
        );

        $this->mergeConfigFrom(
            dirname(__DIR__).'/Config/help.php',
            'help'
        );

        $this->mergeConfigFrom(
            dirname(__DIR__).'/Config/product_filter_operators.php',
            'product_filter_operators'
        );

        $this->mergeConfigFrom(
            dirname(__DIR__).'/Config/auth.php',
            'admin.auth'
        );

        $this->mergeConfigFrom(
            dirname(__DIR__).'/Config/sso.php',
            'sso'
        );

        $this->mergeConfigFrom(
            dirname(__DIR__).'/Config/media.php',
            'admin.media'
        );
    }

    /**
     * Bind the data to the views.
     */
    protected function composeView(): void
    {
        view()->composer('admin::components.media.gallery', function (View $view): void {
            $data = $view->getData();
            $extensions = $data['acceptedExtensions'] ?? $data['accepted-extensions'] ?? [];
            $mimeTypes = $data['mimeTypes'] ?? $data['mime-types'] ?? [];

            $view->with('resolvedMimeTypes', (object) array_replace(
                app(MediaMimeTypes::class)->forExtensions($extensions),
                $mimeTypes,
            ));
        });

        view()->composer([
            'admin::components.layouts.header.index',
            'admin::components.layouts.sidebar.index',
            'admin::components.layouts.tabs',
            'admin::components.breadcrumbs',
        ], function ($view) {
            ['tree' => $tree, 'landingUrl' => $landingUrl] = app('unopim.admin.menu');

            $view->with('menu', $tree);
            $view->with('adminLandingUrl', $landingUrl);
        });

        view()->composer([
            'admin::settings.roles.create',
            'admin::settings.roles.edit',
        ], function ($view) {
            $view->with('acl', $this->createACL());
        });
    }

    /**
     * Build the authorized admin sidebar menu once per request. Shared by the
     * header, sidebar, tabs and breadcrumb views via the `unopim.admin.menu`
     * scoped binding instead of rebuilding the tree for each.
     *
     * @return array{tree: Tree, landingUrl: string}
     */
    protected function buildAdminMenu(): array
    {
        $tree = Tree::create();

        $gate = app(ModuleGate::class);

        $items = (array) config('menu.admin');

        $visible = array_filter($items, fn (array $item): bool => $gate->allowsKey($item['key']));

        $allowed = array_filter($visible, fn (array $item): bool => bouncer()->hasPermission($item['key']));

        $allowed = array_map($this->withAccessibleRoute(...), $allowed);

        $deniedByRoute = array_filter($allowed, fn (array $item): bool => $this->isRouteDenied($item, $items));

        $allowed = array_diff_key($allowed, $deniedByRoute);

        $visibleKeys = array_values(array_diff(array_column($visible, 'key'), array_column($deniedByRoute, 'key')));

        $allowedKeys = array_column($allowed, 'key');

        foreach ($allowed as $item) {
            if ($this->lostAllChildren($item['key'], $items, $allowedKeys, $visibleKeys)) {
                continue;
            }

            $tree->add($item, 'menu');
        }

        $tree->items = core()->sortItems($tree->items);
        $tree->items = $tree->removeUnauthorizedUrls();

        if (! $tree->currentKey) {
            $tree->currentKey = $this->resolveActiveMenuKey();
        }

        $landing = collect($tree->items)->first(fn (array $item): bool => ! empty($item['url']));

        return [
            'tree'       => $tree,
            'landingUrl' => $landing['url'] ?? route('admin.session.create'),
        ];
    }

    /**
     * Point an item at the first of its `route` and `alternate_routes` the user may open, so a role
     * holding only a sibling permission (e.g. Passport templates) still reaches the item.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    protected function withAccessibleRoute(array $item): array
    {
        foreach (array_merge([$item['route'] ?? null], $item['alternate_routes'] ?? []) as $route) {
            if ($route && bouncer()->canAccessRoute($route)) {
                $item['route'] = $route;

                break;
            }
        }

        return $item;
    }

    /**
     * Whether the item's page would answer 403 although the user holds the item's own key,
     * because the route is mapped to a narrower permission (e.g. `catalog.passport.view`).
     *
     * Only leaves are checked: a parent takes its URL from its first allowed child, so its own
     * route says nothing about what the user can open. A parent whose children are all denied is
     * dropped by {@see lostAllChildren()}.
     *
     * @param  array<string, mixed>  $item
     * @param  array<int, array<string, mixed>>  $items
     */
    protected function isRouteDenied(array $item, array $items): bool
    {
        $prefix = $item['key'].'.';

        if (array_any($items, fn (array $other): bool => str_starts_with((string) $other['key'], $prefix))) {
            return false;
        }

        return isset($item['route']) && ! bouncer()->canAccessRoute($item['route']);
    }

    /**
     * Whether the module gate removed children of a menu parent and none of its children survived
     * the gate and permissions; such a parent would otherwise stay in the sidebar as an empty heading.
     *
     * A parent the gate took nothing from is kept as before, so permission-only menus are unchanged.
     * Children denied by their route's narrower permission are passed as removed from `$visibleKeys`.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @param  list<string>  $allowedKeys
     * @param  list<string>  $visibleKeys
     */
    protected function lostAllChildren(string $key, array $items, array $allowedKeys, array $visibleKeys): bool
    {
        $prefix = $key.'.';

        $gatedChild = array_any(
            $items,
            fn (array $item): bool => str_starts_with((string) $item['key'], $prefix) && ! in_array($item['key'], $visibleKeys, true),
        );

        return $gatedChild && ! array_any($allowedKeys, fn (string $allowedKey): bool => str_starts_with($allowedKey, $prefix));
    }

    /**
     * Resolve the sidebar menu key for an off-menu route whose URL prefix-matched
     * no menu item (e.g. a detail route `admin.magic_ai.prompt.edit` or a hub page
     * like appearance). First matches the current route name against menu items by
     * route-name ancestry (most specific wins), then falls back to the System
     * Settings hub mapping.
     */
    protected function resolveActiveMenuKey(): ?string
    {
        $currentRoute = Route::currentRouteName();

        if (! $currentRoute) {
            return null;
        }

        $bestKey = null;
        $bestLength = 0;

        foreach (config('menu.admin') as $item) {
            if (empty($item['route']) || empty($item['key'])) {
                continue;
            }

            $routeBase = Str::beforeLast($item['route'], '.');

            if ($currentRoute === $item['route'] || Str::startsWith($currentRoute, $routeBase.'.')) {
                if (strlen($routeBase) > $bestLength) {
                    $bestLength = strlen($routeBase);
                    $bestKey = $item['key'];
                }
            }
        }

        return $bestKey ?? $this->resolveHubMenuKey();
    }

    /**
     * Resolve the sidebar menu key that owns the current System Settings hub
     * route. Returns the parent menu key (the hub row's `acl`) so off-menu hub
     * pages activate their sidebar group, or null when the current route is not
     * a hub page.
     */
    protected function resolveHubMenuKey(): ?string
    {
        $currentRoute = Route::currentRouteName();

        if (! $currentRoute) {
            return null;
        }

        foreach (config('system_settings') as $item) {
            if (empty($item['route']) || empty($item['acl'])) {
                continue;
            }

            $routeBase = Str::beforeLast($item['route'], '.');

            if ($currentRoute === $item['route'] || Str::startsWith($currentRoute, $routeBase.'.')) {
                return $item['acl'];
            }
        }

        return null;
    }

    /**
     * Register ACL to entire application.
     */
    protected function registerACL(): void
    {
        $this->app->singleton('acl', function () {
            return $this->createACL();
        });
    }

    /**
     * Create ACL tree.
     */
    protected function createACL(): Tree
    {
        static $tree;

        if ($tree) {
            return $tree;
        }

        $tree = Tree::create();

        foreach (config('acl') as $item) {
            $tree->add($item, 'acl');
        }

        $tree->items = core()->sortItems($tree->items);

        return $tree;
    }

    /**
     * Configure rate limiters for admin authentication routes.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('admin-login', function (Request $request) {
            $key = strtolower(trim((string) $request->input('email', ''))).'|'.$request->ip();

            // No ->response() override: let the throttle middleware throw a real 429
            // so the Core exception handler renders the branded 429 page (HTML) or a
            // {error, description} 429 payload (JSON) — see LoginThrottleErrorPageTest.
            $maxAttempts = config('admin.auth.login_rate_limit', 5);

            return Limit::perMinute(is_numeric($maxAttempts) ? (int) $maxAttempts : 5)->by($key);
        });

        RateLimiter::for('admin-forgot-password', function (Request $request) {
            $key = strtolower(trim((string) $request->input('email', ''))).'|'.$request->ip();

            return Limit::perMinute(5)->by($key);
        });

        RateLimiter::for('admin-reset-password', function (Request $request) {
            $key = strtolower(trim((string) $request->input('email', ''))).'|'.$request->ip();

            return Limit::perMinute(5)->by($key);
        });

        RateLimiter::for('admin-sudo', function (Request $request) {
            $key = (string) optional($request->user('admin'))->id.'|'.$request->ip();

            return Limit::perMinute(10)->by($key);
        });

        RateLimiter::for('admin-sso', function (Request $request) {
            $sessionId = optional($request->session())->getId() ?: 'guest';
            $key = $sessionId.'|'.$request->ip();

            return Limit::perMinute(20)->by($key);
        });
    }
}
