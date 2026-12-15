<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Webkul\Attribute\Models\AttributeGroup;

beforeEach(function (): void {
    $this->loginAsAdmin();

    $this->group = AttributeGroup::factory()->create(['code' => 'qa_stale_group_'.Str::random(6)]);

    $this->deleteJson(route('admin.catalog.attribute.groups.delete', $this->group->id))->assertOk();

    $this->notFound = trans('admin::app.catalog.attribute-groups.record-not-found');
});

it('redirects to the groups listing with an error when editing a group deleted in another tab', function (): void {
    $this->get(route('admin.catalog.attribute.groups.edit', $this->group->id))
        ->assertRedirect(route('admin.catalog.attribute.groups.index'))
        ->assertSessionHas('error', $this->notFound);
});

it('redirects to the groups listing with an error when updating a group deleted in another tab', function (): void {
    $this->put(route('admin.catalog.attribute.groups.update', $this->group->id), [
        'code'  => $this->group->code,
        'en_US' => ['name' => 'Stale'],
    ])
        ->assertRedirect(route('admin.catalog.attribute.groups.index'))
        ->assertSessionHas('error', $this->notFound);

    $this->assertDatabaseMissing('attribute_groups', ['id' => $this->group->id]);
});

it('shows the not found error when the stale edit page is saved through the ajax form', function (): void {
    $this->post(route('admin.catalog.attribute.groups.update', $this->group->id), [
        '_method' => 'PUT',
        'code'    => $this->group->code,
        'en_US'   => ['name' => 'Stale'],
    ], ['Accept' => 'application/json', 'X-Ajax-Form' => 'true'])
        ->assertNotFound()
        ->assertExactJson(['message' => $this->notFound]);

    $this->assertDatabaseMissing('attribute_groups', ['id' => $this->group->id]);
});

it('returns a not found error when deleting a group already deleted in another tab', function (): void {
    $this->deleteJson(route('admin.catalog.attribute.groups.delete', $this->group->id))
        ->assertNotFound()
        ->assertJsonPath('message', $this->notFound);
});

it('returns a translated error instead of the exception text when deleting a group fails', function (): void {
    $group = AttributeGroup::factory()->create();

    Event::listen('catalog.attribute.group.delete.before', fn (): never => throw new RuntimeException('raw exception text'));

    $this->deleteJson(route('admin.catalog.attribute.groups.delete', $group->id))
        ->assertInternalServerError()
        ->assertExactJson(['message' => trans('admin::app.catalog.attribute-groups.delete-failed')]);

    $this->assertDatabaseHas('attribute_groups', ['id' => $group->id]);
});
