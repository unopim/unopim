<?php

use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeOption;

beforeEach(function (): void {
    $this->loginAsAdmin();

    $this->attribute = Attribute::factory()->create(['type' => 'text']);

    $this->deleteJson(route('admin.catalog.attributes.delete', $this->attribute->id))->assertOk();
});

it('returns a not found error when deleting an attribute already deleted in another tab', function (): void {
    $this->deleteJson(route('admin.catalog.attributes.delete', $this->attribute->id))
        ->assertNotFound()
        ->assertExactJson(['message' => trans('admin::app.catalog.attributes.record-not-found')]);
});

it('returns a not found error when saving an attribute deleted in another tab', function (): void {
    $this->withHeaders(['X-Ajax-Form' => 'true'])
        ->putJson(route('admin.catalog.attributes.update', $this->attribute->id), [
            'code' => $this->attribute->code,
            'type' => 'text',
        ])
        ->assertNotFound()
        ->assertExactJson(['message' => trans('admin::app.catalog.attributes.record-not-found')]);

    $this->assertDatabaseMissing($this->getFullTableName(Attribute::class), ['id' => $this->attribute->id]);
});

it('returns a not found error when saving a select attribute deleted in another tab', function (): void {
    $select = Attribute::factory()->create(['type' => 'select', 'swatch_type' => 'text']);

    $this->deleteJson(route('admin.catalog.attributes.delete', $select->id))->assertOk();

    $this->withHeaders(['X-Ajax-Form' => 'true'])
        ->putJson(route('admin.catalog.attributes.update', $select->id), [
            'code'        => $select->code,
            'type'        => 'select',
            'swatch_type' => 'text',
        ])
        ->assertNotFound()
        ->assertExactJson(['message' => trans('admin::app.catalog.attributes.record-not-found')]);

    $this->assertDatabaseMissing($this->getFullTableName(Attribute::class), ['id' => $select->id]);
});

it('redirects to the attributes listing with an error when editing an attribute deleted in another tab', function (): void {
    $this->get(route('admin.catalog.attributes.edit', $this->attribute->id))
        ->assertRedirect(route('admin.catalog.attributes.index'))
        ->assertSessionHas('error', trans('admin::app.catalog.attributes.record-not-found'));
});

it('returns a not found error when mass deleting only attributes already deleted in another tab', function (): void {
    $this->postJson(route('admin.catalog.attributes.mass_delete'), [
        'indices' => [$this->attribute->id],
    ])
        ->assertNotFound()
        ->assertExactJson(['message' => trans('admin::app.catalog.attributes.record-not-found')]);
});

it('returns a can not be deleted error when a mass delete selects an attribute deleted in another tab and the protected sku attribute', function (): void {
    $sku = Attribute::where('code', 'sku')->firstOrFail();

    $this->postJson(route('admin.catalog.attributes.mass_delete'), [
        'indices' => [$this->attribute->id, $sku->id],
    ])
        ->assertBadRequest()
        ->assertExactJson(['message' => trans('admin::app.catalog.attributes.index.datagrid.mass-delete-failed')]);

    $this->assertDatabaseHas($this->getFullTableName(Attribute::class), ['id' => $sku->id]);
});

it('deletes the remaining attributes when a mass delete also selects an attribute already deleted in another tab', function (): void {
    $remaining = Attribute::factory()->create(['type' => 'text']);

    $this->postJson(route('admin.catalog.attributes.mass_delete'), [
        'indices' => [$this->attribute->id, $remaining->id],
    ])
        ->assertOk()
        ->assertJsonPath('message', trans('admin::app.catalog.attributes.index.datagrid.mass-delete-success'));

    $this->assertDatabaseMissing($this->getFullTableName(Attribute::class), ['id' => $remaining->id]);
});

it('returns a not found error when adding an option to an attribute deleted in another tab', function (?string $swatchType): void {
    $select = Attribute::factory()->create(['type' => 'select', 'swatch_type' => $swatchType]);

    $this->deleteJson(route('admin.catalog.attributes.delete', $select->id))->assertOk();

    $this->postJson(route('admin.catalog.attributes.options.store', $select->id), [
        'code'    => 'qa_stale_option',
        'locales' => ['en_US' => ['label' => 'Stale option']],
    ])
        ->assertNotFound()
        ->assertExactJson(['message' => trans('admin::app.catalog.attributes.record-not-found')]);

    $this->assertDatabaseMissing($this->getFullTableName(AttributeOption::class), ['code' => 'qa_stale_option']);
})->with([null, 'color', 'image']);

it('returns not found instead of a server error for a non numeric attribute id on the option routes', function (): void {
    $this->postJson('admin/catalog/attributes/abc/options/create', ['code' => 'qa_stale_option'])->assertNotFound();
});
