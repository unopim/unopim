<?php

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Services\AttributeCreator;

it('uses the attribute another admin created a moment earlier instead of failing', function (): void {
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

it('fires the attribute and family after events only once the attributes are saved', function (bool $rollsBack): void {
    $this->loginAsAdmin();

    $run = SmartImportRun::query()->create([
        'file_name'  => 'feed.csv',
        'state'      => RunState::NeedsReview,
        'definition' => ['targets' => [], 'defaults' => ['family' => 'default', 'locale' => 'en_US']],
        'analysis'   => ['columns' => [['column' => 'Zq Texture', 'filled' => 2, 'distinct' => 2, 'samples' => ['Soft', 'Rough']]]],
    ]);

    $fired = [];

    Event::listen('catalog.attribute.create.after', function (Attribute $attribute) use (&$fired): void {
        $fired[] = $attribute->code;
    });

    Event::listen('catalog.attribute_family.update.after', function () use (&$fired): void {
        $fired[] = 'family';
    });

    Event::listen('catalog.attribute_family.update.before', function () use ($rollsBack): void {
        if ($rollsBack) {
            throw new RuntimeException('Family update refused.');
        }
    });

    $create = fn (): array => app(AttributeCreator::class)->create($run, ['columns' => [null], 'create_attributes' => true, 'family' => 'default', 'locale' => 'en_US', 'skipped' => []]);

    if ($rollsBack) {
        expect($create)->toThrow(RuntimeException::class);
    } else {
        $create();
    }

    expect($fired)->toBe($rollsBack ? [] : ['zq_texture', 'family'])
        ->and(Attribute::query()->where('code', 'zq_texture')->exists())->toBe(! $rollsBack);
})->with(['rolled back' => [true], 'committed' => [false]]);
