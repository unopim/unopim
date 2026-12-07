<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Prettus\Repository\Helpers\CacheKeys;
use Webkul\Core\Models\Locale;
use Webkul\Core\Repositories\CoreConfigRepository;
use Webkul\Core\Repositories\CurrencyRepository;
use Webkul\Core\Repositories\LocaleRepository;

beforeEach(function (): void {
    $this->loseTrackedCacheKeys = function (): void {
        (new ReflectionProperty(CacheKeys::class, 'keys'))->setValue(null, []);
    };

    $this->currencies = app(CurrencyRepository::class);
});

it('lists a currency created after a concurrent request dropped the tracked cache keys', function (): void {
    $this->currencies->all();

    ($this->loseTrackedCacheKeys)();

    $this->currencies->create(['code' => 'QZY', 'symbol' => 'Q', 'decimal' => 2, 'status' => 1]);

    expect($this->currencies->all()->pluck('code'))->toContain('QZY');
});

it('reflects an updated and then a deleted currency after the tracked cache keys were dropped', function (): void {
    $currency = $this->currencies->create(['code' => 'QZW', 'symbol' => 'Q', 'decimal' => 2, 'status' => 1]);

    $this->currencies->all();
    ($this->loseTrackedCacheKeys)();
    $this->currencies->update(['code' => 'QZW', 'symbol' => 'W', 'decimal' => 2], $currency->id);

    expect($this->currencies->all()->firstWhere('code', 'QZW')?->symbol)->toBe('W');

    ($this->loseTrackedCacheKeys)();
    $this->currencies->delete($currency->id);

    expect($this->currencies->all()->pluck('code'))->not->toContain('QZW');
});

it('drops a deleted locale from the cached locales after the tracked cache keys were dropped', function (): void {
    $locales = app(LocaleRepository::class);
    $locale = Locale::factory()->create();

    $locales->all();
    ($this->loseTrackedCacheKeys)();
    $locales->delete($locale->id);

    expect($locales->all()->pluck('id'))->not->toContain($locale->id);
});

it('keeps serving the cached currencies while nothing changes through the repository', function (): void {
    $this->currencies->all();

    DB::table('currencies')->insert(['code' => 'QZV', 'symbol' => 'Q', 'decimal' => 2, 'status' => 1]);

    expect($this->currencies->all()->pluck('code'))->not->toContain('QZV');
});

it('ignores a currency list cached under the key format used before the upgrade', function (): void {
    $criteria = (fn (): string => $this->serializeCriteria())->call($this->currencies);
    $legacyKey = sprintf('%s@%s-%s', CurrencyRepository::class, 'all', md5(serialize([]).$criteria.request()->fullUrl()));

    Cache::forever($legacyKey, collect());

    expect($this->currencies->all())->not->toBeEmpty();
});

it('stores no cache generation for a repository whose cache is disabled', function (): void {
    $coreConfig = app(CoreConfigRepository::class);

    $coreConfig->create(['test' => ['section' => ['field' => 'value']]]);

    expect(Cache::has($coreConfig->cacheGenerationKey()))->toBeFalse();
});
