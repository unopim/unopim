<?php

namespace Webkul\Admin\Helpers;

use DateTimeInterface;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Webkul\Admin\Helpers\Reporting\Attribute;
use Webkul\Admin\Helpers\Reporting\AttributeFamily;
use Webkul\Admin\Helpers\Reporting\AttributeGroup;
use Webkul\Admin\Helpers\Reporting\Category;
use Webkul\Admin\Helpers\Reporting\Channel;
use Webkul\Admin\Helpers\Reporting\Currency;
use Webkul\Admin\Helpers\Reporting\Locale;
use Webkul\Admin\Helpers\Reporting\Product;
use Webkul\Completeness\Services\ScoreThresholds;
use Webkul\Core\Models\Channel as ChannelModel;
use Webkul\Product\Enums\ProductType;

class Dashboard
{
    /**
     * Cache TTL in seconds. Must exceed the runtime of the catalog-wide
     * queries below, or the entry expires before the value arrives and the
     * cache can never warm. Use `unopim:dashboard:refresh` for fresher data.
     */
    protected const CACHE_TTL = 3600;

    /**
     * Cache keys that depend on product data.
     */
    public const PRODUCT_CACHE_KEYS = [
        'dashboard.total_catalogs',
        'dashboard.product_stats',
        'dashboard.needs_attention',
        'dashboard.channel_readiness_by_locale',
    ];

    /**
     * Stat types of the widgets that only render while the PIM module is switched on,
     * mapped to the cache key that holds each one.
     */
    public const PIM_WIDGETS = [
        'total-catalogs'       => 'dashboard.total_catalogs',
        'total-configurations' => 'dashboard.total_configurations',
        'product-stats'        => 'dashboard.product_stats',
        'needs-attention'      => 'dashboard.needs_attention',
        'channel-readiness'    => 'dashboard.channel_readiness_by_locale',
    ];

    /**
     * Create a controller instance.
     *
     * @return void
     */
    public function __construct(
        protected Product $productReporting,
        protected AttributeFamily $attributeFamily,
        protected Attribute $attribute,
        protected AttributeGroup $attributeGroup,
        protected Category $category,
        protected Locale $locale,
        protected Channel $channel,
        protected Currency $currency,
        protected ?ScoreThresholds $scoreThresholds = null,
    ) {
        $this->scoreThresholds ??= app(ScoreThresholds::class);
    }

    /**
     * Invalidate all product-related dashboard cache keys.
     */
    public static function invalidateProductCache(): void
    {
        foreach (self::PRODUCT_CACHE_KEYS as $key) {
            Cache::forget($key);
        }
    }

    /**
     * Invalidate the catalog totals cache (categories + products) so the
     * dashboard reflects a category create/update/delete immediately.
     */
    public static function invalidateCatalogCache(): void
    {
        Cache::forget('dashboard.total_catalogs');
    }

    /**
     * Invalidate the configuration totals cache (attributes, attribute groups,
     * attribute families, locales, channels, currencies) so the dashboard
     * reflects a change to any of those immediately.
     */
    public static function invalidateConfigurationCache(): void
    {
        Cache::forget('dashboard.total_configurations');
    }

    /**
     * Invalidate every dashboard cache entry, for writes that bypass the model
     * observers (imports, bulk edits, completeness recalculation, demo seeding).
     */
    public static function invalidateAllCache(): void
    {
        self::invalidateProductCache();
        self::invalidateConfigurationCache();
    }

    /**
     * This method calculates and returns the total number of various catalog entities.
     *
     * @return array An associative array containing the total count of each catalog entity.
     */
    public function getTotalCatalogs()
    {
        return Cache::remember('dashboard.total_catalogs', self::CACHE_TTL, function () {
            return [
                'totalCategories' => $this->category->getTotalCategories(),
                'totalProducts'   => $this->productReporting->getTotalProducts(),
            ];
        });
    }

    /**
     * This method calculates and returns the total number of various configuration entities.
     *
     * @return array An associative array containing the total count of each configuration entity.
     */
    public function getTotalConfigurations()
    {
        return Cache::remember('dashboard.total_configurations', self::CACHE_TTL, function () {
            return [
                'totalCurrencies'        => $this->currency->getTotalActiveCurrencies(),
                'totalChannels'          => $this->channel->getTotalChannels(),
                'totalLocales'           => $this->locale->getTotalActiveLocales(),
                'totalAttributes'        => $this->attribute->getTotalAttributes(),
                'totalAttributeGroups'   => $this->attributeGroup->getTotalAttributeGroups(),
                'totalAttributeFamilies' => $this->attributeFamily->getTotalFamilies(),
            ];
        });
    }

