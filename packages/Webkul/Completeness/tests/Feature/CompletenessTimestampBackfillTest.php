<?php

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Webkul\Core\Models\ChannelProxy;
use Webkul\Product\Models\ProductProxy;

it('stamps untimestamped score rows with their product change time and leaves stamped rows alone', function (): void {
    $channel = ChannelProxy::first();
    $locale = $channel->locales()->first();

    $productChangedAt = now()->subDays(30)->startOfSecond();
    $stampedAt = now()->subDays(3)->startOfSecond();

    $stale = ProductProxy::factory()->create();
    $fresh = ProductProxy::factory()->create();

    DB::table('products')->where('id', $stale->id)->update(['updated_at' => $productChangedAt]);
    DB::table('product_completeness')->whereIn('product_id', [$stale->id, $fresh->id])->delete();

    DB::table('product_completeness')->insert([
        ['product_id' => $stale->id, 'channel_id' => $channel->id, 'locale_id' => $locale->id, 'score' => 100, 'missing_count' => 0, 'created_at' => null, 'updated_at' => null],
        ['product_id' => $fresh->id, 'channel_id' => $channel->id, 'locale_id' => $locale->id, 'score' => 100, 'missing_count' => 0, 'created_at' => $stampedAt, 'updated_at' => $stampedAt],
    ]);

    $migration = require base_path('packages/Webkul/Completeness/src/Database/Migrations/2026_11_30_120000_backfill_timestamps_on_product_completeness_table.php');
    $migration->up();

    $row = fn (int $productId): ?object => DB::table('product_completeness')->where('product_id', $productId)->first();

    expect(Carbon::parse($row($stale->id)->updated_at)->equalTo($productChangedAt))->toBeTrue()
        ->and(Carbon::parse($row($stale->id)->created_at)->equalTo($productChangedAt))->toBeTrue()
        ->and(Carbon::parse($row($fresh->id)->updated_at)->equalTo($stampedAt))->toBeTrue();
});
