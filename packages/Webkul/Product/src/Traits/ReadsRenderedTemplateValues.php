<?php

namespace Webkul\Product\Traits;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Webkul\Core\Repositories\ChannelRepository;
use Webkul\Core\Repositories\LocaleRepository;

trait ReadsRenderedTemplateValues
{
    /**
     * Left join once the rendered template values the products show in the channel and locale, returning whether they can be read.
     */
    protected function joinRenderedTemplateValues(Builder $queryBuilder, ?string $channelCode, ?string $localeCode): bool
    {
        if (config('elasticsearch.enabled')) {
            return false;
        }

        $isJoined = collect($queryBuilder->joins ?? [])->contains(
            fn (JoinClause $join): bool => is_string($join->table) && str_ends_with($join->table, ' as rendered_values'),
        );

        if ($isJoined) {
            return true;
        }

        $channelId = $channelCode ? app(ChannelRepository::class)->findOneByField('code', $channelCode)?->id : null;

        $localeId = $localeCode ? app(LocaleRepository::class)->findOneByField('code', $localeCode)?->id : null;

        if (! $channelId || ! $localeId) {
            return false;
        }

        $queryBuilder->leftJoin('product_rendered_values as rendered_values', fn (JoinClause $join): JoinClause => $join
            ->on('rendered_values.product_id', '=', 'products.id')
            ->where('rendered_values.channel_id', '=', $channelId)
            ->where('rendered_values.locale_id', '=', $localeId));

        return true;
    }

    /**
     * Build the SQL expression of the rendered template value at the attribute path.
     */
    protected function renderedTemplateValueExpression(array $attributePath): string
    {
        return DB::rawQueryGrammar()->jsonExtract(DB::getTablePrefix().'rendered_values.values', ...$attributePath);
    }
}
