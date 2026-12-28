<?php

use Webkul\Measurement\Models\MeasurementFamily;

beforeEach(function (): void {
    $this->loginAsAdmin();

    $this->family = MeasurementFamily::factory()->create([
        'code'          => 'QaStaleFam_'.uniqid(),
        'standard_unit' => 'METER',
        'units'         => [
            [
                'code'                  => 'METER',
                'labels'                => ['en_US' => 'Meter'],
                'symbol'                => 'm',
                'convert_from_standard' => [['operator' => 'mul', 'value' => '1']],
            ],
            [
                'code'                  => 'QA_STALE_UNIT',
                'labels'                => ['en_US' => 'Stale unit'],
                'symbol'                => 'qa',
                'convert_from_standard' => [['operator' => 'mul', 'value' => '2']],
            ],
        ],
    ]);
});

it('redirects to the families listing with an error when editing a family deleted in another tab', function (): void {
    $this->deleteJson(route('admin.measurement.families.delete', $this->family->id))->assertOk();

    $this->get(route('admin.measurement.families.edit', $this->family->id))
        ->assertRedirect(route('admin.measurement.families.index'))
        ->assertSessionHas('error', trans('measurement::app.messages.family.not_found'));
});

it('redirects to the families listing with an error when updating a family deleted in another tab', function (): void {
    $this->deleteJson(route('admin.measurement.families.delete', $this->family->id))->assertOk();

    $this->put(route('admin.measurement.families.update', $this->family->id), [
        'labels' => ['en_US' => 'Stale'],
    ])
        ->assertRedirect(route('admin.measurement.families.index'))
        ->assertSessionHas('error', trans('measurement::app.messages.family.not_found'));
});

