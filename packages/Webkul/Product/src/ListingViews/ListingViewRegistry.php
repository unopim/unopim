<?php

namespace Webkul\Product\ListingViews;

use Illuminate\Contracts\Container\Container;
use Webkul\Product\Contracts\ListingView;

/**
 * Resolves the product grid's Display views registered in the `product_listing_views` config.
 */
class ListingViewRegistry
{
    /**
     * @var array<string, ListingView>
     */
    protected array $instances = [];

    /**
     * Create a new listing view registry instance.
     */
    public function __construct(protected Container $app) {}

    /**
     * Get the registered views keyed by code, in config order.
     *
     * @return array<string, ListingView>
     */
    public function all(): array
    {
        $views = [];

        foreach (array_keys(config('product_listing_views', [])) as $code) {
            $views[$code] = $this->get($code);
        }

        return $views;
    }

    /**
     * Get the view registered under the given code, or null when none is.
     */
    public function get(string $code): ?ListingView
    {
        $class = config("product_listing_views.$code");

        if (! is_string($class)) {
            return null;
        }

        return $this->instances[$code] ??= $this->app->make($class);
    }

    /**
     * Resolve the registered views from raw filter values, dropping anything unknown.
     *
     * @return array<string, ListingView>
     */
    public function resolve(mixed $values): array
    {
        $views = [];

        foreach ((array) $values as $code) {
            if (is_string($code) && ($view = $this->get($code)) instanceof ListingView) {
                $views[$code] = $view;
            }
        }

        return $views;
    }

    /**
     * Options for the grid's Display switch, led by the unfiltered default view.
     *
     * @return array<int, array{value: string, label: string, hint: string, badge?: string}>
     */
    public function options(): array
    {
        $options = [[
            'value' => '',
            'label' => trans('product::app.listing-view.all'),
            'hint'  => trans('product::app.listing-view.all-hint'),
            'badge' => trans('product::app.listing-view.default'),
        ]];

        foreach ($this->all() as $code => $view) {
            $options[] = ['value' => $code, 'label' => $view->label(), 'hint' => $view->hint()];
        }

        return $options;
    }
}
