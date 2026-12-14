<?php

use Illuminate\Support\Facades\Storage;
use Webkul\Core\Models\Channel;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Models\SmartImportRecipe;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Services\RunAnalyser;

beforeEach(function (): void {
    $this->channel = Channel::factory()->create();
    $this->channel->load('locales', 'currencies');
    $this->owner = $this->createAdminWithPermissions(permissions: ['dashboard']);

    $this->actingAs($this->owner, 'admin');
});

function smartImportAnalysed(int $adminId, string $csv): SmartImportRun
{
    Storage::disk('private')->put($path = 'smart-imports/'.uniqid().'.csv', $csv);

    $run = SmartImportRun::query()->forceCreate(['admin_id' => $adminId, 'file_name' => 'erp.csv', 'file_path' => $path, 'state' => RunState::Uploaded]);

    app(RunAnalyser::class)->analyse($run);

    return $run->refresh();
}

function smartImportSupplierRecipe(int $adminId, array $defaults): void
{
    SmartImportRecipe::query()->forceCreate([
        'name'        => 'supplier',
        'fingerprint' => sha1(uniqid()),
        'admin_id'    => $adminId,
        'definition'  => ['version' => 1, 'targets' => [
            ['from' => 'SKU', 'to' => 'sku'],
            ['from' => 'Description', 'to' => 'name'],
            ['from' => 'Unit', 'to' => 'unit'],
            ['from' => 'Brand', 'to' => 'brand'],
        ], 'defaults' => ['family' => 'default', ...$defaults]],
    ]);
}

it('writes a file to the channel of the mapping that shares most of its columns', function (): void {
    $locale = $this->channel->locales->first()->code;
    $currency = $this->channel->currencies->first()->code;

    smartImportSupplierRecipe($this->owner->id, ['channel' => $this->channel->code, 'locale' => $locale, 'currency' => $currency]);

    $run = smartImportAnalysed($this->owner->id, "SKU,Description,Unit,Stock\nA-1,Drill,pcs,4\n");

    expect($run->definition['defaults'])->toMatchArray(['channel' => $this->channel->code, 'locale' => $locale, 'currency' => $currency]);
});

it('keeps the default channel when no mapping shares enough columns', function (): void {
    smartImportSupplierRecipe($this->owner->id, ['channel' => $this->channel->code]);

    $run = smartImportAnalysed($this->owner->id, "SKU,Title,Stock\nA-1,Drill,4\n");

    expect($run->definition['defaults']['channel'])->toBe(core()->getDefaultChannelCode());
});

it('ignores the mappings of other admins and channels that no longer exist', function (string $case): void {
    $other = $this->createAdminWithPermissions(permissions: ['dashboard']);

    smartImportSupplierRecipe($case === 'other admin' ? $other->id : $this->owner->id, ['channel' => $case === 'other admin' ? $this->channel->code : 'removed_channel']);

    $run = smartImportAnalysed($this->owner->id, "SKU,Description,Unit,Stock\nA-1,Drill,pcs,4\n");

    expect($run->definition['defaults']['channel'])->toBe(core()->getDefaultChannelCode());
})->with(['other admin', 'removed channel']);
