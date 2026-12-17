<?php

use Webkul\Category\Models\CategoryField;

beforeEach(function (): void {
    $this->loginAsAdmin();

    $this->categoryField = CategoryField::factory()->create(['code' => 'qa_stale_cf', 'type' => 'text', 'status' => 0]);
});

it('returns a not found error when mass deleting only category fields already deleted in another tab', function (): void {
    $this->deleteJson(route('admin.catalog.category_fields.delete', $this->categoryField->id))->assertOk();

    $this->postJson(route('admin.catalog.category_fields.mass_delete'), [
        'indices' => [$this->categoryField->id],
    ])
        ->assertNotFound()
        ->assertJsonPath('message', trans('admin::app.catalog.category_fields.record-not-found'));
});

it('deletes the remaining category fields when a mass delete also selects one already deleted in another tab', function (): void {
    $remaining = CategoryField::factory()->create();

    $this->deleteJson(route('admin.catalog.category_fields.delete', $this->categoryField->id))->assertOk();

    $this->postJson(route('admin.catalog.category_fields.mass_delete'), [
        'indices' => [$this->categoryField->id, $remaining->id],
    ])
        ->assertOk()
        ->assertJsonPath('message', trans('admin::app.catalog.category_fields.index.datagrid.mass-delete-partial', ['count' => 1]));

    $this->assertDatabaseMissing($this->getFullTableName(CategoryField::class), ['id' => $remaining->id]);
});

it('returns a can not be deleted error when a mass delete selects the protected field and one already deleted in another tab', function (): void {
    $protected = CategoryField::where('code', CategoryField::NON_DELETABLE_FIELD_CODE)->firstOrFail();

    $this->deleteJson(route('admin.catalog.category_fields.delete', $this->categoryField->id))->assertOk();

    $this->postJson(route('admin.catalog.category_fields.mass_delete'), [
        'indices' => [$this->categoryField->id, $protected->id],
    ])
        ->assertBadRequest()
        ->assertJsonPath('message', trans('admin::app.catalog.category_fields.index.datagrid.mass-delete-failed'));

    $this->assertDatabaseHas($this->getFullTableName(CategoryField::class), ['id' => $protected->id]);
});

it('returns a not found error when mass updating only category fields already deleted in another tab', function (): void {
    $this->deleteJson(route('admin.catalog.category_fields.delete', $this->categoryField->id))->assertOk();

    $this->postJson(route('admin.catalog.category_fields.mass_update'), [
        'indices' => [$this->categoryField->id],
        'value'   => 1,
    ])
        ->assertNotFound()
        ->assertJsonPath('message', trans('admin::app.catalog.category_fields.record-not-found'));

    $this->assertDatabaseMissing($this->getFullTableName(CategoryField::class), ['id' => $this->categoryField->id]);
});

it('updates the remaining category fields when a mass update also selects one already deleted in another tab', function (): void {
    $remaining = CategoryField::factory()->create(['status' => 0]);

    $this->deleteJson(route('admin.catalog.category_fields.delete', $this->categoryField->id))->assertOk();

    $this->postJson(route('admin.catalog.category_fields.mass_update'), [
        'indices' => [$this->categoryField->id, $remaining->id],
        'value'   => 1,
    ])
        ->assertOk()
        ->assertJsonPath('message', trans('admin::app.catalog.category_fields.index.datagrid.mass-update-partial', ['count' => 1]));

    $this->assertDatabaseHas($this->getFullTableName(CategoryField::class), ['id' => $remaining->id, 'status' => 1]);
});

it('returns a not found error when deleting a category field already deleted in another tab', function (): void {
    $this->deleteJson(route('admin.catalog.category_fields.delete', $this->categoryField->id))->assertOk();

    $this->deleteJson(route('admin.catalog.category_fields.delete', $this->categoryField->id))
        ->assertNotFound()
        ->assertJsonPath('message', trans('admin::app.catalog.category_fields.record-not-found'));
});

it('returns a not found error when loading the options of a category field deleted in another tab', function (): void {
    $this->deleteJson(route('admin.catalog.category_fields.delete', $this->categoryField->id))->assertOk();

    $this->getJson(route('admin.catalog.category_fields.options', $this->categoryField->id))
        ->assertNotFound()
        ->assertJsonPath('message', trans('admin::app.catalog.category_fields.record-not-found'));
});

it('redirects to the category fields listing with an error when editing a field deleted in another tab', function (): void {
    $this->deleteJson(route('admin.catalog.category_fields.delete', $this->categoryField->id))->assertOk();

    $this->get(route('admin.catalog.category_fields.edit', $this->categoryField->id))
        ->assertRedirect(route('admin.catalog.category_fields.index'))
        ->assertSessionHas('error', trans('admin::app.catalog.category_fields.record-not-found'));
});

it('returns a not found error when saving the edit form of a field deleted in another tab', function (): void {
    $this->deleteJson(route('admin.catalog.category_fields.delete', $this->categoryField->id))->assertOk();

    $this->putJson(route('admin.catalog.category_fields.update', $this->categoryField->id), [
        'code'    => 'qa_stale_cf',
        'type'    => 'text',
        'status'  => 1,
        'section' => 'left',
    ])
        ->assertNotFound()
        ->assertJsonPath('message', trans('admin::app.catalog.category_fields.record-not-found'));

    $this->assertDatabaseMissing($this->getFullTableName(CategoryField::class), ['code' => 'qa_stale_cf']);
});

it('returns not found for a non-numeric category field id', function (): void {
    $this->get('admin/catalog/category-fields/edit/abc')->assertNotFound();
});
