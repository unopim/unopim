<?php

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Event;
use Webkul\DataTransfer\Contracts\JobInstances as JobInstanceContract;
use Webkul\DataTransfer\Models\JobInstances;

it('hides an import a package withholds and shows it when no package objects', function (): void {
    $this->loginAsAdmin();

    $withheld = JobInstances::factory()->importJob()->entityProduct()->create();
    $shown = JobInstances::factory()->importJob()->entityProduct()->create();

    Event::listen('data_transfer.job_instance.visible', fn (JobInstanceContract $job): ?bool => $job->id === $withheld->id ? false : null);

    $this->get(route('admin.settings.data_transfer.imports.edit', $withheld->id))->assertNotFound();
    $this->get(route('admin.settings.data_transfer.imports.edit', $shown->id))->assertOk();
});

it('lets a package narrow the imports grid', function (): void {
    $this->loginAsAdmin();

    $hidden = JobInstances::factory()->importJob()->entityProduct()->create();
    $listed = JobInstances::factory()->importJob()->entityProduct()->create();

    Event::listen('data_transfer.imports.grid.query.after', fn (Builder $query): Builder => $query->where('job_instances.id', '!=', $hidden->id));

    $ids = collect($this->getJson(route('admin.settings.data_transfer.imports.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('records'))->pluck('id');

    expect($ids)->toContain($listed->id)
        ->and($ids)->not->toContain($hidden->id);
});
