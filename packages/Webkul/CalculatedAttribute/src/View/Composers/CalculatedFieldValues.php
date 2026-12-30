<?php

namespace Webkul\CalculatedAttribute\View\Composers;

use Illuminate\View\View;
use Webkul\CalculatedAttribute\Services\CalculatedValueResolver;

/**
 * Puts the computed values in front of the product form's attribute fields.
 *
 * A calculated attribute holds no stored value, so the panel would otherwise
 * render it empty. Composing the view rather than calling a service from Blade
 * keeps the core template free of any reference to this package, and leaves
 * `fieldValues` untouched — the template then falls back to the product's own
 * values — when there is nothing to compute.
 *
 * The panel is included once per attribute group, so the merged values are
 * kept per product, channel and locale and every formula is evaluated once
 * per page. The composer is bound `scoped()`, so the memo ends with the
 * request.
 */
class CalculatedFieldValues
{
    /**
     * Merged values already computed in this request, keyed by product, channel and locale.
     *
     * @var array<string, array<string, mixed>>
     */
    protected array $merged = [];

    /**
     * Create the view composer.
     */
    public function __construct(
        private readonly CalculatedValueResolver $resolver,
    ) {}

    /**
     * Hand the product's stored and calculated values to the attribute panel.
     */
    public function compose(View $view): void
    {
        if (! $this->resolver->hasDerivedValues()) {
            return;
        }

        $data = $view->getData();

        $product = $data['product'] ?? null;

        if (! is_object($product)) {
            return;
        }

        $channel = $data['currentChannel'] ?? core()->getRequestedChannel();
        $locale = $data['currentLocale'] ?? core()->getRequestedLocale();

        $key = implode('|', [spl_object_id($product), $product->id ?? '', $channel?->code, $locale?->code]);

        $view->with('fieldValues', $this->merged[$key] ??= $this->resolver->mergeForProduct(
            $product,
            $channel?->code,
            $locale?->code
        ));
    }
}