    /**
     * Get product statistics: type distribution, status breakdown, trends, and insights.
     */
    public function getProductStats()
    {
        return Cache::remember('dashboard.product_stats', self::CACHE_TTL, function () {
            $castType = DB::getDriverName() === 'pgsql' ? 'INTEGER' : 'SIGNED';
            $stats = DB::table('products')
                ->select(
                    'type',
                    DB::raw('COUNT(*) as total'),
                    DB::raw("SUM(CASE WHEN CAST(status AS {$castType}) = 1 THEN 1 ELSE 0 END) as active_count"),
                    DB::raw("SUM(CASE WHEN CAST(status AS {$castType}) = 0 THEN 1 ELSE 0 END) as inactive_count")
                )
                ->groupBy('type')
                ->get();

            $typeDistribution = [];
            $totalActive = 0;
            $totalInactive = 0;

            foreach ($stats as $row) {
                $typeDistribution[$row->type] = (int) $row->total;
                $totalActive += (int) $row->active_count;
                $totalInactive += (int) $row->inactive_count;
            }

            $startDate = now()->subDays(6)->startOfDay();

            $updateTrends = DB::table('products')
                ->select(
                    DB::raw('DATE(updated_at) as date'),
                    DB::raw('COUNT(*) as count')
                )
                ->where('updated_at', '>=', $startDate)
                ->whereColumn('updated_at', '!=', 'created_at')
                ->groupBy(DB::raw('DATE(updated_at)'))
                ->pluck('count', 'date');

            $creationRaw = DB::table('products')
                ->select(DB::raw('DATE(created_at) as date'), DB::raw('COUNT(*) as count'))
                ->where('created_at', '>=', $startDate)
                ->groupBy(DB::raw('DATE(created_at)'))
                ->pluck('count', 'date');

            $created = [];
            $updated = [];

            for ($i = 6; $i >= 0; $i--) {
                $date = now()->subDays($i)->format('Y-m-d');
                $created[$date] = (int) ($creationRaw[$date] ?? 0);
                $updated[$date] = (int) ($updateTrends[$date] ?? 0);
            }

            $newThisWeek = DB::table('products')
                ->where('created_at', '>=', $startDate)
                ->count();

            $withVariants = DB::table('products as parents')
                ->where('parents.type', ProductType::Configurable->value)
                ->whereExists(function ($query) {
                    $query->select(DB::raw(1))
                        ->from('products as variants')
                        ->whereColumn('variants.parent_id', 'parents.id');
                })
                ->count();

            $avgCompleteness = null;

            if (Schema::hasColumn('products', 'avg_completeness_score')) {
                $avgCompleteness = DB::table('products')
                    ->whereNotNull('avg_completeness_score')
                    ->avg('avg_completeness_score');
            }

            $enrichedThisWeek = 0;
            $enrichedLastWeek = 0;

            if (Schema::hasTable('product_completeness')) {
                $weekAgo = now()->subDays(7);

                [$enrichedThisWeek, $enrichedLastWeek] = $this->countEnrichedProducts($weekAgo->copy()->subDays(7), $weekAgo);
            }

            return [
                'typeDistribution'  => $typeDistribution,
                'statusBreakdown'   => [
                    'active'   => $totalActive,
                    'inactive' => $totalInactive,
                ],
                'creationTrend'     => $created,
                'updateTrend'       => $updated,
                'totalProducts'     => $totalActive + $totalInactive,
                'newThisWeek'       => $newThisWeek,
                'withVariants'      => $withVariants,
                'avgCompleteness'   => $avgCompleteness !== null ? round($avgCompleteness) : null,
                'enrichedThisWeek'  => $enrichedThisWeek,
                'enrichedLastWeek'  => $enrichedLastWeek,
            ];
        });
    }

    /**
     * Count products scored 100 in every channel and active channel locale, split by whether
     * their latest score change falls on or after $weekAgo or in the week before it.
     *
     * Rows for a locale the channel no longer scores are left out, since the completeness job never rewrites them.
     *
     * @return array{0: int, 1: int}
     */
    protected function countEnrichedProducts(DateTimeInterface $twoWeeksAgo, DateTimeInterface $weekAgo): array
    {
        $grammar = DB::getQueryGrammar();
        $score = $grammar->wrap('product_completeness.score');
        $updatedAt = $grammar->wrap('product_completeness.updated_at');

        $enriched = DB::table('product_completeness')
            ->join('channel_locales', function (JoinClause $join): void {
                $join->on('channel_locales.channel_id', '=', 'product_completeness.channel_id')
                    ->on('channel_locales.locale_id', '=', 'product_completeness.locale_id');
            })
            ->join('locales', 'locales.id', '=', 'product_completeness.locale_id')
            ->where('locales.status', 1)
            ->groupBy('product_completeness.product_id')
            ->select('product_completeness.product_id')
            ->selectRaw("MAX({$updatedAt}) as last_changed_at")
            ->havingRaw("MIN({$score}) = 100")
            ->havingRaw("MAX({$updatedAt}) >= ?", [$twoWeeksAgo]);

        $counts = DB::query()
            ->fromSub($enriched, 'enriched_products')
            ->selectRaw('SUM(CASE WHEN last_changed_at >= ? THEN 1 ELSE 0 END) as this_week', [$weekAgo])
            ->selectRaw('SUM(CASE WHEN last_changed_at < ? THEN 1 ELSE 0 END) as last_week', [$weekAgo])
            ->first();

        return [(int) ($counts->this_week ?? 0), (int) ($counts->last_week ?? 0)];
    }

