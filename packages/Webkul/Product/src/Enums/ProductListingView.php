<?php

namespace Webkul\Product\Enums;

enum ProductListingView: string
{
    case TopLevel = 'top_level';

    case Sellable = 'sellable';

    /**
     * Translated label shown in the product grid's "Show" filter.
     */
    public function label(): string
    {
        return match ($this) {
            self::TopLevel => trans('product::app.listing-view.top-level'),
            self::Sellable => trans('product::app.listing-view.sellable'),
        };
    }

    /**
     * One-line explanation shown under the label.
     */
    public function hint(): string
    {
        return match ($this) {
            self::TopLevel => trans('product::app.listing-view.top-level-hint'),
            self::Sellable => trans('product::app.listing-view.sellable-hint'),
        };
    }

    /**
     * Options for the grid's view switch, led by the unfiltered "everything" view.
     *
     * @return array<int, array{value: string, label: string, hint: string, badge?: string}>
     */
    public static function options(): array
    {
        return [
            [
                'value' => '',
                'label' => trans('product::app.listing-view.all'),
                'hint'  => trans('product::app.listing-view.all-hint'),
                'badge' => trans('product::app.listing-view.default'),
            ],
            ...array_map(
                fn (self $view): array => ['value' => $view->value, 'label' => $view->label(), 'hint' => $view->hint()],
                self::cases(),
            ),
        ];
    }

    /**
     * Resolve the known views from raw filter values, dropping anything unrecognised.
     *
     * @return array<int, self>
     */
    public static function fromValues(mixed $values): array
    {
        return collect((array) $values)
            ->filter(fn (mixed $value): bool => is_string($value))
            ->map(fn (string $value): ?self => self::tryFrom($value))
            ->filter()
            ->unique(fn (self $view): string => $view->value)
            ->values()
            ->all();
    }
}
