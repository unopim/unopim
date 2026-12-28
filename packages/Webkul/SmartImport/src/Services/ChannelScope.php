<?php

namespace Webkul\SmartImport\Services;

use Illuminate\Support\Facades\Event;
use Webkul\Core\Contracts\Channel;
use Webkul\Core\Repositories\ChannelRepository;
use Webkul\Core\Repositories\CurrencyRepository;
use Webkul\Core\Repositories\LocaleRepository;
use Webkul\Product\Repositories\ProductRepository;
use Webkul\SmartImport\Catalog\Catalog;

/**
 * Lets a channel take the locale or currency a file is written in.
 */
class ChannelScope
{
    public const array KINDS = ['locale', 'currency'];

    /**
     * Resolve channel membership and check whether existing products permit a currency replacement.
     */
    public function __construct(
        protected ChannelRepository $channels,
        protected LocaleRepository $locales,
        protected CurrencyRepository $currencies,
        protected ProductRepository $products,
        protected Catalog $catalog,
    ) {}

    /**
     * Whether the signed-in admin may add locales and currencies to a channel.
     */
    public static function isAllowed(): bool
    {
        return bouncer()->hasPermission('settings.channels.edit');
    }

    /**
     * Whether a currency may replace the channel's others: a catalog without products has no prices to keep, and the importer wants a price in every currency.
     */
    public function replacesCurrency(): bool
    {
        return ! $this->products->getModel()->newQuery()->exists();
    }

    /**
     * Locale or currency the file was found to be in that a channel does not have yet:
     * the currency of the column names first, else one the amounts in the cells state.
     *
     * @param  array{currency?: string, stated?: list<string>, locale?: string}  $detected
     * @return array{currency?: string, locale?: string}
     */
    public function missing(array $detected, string $channel): array
    {
        $scope = $this->catalog->channels()[$channel] ?? ['locales' => [], 'currencies' => []];
        $currencies = array_filter([$detected['currency'] ?? null, ...$detected['stated'] ?? []]);

        $missing = array_filter([
            'locale'   => isset($detected['locale']) && ! in_array($detected['locale'], $scope['locales'], true) ? $detected['locale'] : null,
            'currency' => array_find($currencies, fn (string $code): bool => ! in_array($code, $scope['currencies'], true)),
        ]);

        return array_filter($missing, fn (string $code, string $kind): bool => ($kind === 'locale' ? $this->locales : $this->currencies)
            ->getModel()->newQuery()->where('code', $code)->exists(), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Add a locale or currency to the channel. A currency takes the place of the others only when asked to and no product exists.
     */
    public function add(string $channelCode, string $kind, string $code, bool $replace = false): void
    {
        $channel = $this->channels->findOneByField('code', $channelCode);
        $id = ($kind === 'locale' ? $this->locales : $this->currencies)->findOneByField('code', $code)->id;

        Event::dispatch('core.channel.update.before', $channel->id);

        $updated = $channel->getConnection()->transaction(function () use ($channel, $id, $kind, $replace): Channel {
            $locked = $channel->newQuery()->lockForUpdate()->findOrFail($channel->id);
            $locales = $locked->locales()->pluck('locales.id')->all();
            $currencies = $locked->currencies()->pluck('currencies.id')->all();

            if ($kind === 'locale') {
                $locales[] = $id;
            } else {
                $currencies = $replace && $this->replacesCurrency() ? [$id] : [...$currencies, $id];
            }

            return $this->channels->update([
                'locales'    => array_values(array_unique($locales)),
                'currencies' => array_values(array_unique($currencies)),
            ], $locked->id);
        });

        Event::dispatch('core.channel.update.after', $updated);

        $this->catalog->forget();
    }
}
