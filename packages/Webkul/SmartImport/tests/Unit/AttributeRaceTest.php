<?php

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Services\AttributeCreator;

it('uses the attribute another admin created a moment earlier instead of failing', function () {
    $this->loginAsAdmin();

    $run = SmartImportRun::query()->create([
        'file_name'  => 'feed.csv',
        'state'      => RunState::NeedsReview,
        'definition' => ['targets' => [], 'defaults' => ['family' => 'default', 'locale' => 'en_US']],
        'analysis'   => ['columns' => [['column' => 'Zq Flavour', 'filled' => 2, 'distinct' => 2, 'samples' => ['Mint', 'Lime']]]],
    ]);

    $raced = false;

    Event::listen('catalog.attribute.create.before', function () use (&$raced): void {
        if ($raced) {
            return;
        }

        $raced = true;

        app(AttributeRepository::class)->create(['code' => 'zq_flavour', 'type' => 'text', 'en_US' => ['name' => 'Zq Flavour']]);
    });

    $result = app(AttributeCreator::class)->create($run, ['columns' => [null], 'create_attributes' => true, 'family' => 'default', 'locale' => 'en_US', 'skipped' => []]);

    expect($result['columns'])->toBe(['zq_flavour'])
        ->and(Attribute::query()->where('code', 'zq_flavour')->count())->toBe(1);
});

it('reads the attributes once for repeated previews and again once one is added', function (): void {
    $this->loginAsAdmin();

    $run = SmartImportRun::query()->create([
        'file_name'  => 'feed.csv',
        'state'      => RunState::NeedsReview,
        'definition' => ['targets' => [], 'defaults' => ['family' => 'default', 'locale' => 'en_US']],
        'analysis'   => ['columns' => [['column' => 'Zq Fabric', 'filled' => 2, 'distinct' => 2, 'samples' => ['Silk', 'Wool']]]],
    ]);

    $reads = 0;

    DB::listen(function (QueryExecuted $query) use (&$reads): void {
        $reads += str_starts_with($query->sql, 'select') && str_contains($query->sql, 'attribute_translations') && str_contains($query->sql, 'attribute_id') ? 1 : 0;
    });

    $creator = app(AttributeCreator::class);

    expect($creator->preview($run, 'default', null, 'en_US')[0]['exists'])->toBeFalse();

    $creator->preview($run, 'default', null, 'en_US');

    expect($reads)->toBe(1);

    app(AttributeRepository::class)->create(['code' => 'zq_fabric', 'type' => 'text', 'en_US' => ['name' => 'Zq Fabric']]);

    expect($creator->preview($run, 'default', null, 'en_US')[0])->toMatchArray(['code' => 'zq_fabric', 'exists' => true])
        ->and($reads)->toBe(2);
});