    /**
     * Get items that need attention.
     */
    public function getNeedsAttention()
    {
        return Cache::remember('dashboard.needs_attention', self::CACHE_TTL, function () {
            $unenriched = 0;
            $lowCompleteness = 0;

            if (Schema::hasColumn('products', 'avg_completeness_score')) {
                $unenriched = DB::table('products')
                    ->where(function ($q) {
                        $q->whereNull('avg_completeness_score')
                            ->orWhere('avg_completeness_score', 0);
                    })
                    ->count();

                $lowCompleteness = DB::table('products')
                    ->where('avg_completeness_score', '>', 0)
                    ->where('avg_completeness_score', '<', 50)
                    ->count();
            }

            $failedJobs = DB::table('job_track')
                ->where('state', 'failed')
                ->where('created_at', '>=', now()->subDay())
                ->count();

            return [
                'unenriched'      => $unenriched,
                'failedJobs'      => $failedJobs,
                'lowCompleteness' => $lowCompleteness,
            ];
        });
    }

    /**
     * Get channel readiness data, counted in the same locale the drill-down link filters by.
     */
    public function getChannelReadiness(): array
    {
        $readyThreshold = $this->scoreThresholds->greenFrom();

        $readiness = Cache::remember('dashboard.channel_readiness_by_locale', self::CACHE_TTL, function () use ($readyThreshold): array {
            if (! Schema::hasTable('product_completeness')) {
                return [];
            }

            $productIdColumn = DB::getQueryGrammar()->wrap('product_completeness.product_id');
            $scoreColumn = DB::getQueryGrammar()->wrap('product_completeness.score');

            return DB::table('product_completeness')
                ->join('channels', 'channels.id', '=', 'product_completeness.channel_id')
                ->join('locales', 'locales.id', '=', 'product_completeness.locale_id')
                ->select(
                    'channels.code as channel',
                    'locales.code as locale',
                    DB::raw("COUNT(DISTINCT {$productIdColumn}) as total"),
                    DB::raw("COUNT(DISTINCT CASE WHEN {$scoreColumn} >= {$readyThreshold} THEN {$productIdColumn} END) as ready")
                )
                ->groupBy('channels.code', 'locales.code')
                ->get()
                ->all();
        });

        $readiness = $this->channelReadinessInDrilldownLocale($readiness);

        $labelsByCode = $this->channel->getLabelsByCode();

        return array_map(fn (array $row): array => [
            ...$row,
            'label'          => $labelsByCode[$row['channel']] ?? "[{$row['channel']}]",
            'readyThreshold' => $readyThreshold,
        ], $readiness);
    }

