<?php

use Webkul\SmartImport\Analysis\ColumnProfiler;
use Webkul\SmartImport\Analysis\DetectedTable;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Models\SmartImportRecipe;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Recipe\SourceRow;
use Webkul\SmartImport\Services\RecipeKeeper;
use Webkul\SmartImport\Sources\SavedRecipeSource;
use Webkul\SmartImport\Sources\SimilarRecipeSource;

beforeEach(function (): void {
    $this->columns = ['SKU', 'Name', 'Price', 'Cost'];
    $this->table = new DetectedTable('csv', 1, $this->columns);
    $this->profiles = (new ColumnProfiler)->profile($this->columns, [new SourceRow(2, ['SKU' => 'A', 'Name' => 'Shirt', 'Price' => '9', 'Cost' => '5'])]);
    $this->owner = $this->createAdminWithPermissions(permissions: ['dashboard']);
    $this->other = $this->createAdminWithPermissions(permissions: ['dashboard']);

    SmartImportRecipe::query()->forceCreate([
        'name'        => 'erp',
        'fingerprint' => $this->table->fingerprint(),
        'admin_id'    => $this->owner->id,
        'definition'  => ['version' => 1, 'targets' => [['from' => 'SKU', 'to' => 'sku'], ['from' => 'Name', 'to' => 'name'], ['from' => 'Price', 'to' => 'price']], 'defaults' => ['family' => 'default']],
    ]);
});

it('offers a saved mapping only to the admin who saved it', function (string $source): void {
    $this->actingAs($this->other, 'admin');

    expect(app($source)->propose($this->table, $this->profiles))->toBeNull();

    $this->actingAs($this->owner, 'admin');

    expect(app($source)->propose($this->table, $this->profiles))->not->toBeNull();
})->with([SavedRecipeSource::class, SimilarRecipeSource::class]);

it('keeps the mapping of another admin\'s import apart from the one saved before', function (): void {
    $run = SmartImportRun::query()->forceCreate([
        'admin_id'    => $this->other->id,
        'file_name'   => 'erp.csv',
        'fingerprint' => $this->table->fingerprint(),
        'state'       => RunState::Importing,
        'definition'  => ['version' => 1, 'targets' => [['from' => 'SKU', 'to' => 'sku'], ['from' => 'Price', 'to' => 'cost']], 'defaults' => ['family' => 'default']],
    ]);

    app(RecipeKeeper::class)->keep($run);

    expect(SmartImportRecipe::query()->where('admin_id', $this->owner->id)->sole()->definition['targets'][2])->toEqual(['from' => 'Price', 'to' => 'price'])
        ->and(SmartImportRecipe::query()->where('admin_id', $this->other->id)->count())->toBe(1);
});
