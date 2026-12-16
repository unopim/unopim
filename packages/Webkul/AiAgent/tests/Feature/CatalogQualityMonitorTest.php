<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Webkul\Core\Models\CoreConfig;
use Webkul\Notification\Events\NotificationEvent;
use Webkul\Product\Models\Product;
use Webkul\User\Models\Admin;
use Webkul\User\Models\Role;

beforeEach(function (): void {
    foreach (['enabled', 'quality_monitor'] as $key) {
        CoreConfig::query()->updateOrCreate(
            ['code' => "general.magic_ai.agentic_pim.{$key}", 'channel_code' => null, 'locale_code' => null],
            ['value' => '1'],
        );
    }

    DB::table('products')->delete();
});

/**
 * A product whose stored values are exactly the given ones.
 *
 * @param  array<string, mixed>  $values
 */
function monitoredProduct(string $sku, array $values, ?int $parentId = null): Product
{
    $product = Product::factory()->create(['sku' => $sku]);

    DB::table('products')->where('id', $product->id)->update([
        'parent_id' => $parentId,
        'values'    => json_encode(array_replace_recursive(['common' => ['sku' => $sku]], $values)),
    ]);

    return $product;
}

/**
 * Values of a product with every checked field filled.
 *
 * @return array<string, mixed>
 */
function completeMonitoredValues(): array
{
    return [
        'common'                  => ['image' => 'product/1/tee.jpg'],
        'channel_locale_specific' => ['default' => ['en_US' => [
            'name'        => 'Organic Cotton Tee',
            'description' => str_repeat('Soft organic cotton tee for every day. ', 3),
        ]]],
        'categories'              => ['tops'],
    ];
}

/**
 * Read the most recent monitoring report.
 */
function lastQualityReport(): array
{
    return json_decode((string) DB::table('ai_agent_tasks')->where('type', 'quality_report')->latest('id')->value('result'), true);
}

it('checks variants with the values they inherit from their parent', function (): void {
    $parent = monitoredProduct('TEE', completeMonitoredValues());
    monitoredProduct('TEE-S', [], $parent->id);
    monitoredProduct('TEE-M', [], $parent->id);

    $this->artisan('ai-agent:quality-monitor')->assertSuccessful();

    $report = lastQualityReport();

    expect($report['scanned'])->toBe(3)
        ->and($report['affected'])->toBe(0)
        ->and($report['health_score'])->toBe(100);
});

it('reads values in the scope each attribute uses', function (): void {
    monitoredProduct('SCOPED', [
        'common'                  => ['image' => 'product/1/tee.jpg'],
        'channel_locale_specific' => ['default' => ['en_US' => ['name' => 'Tee', 'description' => str_repeat('Long enough description. ', 4)]]],
        'locale_specific'         => ['en_US' => ['name' => 'Ignored, name is per channel and locale']],
        'categories'              => ['tops'],
    ]);

    $this->artisan('ai-agent:quality-monitor')->assertSuccessful();

    expect(lastQualityReport()['affected'])->toBe(0);
});

it('counts each kind of issue and never scores below zero', function (): void {
    monitoredProduct('EMPTY', []);
    monitoredProduct('SHORT', ['channel_locale_specific' => ['default' => ['en_US' => ['name' => 'Tee', 'description' => 'Short.']]]]);
    monitoredProduct('GOOD', completeMonitoredValues());

    $this->artisan('ai-agent:quality-monitor')->assertSuccessful();

    $report = lastQualityReport();

    expect($report['affected'])->toBe(2)
        ->and($report['health_score'])->toBe(33)
        ->and($report['issues']['missing_name'])->toEqual(['count' => 1, 'skus' => ['EMPTY']])
        ->and($report['issues']['missing_description'])->toEqual(['count' => 1, 'skus' => ['EMPTY']])
        ->and($report['issues']['short_description'])->toEqual(['count' => 1, 'skus' => ['SHORT']])
        ->and($report['issues']['missing_image']['count'])->toBe(2)
        ->and($report['issues']['missing_category']['count'])->toBe(2);
});

it('checks the whole catalog in chunks rather than a fixed first page', function (): void {
    for ($i = 1; $i <= 3; $i++) {
        monitoredProduct("CHUNK-{$i}", completeMonitoredValues());
    }

    monitoredProduct('LAST-EMPTY', []);

    $this->artisan('ai-agent:quality-monitor')->assertSuccessful();

    expect(lastQualityReport()['scanned'])->toBe(4)
        ->and(lastQualityReport()['issues']['missing_name']['skus'])->toBe(['LAST-EMPTY']);
});

it('checks only the given SKUs and lists them', function (): void {
    monitoredProduct('ONE', []);
    monitoredProduct('TWO', []);
    monitoredProduct('THREE', completeMonitoredValues());

    $this->artisan('ai-agent:quality-monitor', ['--sku' => 'ONE, THREE'])
        ->expectsOutputToContain('ONE')
        ->doesntExpectOutputToContain('TWO')
        ->assertSuccessful();

    expect(lastQualityReport()['scanned'])->toBe(2);
});

it('sends one summary to admins with AI agent access only', function (): void {
    Event::fake([NotificationEvent::class]);

    $allowed = Admin::factory()->create(['role_id' => Role::factory()->create(['permission_type' => 'custom', 'permissions' => ['ai-agent']])->id]);
    $denied = Admin::factory()->create(['role_id' => Role::factory()->create(['permission_type' => 'custom', 'permissions' => ['dashboard']])->id]);

    monitoredProduct('EMPTY', []);
    monitoredProduct('GOOD', completeMonitoredValues());

    $this->artisan('ai-agent:quality-monitor')->assertSuccessful();

    Event::assertDispatchedTimes(NotificationEvent::class, 1);
    Event::assertDispatched(NotificationEvent::class, fn (NotificationEvent $event): bool => in_array($allowed->id, $event->notificationData['user_ids'], true)
        && ! in_array($denied->id, $event->notificationData['user_ids'], true)
        && $event->notificationData['route'] === 'admin.catalog.products.index'
        && $event->notificationData['title'] === trans('ai-agent::app.quality-monitor.title', ['score' => 50])
        && str_contains($event->notificationData['description'], trans('ai-agent::app.quality-monitor.issues.missing-name', ['count' => 1])));
});

it('does nothing when the monitor is turned off', function (): void {
    CoreConfig::query()->where('code', 'general.magic_ai.agentic_pim.quality_monitor')->update(['value' => '0']);

    $this->artisan('ai-agent:quality-monitor')->assertSuccessful();

    expect(DB::table('ai_agent_tasks')->where('type', 'quality_report')->count())->toBe(0);
});

it('runs every night after the 02:00 completeness recalculation', function (): void {
    $monitor = collect(app(Schedule::class)->events())
        ->first(fn (Illuminate\Console\Scheduling\Event $event): bool => str_contains((string) $event->command, 'ai-agent:quality-monitor'));

    expect($monitor?->expression)->toBe('0 3 * * *');
});
