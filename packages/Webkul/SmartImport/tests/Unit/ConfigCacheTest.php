<?php

use Webkul\SmartImport\Providers\SmartImportServiceProvider;

it('leaves a cached configuration as it is instead of adding the defaults again', function (): void {
    $before = config('smart_import');

    $app = Mockery::mock(app())->makePartial();
    $app->shouldReceive('configurationIsCached')->andReturn(true);

    (new SmartImportServiceProvider($app))->register();

    expect(config('smart_import'))->toBe($before)
        ->and(config('smart_import.extensions'))->toBe(['csv', 'txt', 'tsv', 'xlsx', 'xls', 'ods', 'zip']);
});

it('adds an entry a package registers to the defaults without restating them', function (): void {
    config(['smart_import.checks' => ['extra' => stdClass::class]]);

    (new SmartImportServiceProvider(app()))->register();

    expect(config('smart_import.checks'))->toHaveKey('extra')
        ->and(count(config('smart_import.checks')))->toBeGreaterThan(1);
});

it('drops the default entries an install names under without, by key and by value', function (): void {
    config(['smart_import.extensions' => [], 'smart_import.without' => ['checks' => ['price'], 'extensions' => ['xls', 'ods'], 'readers' => ['xls']]]);

    (new SmartImportServiceProvider(app()))->register();

    expect(config('smart_import.checks'))->not->toHaveKey('price')
        ->and(config('smart_import.checks'))->toHaveKey('sku')
        ->and(config('smart_import.extensions'))->toBe(['csv', 'txt', 'tsv', 'xlsx', 'zip'])
        ->and(config('smart_import.readers'))->not->toHaveKey('xls');
});