it('returns a not found error when the ajax form saves a deleted family', function (): void {
    $this->deleteJson(route('admin.measurement.families.delete', $this->family->id))->assertOk();

    $this->putJson(route('admin.measurement.families.update', $this->family->id), [
        'labels' => ['en_US' => 'Stale'],
    ], ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertNotFound()
        ->assertJsonPath('message', trans('measurement::app.messages.family.not_found'));
});

it('redirects to the families listing with an error when opening the units page of a family deleted in another tab', function (): void {
    $this->deleteJson(route('admin.measurement.families.delete', $this->family->id))->assertOk();

    $this->get(route('admin.measurement.families.units', $this->family->id))
        ->assertRedirect(route('admin.measurement.families.index'))
        ->assertSessionHas('error', trans('measurement::app.messages.family.not_found'));
});

it('returns a not found error when reloading the units grid of a family deleted in another tab', function (): void {
    $this->deleteJson(route('admin.measurement.families.delete', $this->family->id))->assertOk();

    $this->getJson(route('admin.measurement.families.units', $this->family->id), ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertNotFound()
        ->assertJsonPath('message', trans('measurement::app.messages.family.not_found'));
});

it('returns a not found error when deleting a family already deleted in another tab', function (): void {
    $this->deleteJson(route('admin.measurement.families.delete', $this->family->id))->assertOk();

    $this->deleteJson(route('admin.measurement.families.delete', $this->family->id))
        ->assertNotFound()
        ->assertJsonPath('message', trans('measurement::app.messages.family.not_found'));
});

it('returns a not found error when mass deleting only families already deleted in another tab', function (): void {
    $this->deleteJson(route('admin.measurement.families.delete', $this->family->id))->assertOk();

    $this->postJson(route('admin.measurement.families.mass_delete'), [
        'indices' => [$this->family->id],
    ])
        ->assertNotFound()
        ->assertJsonPath('message', trans('measurement::app.messages.family.not_found'));
});

it('deletes the remaining families when a mass delete also selects a family already deleted in another tab', function (): void {
    $remaining = MeasurementFamily::factory()->create();

    $this->deleteJson(route('admin.measurement.families.delete', $this->family->id))->assertOk();

    $this->postJson(route('admin.measurement.families.mass_delete'), [
        'indices' => [$this->family->id, $remaining->id],
    ])
        ->assertOk()
        ->assertJsonPath('message', trans('measurement::app.messages.family.deleted'));

    $this->assertDatabaseMissing('measurement_families', ['id' => $remaining->id]);
});

it('returns a not found error when opening a unit deleted in another tab', function (): void {
    $unitRoute = ['familyId' => $this->family->id, 'code' => 'QA_STALE_UNIT'];

    $this->deleteJson(route('admin.measurement.families.units.delete', $unitRoute))->assertOk();

    $this->getJson(route('admin.measurement.families.units.edit', $unitRoute))
        ->assertNotFound()
        ->assertJsonPath('message', trans('measurement::app.messages.unit.units_not_found'));
});

it('redirects to the units page, not to the referer, when a missing unit is opened outside the modal', function (): void {
    $unitRoute = ['familyId' => $this->family->id, 'code' => 'QA_STALE_UNIT'];

    $this->deleteJson(route('admin.measurement.families.units.delete', $unitRoute))->assertOk();

    $this->get(route('admin.measurement.families.units.edit', $unitRoute), ['Referer' => 'https://example.com/'])
        ->assertRedirect(route('admin.measurement.families.units', $this->family->id))
        ->assertSessionHas('error', trans('measurement::app.messages.unit.units_not_found'));
});

it('returns a not found error when deleting a unit already deleted in another tab', function (): void {
    $unitRoute = ['familyId' => $this->family->id, 'code' => 'QA_STALE_UNIT'];

    $this->deleteJson(route('admin.measurement.families.units.delete', $unitRoute))->assertOk();

    $this->deleteJson(route('admin.measurement.families.units.delete', $unitRoute))
        ->assertNotFound()
        ->assertJsonPath('message', trans('measurement::app.messages.unit.units_not_found'));

    expect(collect($this->family->fresh()->units)->pluck('code')->all())->toBe(['METER']);
});

it('returns a not found error when saving a unit deleted in another tab', function (): void {
    $unitRoute = ['familyId' => $this->family->id, 'code' => 'QA_STALE_UNIT'];

    $this->deleteJson(route('admin.measurement.families.units.delete', $unitRoute))->assertOk();

    $unitsAfterDelete = $this->family->fresh()->units;

    $this->putJson(route('admin.measurement.families.units.update', $unitRoute), [
        'symbol' => 'x',
        'labels' => ['en_US' => 'Stale'],
    ])
        ->assertNotFound()
        ->assertJsonPath('message', trans('measurement::app.messages.unit.units_not_found'));

    expect($this->family->fresh()->units)->toBe($unitsAfterDelete);
});

it('returns a not found error for unit actions on a family deleted in another tab', function (): void {
    $unitRoute = ['familyId' => $this->family->id, 'code' => 'METER'];

    $this->deleteJson(route('admin.measurement.families.delete', $this->family->id))->assertOk();

    $this->getJson(route('admin.measurement.families.units.edit', $unitRoute))
        ->assertNotFound()
        ->assertJsonPath('message', trans('measurement::app.messages.family.not_found'));

    $this->putJson(route('admin.measurement.families.units.update', $unitRoute), [
        'symbol' => 'x',
        'labels' => ['en_US' => 'Stale'],
    ])
        ->assertNotFound()
        ->assertJsonPath('message', trans('measurement::app.messages.family.not_found'));

    $this->deleteJson(route('admin.measurement.families.units.delete', $unitRoute))
        ->assertNotFound()
        ->assertJsonPath('message', trans('measurement::app.messages.family.not_found'));

    $this->postJson(route('admin.measurement.families.units.store', $this->family->id), [
        'code'   => 'QA_NEW_UNIT',
        'labels' => ['en_US' => 'New'],
    ])
        ->assertNotFound()
        ->assertJsonPath('message', trans('measurement::app.messages.family.not_found'));
});

it('still exports the units grid of an existing family', function (): void {
    $this->get(route('admin.measurement.families.units', ['id' => $this->family->id, 'export' => 1, 'format' => 'csv']), ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()
        ->assertDownload();
});

it('does not treat a numerically equal code as the unit deleted in another tab', function (): void {
    $this->family->update([
        'units' => [
            ...$this->family->units,
            [
                'code'                  => '10',
                'labels'                => ['en_US' => 'Ten'],
                'symbol'                => 't',
                'convert_from_standard' => [['operator' => 'mul', 'value' => '10']],
            ],
        ],
    ]);

    $unitRoute = ['familyId' => $this->family->id, 'code' => '010'];

    $this->getJson(route('admin.measurement.families.units.edit', $unitRoute))->assertNotFound();

    $this->putJson(route('admin.measurement.families.units.update', $unitRoute), [
        'symbol' => 'x',
        'labels' => ['en_US' => 'Stale'],
    ])->assertNotFound();

    $this->deleteJson(route('admin.measurement.families.units.delete', $unitRoute))
        ->assertNotFound()
        ->assertJsonPath('message', trans('measurement::app.messages.unit.units_not_found'));

    expect(collect($this->family->fresh()->units)->pluck('code')->all())->toContain('10');
});
