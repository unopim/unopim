<?php

namespace Webkul\AiAgent\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Core\Repositories\ChannelRepository;
use Webkul\Notification\Events\NotificationEvent;
use Webkul\Product\Repositories\ProductRepository;
use Webkul\User\Models\Admin;
use Webkul\User\Repositories\AdminRepository;

/**
 * Scans the catalog for products missing a name, description, image or category.
 *
 * Variants are checked with the values they inherit from their parents, every
 * attribute is read in its own scope, and the whole catalog is read in chunks.
 * Scheduled nightly after completeness is recalculated; the result is stored as
 * a quality report and sent as one notification to admins with AI agent access.
 */
#[Description('Scan the catalog for products missing a name, description, image or category')]
#[Signature('ai-agent:quality-monitor
                            {--channel= : Channel to check (default channel when empty)}
                            {--locale= : Locale to check (the channel\'s first locale when empty)}
                            {--sku= : Only check these SKUs, comma-separated}
                            {--details : List the SKUs behind each issue}
                            {--limit=0 : Stop after this many products (0 checks the whole catalog)}')]
class CatalogQualityMonitor extends Command
{
    public const int CHUNK_SIZE = 500;

    /**
     * A description shorter than this many characters is reported as short.
     */
    public const int SHORT_DESCRIPTION_LENGTH = 50;

    /**
     * SKUs kept per issue in the stored report and the notification payload.
     */
    public const int REPORTED_SKUS = 20;

    protected const ISSUES = ['missing_name', 'missing_description', 'short_description', 'missing_image', 'missing_category'];

    /**
     * Create the catalog quality monitor.
     */
    public function __construct(
        protected ProductRepository $productRepository,
        protected AttributeRepository $attributeRepository,
        protected ChannelRepository $channelRepository,
        protected AdminRepository $adminRepository,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        if (! core()->getConfigData('general.magic_ai.agentic_pim.enabled')) {
            $this->info('Agentic PIM is disabled in configuration.');

            return self::SUCCESS;
        }

        if (! core()->getConfigData('general.magic_ai.agentic_pim.quality_monitor')) {
            $this->info('Quality monitor is disabled in configuration.');

            return self::SUCCESS;
        }

        [$channel, $locale] = $this->scope();

        if ($channel === null || $locale === null) {
            $this->error('Unknown channel or locale.');

            return self::FAILURE;
        }

        $report = $this->scan($channel, $locale);

        $this->storeReport($report, $channel, $locale);
        $this->output($report);

        if ($this->option('sku') === null) {
            $this->notify($report);
        }

        return self::SUCCESS;
    }

    /**
     * Check every product in chunks and count the issues.
     *
     * @return array{scanned: int, affected: int, health_score: int, families_without_settings: int, issues: array<string, array{count: int, skus: list<string>}>}
     */
    protected function scan(string $channel, string $locale): array
    {
        $attributes = $this->attributeRepository->getModel()->newQuery()
            ->whereIn('code', ['name', 'description'])
            ->orWhereIn('type', [Attribute::IMAGE_ATTRIBUTE_TYPE, Attribute::GALLERY_ATTRIBUTE_TYPE])
            ->get();

        $name = $attributes->firstWhere('code', 'name');
        $description = $attributes->firstWhere('code', 'description');
        $images = $attributes->whereIn('type', [Attribute::IMAGE_ATTRIBUTE_TYPE, Attribute::GALLERY_ATTRIBUTE_TYPE]);

        $issues = array_fill_keys(self::ISSUES, ['count' => 0, 'skus' => []]);
        $keepAll = (bool) $this->option('details');
        $limit = max(0, (int) $this->option('limit'));
        $scanned = 0;
        $affected = 0;

        $query = $this->productRepository->getModel()->newQuery()->select(['id', 'sku', 'parent_id', 'values']);

        if ($skus = $this->skus()) {
            $query->whereIn('sku', $skus);
        }

        $query->chunkById(self::CHUNK_SIZE, function (Collection $products) use (&$issues, &$scanned, &$affected, $keepAll, $limit, $name, $description, $images, $channel, $locale): bool {
            $ancestors = $this->ancestorValues($products);

            foreach ($products as $product) {
                if ($limit > 0 && $scanned >= $limit) {
                    return false;
                }

                $scanned++;

                $chain = [(array) $product->values];

                for ($parentId = $product->parent_id; $parentId && isset($ancestors[$parentId]); $parentId = $ancestors[$parentId]['parent_id']) {
                    $chain[] = $ancestors[$parentId]['values'];
                }

                $found = $this->issuesOf($chain, $name, $description, $images, $channel, $locale);

                if ($found !== []) {
                    $affected++;
                }

                foreach ($found as $issue) {
                    $issues[$issue]['count']++;

                    if ($keepAll || count($issues[$issue]['skus']) < self::REPORTED_SKUS) {
                        $issues[$issue]['skus'][] = (string) $product->sku;
                    }
                }
            }

            return true;
        });

        return [
            'scanned'                   => $scanned,
            'affected'                  => $affected,
            'health_score'              => $scanned > 0 ? (int) round(100 * ($scanned - $affected) / $scanned) : 100,
            'families_without_settings' => $this->familiesWithoutCompletenessSettings(),
            'issues'                    => $issues,
        ];
    }

    /**
     * The issues of one product, reading each value from the product first and
     * then from its parents.
     *
     * @param  list<array<string, mixed>>  $chain
     * @param  Collection<int, Attribute>  $images
     * @return list<string>
     */
    protected function issuesOf(array $chain, ?Attribute $name, ?Attribute $description, Collection $images, string $channel, string $locale): array
    {
        $value = function (?Attribute $attribute) use ($chain, $channel, $locale): mixed {
            foreach ($chain as $values) {
                $value = $attribute?->getValueFromProductValues($values, $channel, $locale);

                if (is_filled_value($value)) {
                    return $value;
                }
            }

            return null;
        };

        $found = [];

        if ($value($name) === null) {
            $found[] = 'missing_name';
        }

        $text = $value($description);

        if ($text === null) {
            $found[] = 'missing_description';
        } elseif (mb_strlen(trim(strip_tags((string) $text))) < self::SHORT_DESCRIPTION_LENGTH) {
            $found[] = 'short_description';
        }

        if ($images->every(fn (Attribute $image): bool => $value($image) === null)) {
            $found[] = 'missing_image';
        }

        if (array_all($chain, fn (array $values): bool => empty($values['categories']))) {
            $found[] = 'missing_category';
        }

        return $found;
    }

    /**
     * Values and parent ids of the chunk's parents and grandparents, in two queries.
     *
     * @param  Collection<int, mixed>  $products
     * @return array<int, array{parent_id: ?int, values: array<string, mixed>}>
     */
    protected function ancestorValues(Collection $products): array
    {
        $ancestors = [];
        $ids = $products->pluck('parent_id')->filter()->unique()->values()->all();

        for ($level = 0; $level < 2 && $ids !== []; $level++) {
            $rows = $this->productRepository->getModel()->newQuery()
                ->whereIn('id', $ids)
                ->get(['id', 'parent_id', 'values']);

            foreach ($rows as $row) {
                $ancestors[$row->id] = ['parent_id' => $row->parent_id, 'values' => (array) $row->values];
            }

            $ids = $rows->pluck('parent_id')->filter()->reject(fn (int|string $id): bool => isset($ancestors[$id]))->unique()->values()->all();
        }

        return $ancestors;
    }

    /**
     * Families in use that have no completeness settings, so completeness cannot be measured for them.
     */
    protected function familiesWithoutCompletenessSettings(): int
    {
        return DB::table('attribute_families')
            ->whereExists(fn (Builder $query): Builder => $query->select(DB::raw(1))->from('products')->whereColumn('products.attribute_family_id', 'attribute_families.id'))
            ->whereNotExists(fn (Builder $query): Builder => $query->select(DB::raw(1))->from('completeness_settings')->whereColumn('completeness_settings.family_id', 'attribute_families.id'))
            ->count();
    }

    /**
     * The channel and locale codes to check.
     *
     * @return array{0: ?string, 1: ?string}
     */
    protected function scope(): array
    {
        $channelCode = $this->option('channel') ?: core()->getDefaultChannelCode();

        $channel = $this->channelRepository->with('locales')->findOneByField('code', $channelCode);

        if (! $channel) {
            return [null, null];
        }

        $locale = $this->option('locale') ?: $channel->locales->sortBy('code')->first()?->code;

        return [$channel->code, $channel->locales->contains('code', $locale) ? $locale : null];
    }

    /**
     * Read the product SKUs selected for this scan.
     *
     * @return list<string>
     */
    protected function skus(): array
    {
        return array_values(array_filter(array_map(trim(...), explode(',', (string) $this->option('sku')))));
    }

    /**
     * Keep the report for the dashboard API, with a sample of SKUs per issue.
     *
     * @param  array{scanned: int, affected: int, health_score: int, families_without_settings: int, issues: array<string, array{count: int, skus: list<string>}>}  $report
     */
    protected function storeReport(array $report, string $channel, string $locale): void
    {
        $report['issues'] = array_map(fn (array $issue): array => [
            'count' => $issue['count'],
            'skus'  => array_slice($issue['skus'], 0, self::REPORTED_SKUS),
        ], $report['issues']);

        DB::table('ai_agent_tasks')->insert([
            'type'         => 'quality_report',
            'status'       => 'completed',
            'priority'     => 'normal',
            'config'       => json_encode(['channel' => $channel, 'locale' => $locale]),
            'result'       => json_encode($report),
            'progress'     => 100,
            'completed_at' => now(),
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);
    }

    /**
     * Send one summary to every active admin with AI agent access.
     *
     * @param  array{scanned: int, affected: int, health_score: int, families_without_settings: int, issues: array<string, array{count: int, skus: list<string>}>}  $report
     */
    protected function notify(array $report): void
    {
        if ($report['affected'] === 0 && $report['families_without_settings'] === 0) {
            return;
        }

        $issues = collect($report['issues'])
            ->filter(fn (array $issue): bool => $issue['count'] > 0)
            ->map(fn (array $issue, string $key): string => trans('ai-agent::app.quality-monitor.issues.'.str_replace('_', '-', $key), ['count' => $issue['count']]))
            ->implode(', ');

        $description = $report['affected'] > 0
            ? trans('ai-agent::app.quality-monitor.summary', ['count' => $report['affected'], 'total' => $report['scanned'], 'issues' => $issues])
            : '';

        if ($report['families_without_settings'] > 0) {
            $description = trim($description.' '.trans('ai-agent::app.quality-monitor.families-without-settings', ['count' => $report['families_without_settings']]));
        }

        $this->adminRepository->getModel()->newQuery()
            ->with('role')
            ->where('status', true)
            ->chunkById(self::CHUNK_SIZE, function (Collection $admins) use ($report, $description): void {
                $userIds = $admins
                    ->filter(fn (Admin $admin): bool => $admin->role?->permission_type === 'all' || (bool) $admin->hasPermission('ai-agent'))
                    ->pluck('id')
                    ->all();

                if ($userIds === []) {
                    return;
                }

                event(new NotificationEvent([
                    'type'        => 'ai_quality_report',
                    'route'       => 'admin.catalog.products.index',
                    'title'       => trans('ai-agent::app.quality-monitor.title', ['score' => $report['health_score']]),
                    'description' => $description,
                    'user_ids'    => $userIds,
                ]));
            });
    }

    /**
     * Print the summary, and the SKUs behind each issue with --details or --sku.
     *
     * @param  array{scanned: int, affected: int, health_score: int, families_without_settings: int, issues: array<string, array{count: int, skus: list<string>}>}  $report
     */
    protected function output(array $report): void
    {
        $this->info("Checked {$report['scanned']} products: {$report['affected']} need attention. Health score: {$report['health_score']}/100");

        $showSkus = $this->option('details') || $this->option('sku') !== null;

        $this->table(
            $showSkus ? ['Issue', 'Count', 'SKUs'] : ['Issue', 'Count'],
            collect($report['issues'])->map(fn (array $issue, string $key): array => array_filter([
                ucfirst(str_replace('_', ' ', $key)),
                $issue['count'],
                $showSkus ? implode(', ', $issue['skus']) : null,
            ], fn (int|string|null $cell): bool => $cell !== null))->values()->all(),
        );

        if ($report['families_without_settings'] > 0) {
            $this->warn("{$report['families_without_settings']} product families have no completeness settings.");
        }
    }
}
