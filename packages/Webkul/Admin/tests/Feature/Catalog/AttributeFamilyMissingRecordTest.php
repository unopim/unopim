<?php

use Illuminate\Support\Str;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Product\Models\VariantStructure;
use Webkul\Product\Models\VariantStructureAxis;

beforeEach(function (): void {
    $this->loginAsAdmin();

    $this->family = AttributeFamily::factory()->create(['code' => 'qa_stale_fam_'.Str::random(6)]);

    $this->notFound = trans('admin::app.catalog.families.family-not-found');
});

/**
 * Delete the family through the real endpoint, the way another tab would.
 */
function deleteFamilyInAnotherTab(AttributeFamily $family): void
{
    test()->deleteJson(route('admin.catalog.families.delete', $family->id))->assertOk();
}

/**
 * Create a one-level variant structure on a select axis of the given family.
 */
function staleFamilyVariantStructure(AttributeFamily $family): VariantStructure
{
    $axis = Attribute::factory()->create(['code' => 'qa_stale_axis_'.Str::random(6), 'type' => 'select']);

    $factory = AttributeFamily::factory();

    $factory->linkAttributeGroupToFamily($family);

    $family->refresh();

    $factory->linkAttributesToFamily($family, $axis);

    $structure = VariantStructure::create([
        'attribute_family_id' => $family->id,
        'code'                => 'qa_stale_vs_'.Str::random(6),
        'name'                => 'Stale structure',
        'levels'              => 1,
    ]);

    VariantStructureAxis::create([
        'variant_structure_id' => $structure->id,
        'attribute_id'         => $axis->id,
        'level'                => 'level_1',
        'position'             => 0,
    ]);

    return $structure;
}

it('redirects to the families listing with an error when editing a family deleted in another tab', function (): void {
    deleteFamilyInAnotherTab($this->family);

    $this->get(route('admin.catalog.families.edit', $this->family->id))
        ->assertRedirect(route('admin.catalog.families.index'))
        ->assertSessionHas('error', $this->notFound);
});

it('redirects to the families listing with an error when updating a family deleted in another tab', function (): void {
    deleteFamilyInAnotherTab($this->family);

    $this->put(route('admin.catalog.families.update', $this->family->id), [
        'code' => $this->family->code,
    ])
        ->assertRedirect(route('admin.catalog.families.index'))
        ->assertSessionHas('error', $this->notFound);

    $this->assertDatabaseMissing('attribute_families', ['id' => $this->family->id]);
});

it('shows the not found error when the stale edit page is saved through the ajax form', function (): void {
    deleteFamilyInAnotherTab($this->family);

    $this->post(route('admin.catalog.families.update', $this->family->id), [
        '_method' => 'PUT',
        'code'    => $this->family->code,
    ], ['Accept' => 'application/json', 'X-Ajax-Form' => 'true'])
        ->assertUnprocessable()
        ->assertExactJson(['message' => $this->notFound]);

    $this->assertDatabaseMissing('attribute_families', ['id' => $this->family->id]);
});

it('shows the not found flash on the families listing when a stale edit link is followed', function (): void {
    deleteFamilyInAnotherTab($this->family);

    $this->followingRedirects()
        ->get(route('admin.catalog.families.edit', $this->family->id), ['X-Ajax-Nav' => 'true'])
        ->assertOk()
        ->assertSee(json_encode($this->notFound), false)
        ->assertDontSee('No query results');
});

it('returns a not found error when deleting a family already deleted in another tab', function (): void {
    deleteFamilyInAnotherTab($this->family);

    $this->deleteJson(route('admin.catalog.families.delete', $this->family->id))
        ->assertNotFound()
        ->assertJsonPath('message', $this->notFound);
});

it('returns a not found error when loading the groups of a family deleted in another tab', function (): void {
    deleteFamilyInAnotherTab($this->family);

    $this->getJson(route('admin.catalog.families.groups', $this->family->id))
        ->assertNotFound()
        ->assertJsonPath('message', $this->notFound);

    $this->getJson(route('admin.catalog.families.group-attributes', [$this->family->id, 1]))
        ->assertNotFound()
        ->assertJsonPath('message', $this->notFound);
});

