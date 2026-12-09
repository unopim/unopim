<?php

namespace Webkul\Core;

use Illuminate\Support\Facades\Request;

class Tree
{
    /**
     * Contains tree item
     *
     * @var array<int|string, mixed>
     */
    public array $items = [];

    /**
     * Contains acl roles
     *
     * @var array
     */
    public $roles = [];

    public array $alternateRoles = [];

    /**
     * Keys of ACL items flagged `hidden`, which no role form offers.
     *
     * @var list<string>
     */
    public array $hiddenKeys = [];

    /**
     * Contains current item route
     *
     * @var string
     */
    public $current;

    /**
     * Contains current item key
     *
     * @var string
     */
    public $currentKey;

    /**
     * Create a new instance.
     */
    public function __construct()
    {
        $this->current = Request::url();
    }

    /**
     * Shortcut method for create a Config with a callback.
     * This will allow you to do things like fire an event on creation.
     *
     * @param  callable|null  $callback  Callback to use after the Config creation
     */
    public static function create($callback = null): self
    {
        $tree = new Tree;

        if ($callback) {
            $callback($tree);
        }

        return $tree;
    }

    /**
     * Add a Config item to the item stack.
     *
     * An ACL item flagged `hidden` still guards its routes, but is not offered as an assignable
     * permission checkbox, so no role form can grant it. Custom roles that stored the key before it
     * was hidden keep it and keep passing its routes.
     *
     * @param  array<string, mixed>  $item
     */
    public function add(array $item, string $type = ''): void
    {
        $item['children'] = [];

        if ($type == 'menu') {
            $item['url'] = route($item['route'], $item['params'] ?? []);

            if ($this->isCurrentUrl($item['url'])) {
                $this->currentKey = $item['key'];
            }
        } elseif ($type == 'acl') {
            $item['name'] = trans($item['name']);

            /**
             * A routeless acl entry registers only as an assignable permission
             * checkbox; enforcement happens in-controller (e.g. per-section
             * System Settings rows that all share one generic editor route).
             */
            if (! empty($item['route'])) {
                $this->roles[$item['route']] = $item['key'];
            }

            foreach ($item['also_authorizes'] ?? [] as $route) {
                $this->alternateRoles[$route][] = $item['key'];
            }

            if (! empty($item['hidden'])) {
                $this->hiddenKeys[] = $item['key'];

                return;
            }
        }

        $children = str_replace('.', '.children.', $item['key']);

        core()->array_set($this->items, $children, $item);
    }

    /**
     * Method to find the active links
     *
     * @param  array<string, mixed>  $item
     */
    public function getActive(array $item): ?bool
    {
        if (
            $this->isCurrentUrl($item['url'])
            || $this->isCurrentKeyDescendant($item['key'])
        ) {
            return true;
        }

        return null;
    }

    /**
     * Whether the given menu url matches the current request url, respecting
     * path-segment boundaries so a shorter url (e.g. `configuration/system`)
     * does not match a sibling that merely shares its prefix
     * (e.g. `configuration/system-information`).
     *
     * Only paths are compared: behind a proxy or tunnel the request host and
     * scheme differ from APP_URL, which `route()` is pinned to.
     */
    private function isCurrentUrl(string $url): bool
    {
        $current = $this->pathOf($this->current);
        $url = $this->pathOf($url);

        return $current === $url || str_starts_with($current, $url.'/');
    }

    private function pathOf(string $url): string
    {
        return rtrim((string) parse_url($url, PHP_URL_PATH), '/');
    }

    /**
     * Whether the current active key is the given key or one of its
     * descendants, matching on the dotted key hierarchy boundary so a key is
     * not treated as an ancestor of a sibling sharing its prefix.
     */
    private function isCurrentKeyDescendant(string $key): bool
    {
        return $this->currentKey === $key || str_starts_with((string) $this->currentKey, $key.'.');
    }

    /**
     * Build the active menu trail from the top level down to the deepest active
     * item, following the active branch at each level. Used to render breadcrumbs
     * for the current page.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getActiveTrail(): array
    {
        $trail = [];

        $nodes = $this->items;

        while (! empty($nodes)) {
            $activeItem = collect($nodes)->first(fn (array $item): bool => (bool) $this->getActive($item));

            if (! $activeItem) {
                break;
            }

            $trail[] = $activeItem;

            $nodes = $activeItem['children'] ?? [];
        }

        return $trail;
    }

    /**
     * Remove unauthorized urls.
     */
    public function removeUnauthorizedUrls(): array
    {
        return collect($this->items)->map(function (array $item): array {
            $this->removeChildrenUnauthorizedUrls($item);

            return $item;
        })->toArray();
    }

    /**
     * Remove all children unauthorized urls. This will handle all levels.
     *
     * @param  array<string, mixed>  $item
     */
    private function removeChildrenUnauthorizedUrls(array &$item): void
    {
        if (! empty($item['children'])) {
            $firstChildrenItem = collect($item['children'])->first();

            $item['route'] = $firstChildrenItem['route'];

            $item['url'] = route($firstChildrenItem['route'], $firstChildrenItem['params'] ?? []);

            $this->removeChildrenUnauthorizedUrls($firstChildrenItem);
        }
    }
}
