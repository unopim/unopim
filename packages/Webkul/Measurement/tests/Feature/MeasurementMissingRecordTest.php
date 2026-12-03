<?php

use Webkul\Measurement\Models\MeasurementFamily;

beforeEach(function () {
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
        ],
    ]);
});

it('redirects to the families listing with an error when editing a deleted measurement family', function () {
    $this->get(route('admin.measurement.families.edit', 999999))
        ->assertRedirect(route('admin.measurement.families.index'))
        ->assertSessionHas('error', trans('measurement::app.messages.family.not_found'));
});

it('redirects to the families listing with an error when updating a deleted measurement family', function () {
    $this->put(route('admin.measurement.families.update', 999999), [
        'labels' => ['en_US' => 'Stale'],
    ])
        ->assertRedirect(route('admin.measurement.families.index'))
        ->assertSessionHas('error', trans('measurement::app.messages.family.not_found'));
});

it('redirects to the families listing with an error when opening the units page of a deleted measurement family', function () {
    $this->get(route('admin.measurement.families.units', 999999))
        ->assertRedirect(route('admin.measurement.families.index'))
        ->assertSessionHas('error', trans('measurement::app.messages.family.not_found'));
});

it('returns a not found error when deleting an already deleted measurement family', function () {
    $this->deleteJson(route('admin.measurement.families.delete', 999999))
        ->assertNotFound()
        ->assertJsonPath('message', trans('measurement::app.messages.family.not_found'));
});

it('returns a not found error when deleting a unit that no longer exists', function () {
    $this->deleteJson(route('admin.measurement.families.units.delete', [
        'familyId' => $this->family->id,
        'code'     => 'zz_none',
    ]))
        ->assertNotFound()
        ->assertJsonPath('message', trans('measurement::app.messages.unit.units_not_found'));

    expect($this->family->fresh()->units)->toHaveCount(1);
});

it('returns a not found error when updating a unit that no longer exists', function () {
    $this->putJson(route('admin.measurement.families.units.update', [
        'familyId' => $this->family->id,
        'code'     => 'zz_none',
    ]), [
        'symbol' => 'x',
        'labels' => ['en_US' => 'Stale'],
    ])
        ->assertNotFound()
        ->assertJsonPath('message', trans('measurement::app.messages.unit.units_not_found'));

    expect($this->family->fresh()->units)->toBe($this->family->units);
});

it('returns a not found error when deleting a unit of a deleted measurement family', function () {
    $this->deleteJson(route('admin.measurement.families.units.delete', [
        'familyId' => 999999,
        'code'     => 'METER',
    ]))
        ->assertNotFound()
        ->assertJsonPath('message', trans('measurement::app.messages.family.not_found'));
});

it('returns a not found error when updating a unit of a deleted measurement family', function () {
    $this->putJson(route('admin.measurement.families.units.update', [
        'familyId' => 999999,
        'code'     => 'METER',
    ]), [
        'symbol' => 'x',
        'labels' => ['en_US' => 'Stale'],
    ])
        ->assertNotFound()
        ->assertJsonPath('message', trans('measurement::app.messages.family.not_found'));
});
