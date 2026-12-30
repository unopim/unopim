<?php

namespace Webkul\Product\Services;

use Webkul\Core\Models\Channel;
use Webkul\Core\Models\Locale;
use Webkul\Core\Repositories\ChannelRepository;
use Webkul\Core\Repositories\LocaleRepository;

/**
 * Resolves the channel/locale scope the completeness property is read in.
 * Bound scoped per request (see `ProductServiceProvider::registerBindings()`)
 * so the product grid and the completeness filter share one resolution.
 */
class ChannelCompletenessColumn
{
    /**
     * Channel/locale pair the memoized scope was resolved for; `false` means
     * nothing has been resolved yet, since any string pair is a valid request.
     */
    protected array|false $resolvedFor = false;

    protected ?array $scope = null;

    public function __construct(
        protected ChannelRepository $channelRepository,
        protected LocaleRepository $localeRepository,
    ) {}

    /**
     * Resolve the channel and locale the completeness score is read in, but only for an explicit, user- or link-driven scope.
     *
     * @return array{channel: Channel, locale: Locale}|null
     */
    public function resolve(): ?array
    {
        if (! request()->boolean('explicit_scope')) {
            return null;
        }

        $channelCode = core()->getRequestedChannelCode(false);

        $requestedFor = [$channelCode, core()->getRequestedLocaleCode('locale', false)];

        if ($this->resolvedFor === $requestedFor) {
            return $this->scope;
        }

        $this->resolvedFor = $requestedFor;

        return $this->scope = $this->resolveScope($channelCode);
    }

    /**
     * Resolve the scope, or null while Elasticsearch is on since it only indexes the average.
     */
    protected function resolveScope(?string $channelCode): ?array
    {
        if (! $channelCode || config('elasticsearch.enabled')) {
            return null;
        }

        $channel = $this->channelRepository->findOneByField('code', $channelCode);

        if (! $channel) {
            return null;
        }

        $localeCode = core()->getRequestedLocaleCodeInRequestedChannel();

        $locale = $localeCode ? $this->localeRepository->findOneByField('code', $localeCode) : null;

        if (! $locale) {
            return null;
        }

        return ['channel' => $channel, 'locale' => $locale];
    }
}