it('returns a not found error when loading the variant structures of a family deleted in another tab', function (): void {
    deleteFamilyInAnotherTab($this->family);

    $this->getJson(route('admin.catalog.families.variant-structures.index', $this->family->id))
        ->assertNotFound()
        ->assertJsonPath('message', $this->notFound);

    $this->getJson(route('admin.catalog.families.variant-structures.index', [$this->family->id, 'datagrid' => 1]))
        ->assertNotFound()
        ->assertJsonPath('message', $this->notFound);
});

it('returns a not found error when saving or deleting a variant structure of a family deleted in another tab', function (): void {
    $structure = staleFamilyVariantStructure($this->family);

    deleteFamilyInAnotherTab($this->family);

    $this->putJson(route('admin.catalog.families.variant-structures.save', $this->family->id), ['structures' => []])
        ->assertNotFound()
        ->assertJsonPath('message', $this->notFound);

    $this->deleteJson(route('admin.catalog.families.variant-structures.delete', [$this->family->id, $structure->id]))
        ->assertNotFound()
        ->assertJsonPath('message', $this->notFound);
});

it('redirects to the families listing with an error when opening a variant structure of a family deleted in another tab', function (): void {
    $structure = staleFamilyVariantStructure($this->family);

    deleteFamilyInAnotherTab($this->family);

    $this->get(route('admin.catalog.families.variant-structures.edit', [$this->family->id, $structure->id]))
        ->assertRedirect(route('admin.catalog.families.index'))
        ->assertSessionHas('error', $this->notFound);
});

it('returns a not found error when deleting a variant structure already deleted in another tab', function (): void {
    $structure = staleFamilyVariantStructure($this->family);

    $deleteUrl = route('admin.catalog.families.variant-structures.delete', [$this->family->id, $structure->id]);

    $this->deleteJson($deleteUrl)->assertOk();

    $this->deleteJson($deleteUrl)
        ->assertNotFound()
        ->assertJsonPath('message', trans('admin::app.catalog.families.variant-structure-not-found'));
});

it('redirects to the variants tab with an error when opening a variant structure deleted in another tab', function (): void {
    $structure = staleFamilyVariantStructure($this->family);

    $this->deleteJson(route('admin.catalog.families.variant-structures.delete', [$this->family->id, $structure->id]))->assertOk();

    $this->get(route('admin.catalog.families.variant-structures.edit', [$this->family->id, $structure->id]))
        ->assertRedirect(route('admin.catalog.families.edit', [$this->family->id, 'variants' => 1]))
        ->assertSessionHas('error', trans('admin::app.catalog.families.variant-structure-not-found'));
});

it('returns a not found error when saving a variant structure deleted in another tab', function (): void {
    $structure = staleFamilyVariantStructure($this->family);

    $axisCode = $structure->axes()->first()->attribute->code;

    $this->deleteJson(route('admin.catalog.families.variant-structures.delete', [$this->family->id, $structure->id]))->assertOk();

    $this->putJson(route('admin.catalog.families.variant-structures.save', $this->family->id), [
        'structure' => [
            'id'         => $structure->id,
            'code'       => $structure->code,
            'name'       => 'Renamed',
            'levels'     => 1,
            'axes'       => ['level_1' => [$axisCode], 'level_2' => []],
            'placements' => ['common' => [], 'sub_parent' => [], 'variant' => []],
        ],
    ])
        ->assertNotFound()
        ->assertJsonPath('message', trans('admin::app.catalog.families.variant-structure-not-found'));

    $this->assertDatabaseMissing('variant_structures', ['id' => $structure->id]);
});

it('returns not found instead of a server error for a non numeric group or variant structure id', function (): void {
    $this->getJson('admin/catalog/attribute-families/edit/'.$this->family->id.'/groups/abc/attributes')->assertNotFound();

    $this->get('admin/catalog/attribute-families/edit/'.$this->family->id.'/variant-structures/abc/edit')->assertNotFound();

    $this->deleteJson('admin/catalog/attribute-families/edit/'.$this->family->id.'/variant-structures/abc')->assertNotFound();
});