    /**
     * Reduce the per channel and locale counts to the one locale each channel's drill-down lands in.
     *
     * Completeness data can lag behind a channel's locale membership (e.g. a
     * locale just added to the channel has no `product_completeness` row
     * yet). Falling back to one of the channel's own other locales, in a
     * stable (alphabetical) order, keeps the channel visible without ever
     * picking a locale the channel doesn't actually carry; the link always
     * uses the locale of the row actually displayed, so the two stay in
     * agreement.
     */
    protected function channelReadinessInDrilldownLocale(array $readiness): array
    {
        $requestedLocaleCode = core()->getRequestedLocaleCode();

        $rowsByChannel = collect($readiness)->groupBy('channel');

        return core()->getAllChannels()->loadMissing('locales')
            ->map(function (ChannelModel $channel) use ($rowsByChannel, $requestedLocaleCode): ?array {
                $channelRows = $rowsByChannel->get($channel->code, collect());

                $localeCode = $channel->locales->contains('code', $requestedLocaleCode)
                    ? $requestedLocaleCode
                    : core()->getLocaleCodeInChannel($channel);

                $row = $channelRows->firstWhere('locale', $localeCode)
                    ?? $channelRows->whereIn('locale', $channel->locales->pluck('code')->all())->sortBy('locale')->first();

                if (! $row) {
                    return null;
                }

                return [
                    'channel'    => $channel->code,
                    'locale'     => $row->locale,
                    'total'      => (int) $row->total,
                    'ready'      => (int) $row->ready,
                    'percentage' => $row->total > 0 ? round(($row->ready / $row->total) * 100) : 0,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Get recent activity from audits table.
     */
    public function getRecentActivity()
    {
        $activities = DB::table('audits')
            ->leftJoin('admins', 'admins.id', '=', 'audits.user_id')
            ->select(
                'audits.id',
                'audits.tags as entity_type',
                'audits.auditable_type',
                'audits.event',
                'admins.name as user_name',
                'audits.updated_at',
                'audits.history_id',
            )
            ->orderByDesc('audits.updated_at')
            ->groupBy('audits.updated_at', 'audits.user_id', 'audits.version_id', 'admins.name', 'audits.id', 'audits.tags', 'audits.auditable_type', 'audits.event', 'audits.history_id')
            ->limit(10)
            ->get()
            ->map(function ($activity) {
                $activity->time_ago = $this->calculateTimeAgo($activity->updated_at);
                $activity->entity_type = $this->resolveEntityType($activity->entity_type, $activity->auditable_type);
                unset($activity->auditable_type);

                return $activity;
            });

        return [
            'activities' => $activities,
        ];
    }

    /**
     * Get recent data transfer job statuses.
     */
    public function getDataTransferStatus()
    {
        $query = DB::table('job_track')
            ->leftJoin('job_instances', 'job_instances.id', '=', 'job_track.job_instances_id')
            ->leftJoin('admins', 'admins.id', '=', 'job_track.user_id')
            ->select(
                'job_track.id',
                'job_track.state',
                'job_instances.code as job_code',
                'job_instances.type',
                'job_instances.entity_type',
                'job_track.processed_rows_count',
                'job_track.invalid_rows_count',
                'job_track.errors_count',
                'job_track.summary',
                'job_track.started_at',
                'job_track.completed_at',
                'job_track.created_at',
                'admins.name as user_name',
            );

        Event::dispatch('admin.dashboard.data_transfer.query.after', $query);

        $recentJobs = (clone $query)
            ->orderByDesc('job_track.created_at')
            ->limit(10)
            ->get()
            ->map(function ($job) {
                $summary = ! empty($job->summary) ? json_decode($job->summary, true) : [];

                $job->processed_rows_count = $summary['processed'] ?? $job->processed_rows_count;
                $job->time_ago = $this->calculateTimeAgo($job->created_at);

                unset($job->summary);

                return $job;
            });

        $jobSummary = $query->reorder()
            ->select('job_track.state', DB::raw('COUNT(*) as count'))
            ->groupBy('job_track.state')
            ->pluck('count', 'state')
            ->toArray();

        return [
            'recentJobs' => $recentJobs,
            'jobSummary' => $jobSummary,
        ];
    }

    /**
     * Resolve the entity type from audit tags or fallback to auditable_type.
     */
    protected function resolveEntityType(?string $tags, ?string $auditableType): ?string
    {
        if (! empty($tags)) {
            return $tags;
        }

        if (empty($auditableType)) {
            return null;
        }

        $classBasename = class_basename($auditableType);

        return strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $classBasename));
    }

    /**
     * Calculate human-readable time ago string.
     */
    protected function calculateTimeAgo($dateTime)
    {
        $time = strtotime($dateTime);
        $current = time();
        $diff = $current - $time;

        $second = 1;
        $minute = 60;
        $hour = 60 * 60;
        $day = 24 * 60 * 60;
        $month = 30 * 24 * 60 * 60;
        $year = 365 * 24 * 60 * 60;

        if ($diff < $minute) {
            return trans('admin::app.dashboard.index.just-now');
        } elseif ($diff < $hour) {
            $ago = round($diff / $minute);

            return $ago.' '.($ago > 1 ? 'minutes' : 'minute').' '.trans('admin::app.dashboard.index.ago');
        } elseif ($diff < $day) {
            $ago = round($diff / $hour);

            return $ago.' '.($ago > 1 ? 'hours' : 'hour').' '.trans('admin::app.dashboard.index.ago');
        } elseif ($diff < $month) {
            $ago = round($diff / $day);

            return $ago.' '.($ago > 1 ? 'days' : 'day').' '.trans('admin::app.dashboard.index.ago');
        } elseif ($diff < $year) {
            $ago = round($diff / $month);

            return $ago.' '.($ago > 1 ? 'months' : 'month').' '.trans('admin::app.dashboard.index.ago');
        } else {
            $ago = round($diff / $year);

            return $ago.' '.($ago > 1 ? 'years' : 'year').' '.trans('admin::app.dashboard.index.ago');
        }
    }
}
