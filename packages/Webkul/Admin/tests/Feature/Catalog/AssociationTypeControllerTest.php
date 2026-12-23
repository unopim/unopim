<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Webkul\Admin\Http\Requests\AssociationTypeRequest;
use Webkul\Core\Repositories\LocaleRepository;
use Webkul\Product\Models\AssociationType;
use Webkul\Product\Models\AssociationTypeField;
use Webkul\Product\Repositories\AssociationTypeRepository;

/**
 * Labels are optional per locale; the label a request reads back is the one for the requested
 * locale — which is whatever the install enabled, not necessarily en_US.
 *
 * @return array<string, array{name: string}>
 */
function associationTypeNames(string $name): array
{
    return app(LocaleRepository::class)->getActiveLocales()
        ->mapWithKeys(fn ($locale) => [$locale->code => ['name' => $name]])
        ->all();
}

function createAssociationType(array $overrides = []): AssociationType
{
    return app(AssociationTypeRepository::class)->create(array_merge([
        'code'            => 'test_association_'.uniqid(),
        'status'          => 1,
        'position'        => 1,
        'is_user_defined' => 1,
        'en_US'           => ['name' => 'Test Association'],
    ], $overrides));
}

it('should return the association type datagrid', function () {
    $this->loginAsAdmin();

    $associationType = createAssociationType();

    $response = $this->withHeaders([
        'X-Requested-With' => 'XMLHttpRequest',
    ])->json('GET', route('admin.catalog.association_types.index'));

    $response->assertStatus(200);

    $data = $response->json();

    $this->assertArrayHasKey('records', $data);
    $this->assertArrayHasKey('columns', $data);

    $this->assertDatabaseHas($this->getFullTableName(AssociationType::class), [
        'id'   => $associationType->id,
        'code' => $associationType->code,
    ]);
});

it('should show validation errors when creating an association type without required fields', function () {
    $this->loginAsAdmin();

    $this->post(route('admin.catalog.association_types.store'))
        ->assertRedirect()
        ->assertInvalid('code');
});

it('should show a validation error when creating an association type with a not-allowed code', function () {
    $this->loginAsAdmin();

    $data = [
        'code'   => 'type',
        'status' => 1,
        'en_US'  => ['name' => 'Type'],
    ];

    $this->post(route('admin.catalog.association_types.store'), $data)
        ->assertRedirect()
        ->assertInvalid('code');

    $this->assertDatabaseMissing($this->getFullTableName(AssociationType::class), ['code' => 'type']);
});

it('should create an association type with fields successfully', function () {
    $this->loginAsAdmin();

    $data = [
        'code'     => 'spare_parts_'.uniqid(),
        'status'   => 1,
        'position' => 1,
        'en_US'    => ['name' => 'Spare Parts'],
        'fields'   => [
            [
                'code'    => 'note',
                'type'    => 'text',
                'status'  => 1,
                'en_US'   => ['name' => 'Note'],
            ],
        ],
    ];

    $response = $this->post(route('admin.catalog.association_types.store'), $data);

    $this->assertDatabaseHas($this->getFullTableName(AssociationType::class), [
        'code'            => $data['code'],
        'is_user_defined' => 1,
    ]);

    $associationType = AssociationType::where('code', $data['code'])->firstOrFail();

    $response->assertRedirect(route('admin.catalog.association_types.edit', $associationType->id));
    $response->assertSessionHas('success');

    $this->assertDatabaseHas($this->getFullTableName(AssociationTypeField::class), [
        'association_type_id' => $associationType->id,
        'code'                => 'note',
        'type'                => 'text',
    ]);
});

it('should reject creating an association type with duplicate field codes with a validation error, not a 500', function () {
    $this->loginAsAdmin();

    $data = [
        'code'     => 'dup_code_test_'.uniqid(),
        'status'   => 1,
        'position' => 1,
        'en_US'    => ['name' => 'Duplicate Code Test'],
        'fields'   => [
            [
                'code'    => 'note',
                'type'    => 'text',
                'status'  => 1,
                'en_US'   => ['name' => 'Note'],
            ],
            [
                'code'    => 'note',
                'type'    => 'text',
                'status'  => 1,
                'en_US'   => ['name' => 'Note Duplicate'],
            ],
        ],
    ];

    $this->post(route('admin.catalog.association_types.store'), $data)
        ->assertRedirect()
        ->assertInvalid(['fields.1.code']);

    $this->assertDatabaseMissing($this->getFullTableName(AssociationType::class), ['code' => $data['code']]);

    $this->assertDatabaseMissing($this->getFullTableName(AssociationTypeField::class), ['code' => 'note']);
});

it('should create an association type when field codes are all distinct', function () {
    $this->loginAsAdmin();

    $data = [
        'code'     => 'distinct_code_test_'.uniqid(),
        'status'   => 1,
        'position' => 1,
        'en_US'    => ['name' => 'Distinct Code Test'],
        'fields'   => [
            [
                'code'    => 'note',
                'type'    => 'text',
                'status'  => 1,
                'en_US'   => ['name' => 'Note'],
            ],
            [
                'code'    => 'remark',
                'type'    => 'text',
                'status'  => 1,
                'en_US'   => ['name' => 'Remark'],
            ],
        ],
    ];

    $response = $this->post(route('admin.catalog.association_types.store'), $data);

    $associationType = AssociationType::where('code', $data['code'])->firstOrFail();

    $response->assertRedirect(route('admin.catalog.association_types.edit', $associationType->id));
    $response->assertSessionHas('success');

    $this->assertDatabaseHas($this->getFullTableName(AssociationTypeField::class), [
        'association_type_id' => $associationType->id,
        'code'                => 'note',
    ]);

    $this->assertDatabaseHas($this->getFullTableName(AssociationTypeField::class), [
        'association_type_id' => $associationType->id,
        'code'                => 'remark',
    ]);
});

it('should reject creating an association type when a fields entry omits code or type', function () {
    $this->loginAsAdmin();

    $data = [
        'code'     => 'bypass_test_'.uniqid(),
        'status'   => 1,
        'position' => 1,
        'en_US'    => ['name' => 'Bypass Test'],
        'fields'   => [
            [
                'status'  => 1,
                'en_US'   => ['name' => 'No Code Field'],
            ],
        ],
    ];

    $this->post(route('admin.catalog.association_types.store'), $data)
        ->assertRedirect()
        ->assertInvalid(['fields.0.code', 'fields.0.type']);

    $this->assertDatabaseMissing($this->getFullTableName(AssociationType::class), ['code' => $data['code']]);

    $this->assertDatabaseMissing($this->getFullTableName(AssociationTypeField::class), ['code' => '']);
});

it('converts the create redirect into a json redirect_url for an ajax-form submit', function () {
    $this->loginAsAdmin();

    $data = [
        'code'   => 'ajax_type_'.uniqid(),
        'status' => 1,
        'en_US'  => ['name' => 'Ajax Type'],
    ];

    $response = $this->withHeader('X-Ajax-Form', 'true')
        ->post(route('admin.catalog.association_types.store'), $data)
        ->assertOk();

    $associationType = AssociationType::where('code', $data['code'])->firstOrFail();

    $response->assertJson([
        'redirect_url' => route('admin.catalog.association_types.edit', $associationType->id),
    ]);
});

it('should update the association type successfully', function () {
    $this->loginAsAdmin();

    $associationType = createAssociationType();

    $updatedData = [
        'status'   => 0,
        'position' => 5,
    ] + associationTypeNames('Updated Name');

    $this->put(route('admin.catalog.association_types.update', $associationType->id), $updatedData)
        ->assertRedirect(route('admin.catalog.association_types.edit', $associationType->id));

    $this->assertDatabaseHas($this->getFullTableName(AssociationType::class), [
        'id'       => $associationType->id,
        'status'   => 0,
        'position' => 5,
    ]);
});

it('should update when only some locales carry a label', function () {
    $this->loginAsAdmin();

    $associationType = createAssociationType();

    $locales = app(LocaleRepository::class)->getActiveLocales();

    $names = $locales->mapWithKeys(fn ($locale, $index) => [
        $locale->code => ['name' => $index === 0 ? 'Only First Locale' : ''],
    ])->all();

    $this->put(route('admin.catalog.association_types.update', $associationType->id), [
        'status'   => 1,
        'position' => 1,
    ] + $names)
        ->assertRedirect(route('admin.catalog.association_types.edit', $associationType->id))
        ->assertSessionHasNoErrors();
});

it('should not change the code or is_user_defined of a default association type on update', function () {
    $this->loginAsAdmin();

    // Reuse the type seeded by the Task 5 default-types migration instead of
    // inserting a duplicate row (code is unique).
    $default = AssociationType::where('code', 'related_products')->firstOrFail();

    $this->put(route('admin.catalog.association_types.update', $default->id), [
        'code'            => 'hijacked_code',
        'is_user_defined' => 1,
        'status'          => 1,
    ] + associationTypeNames('Related Products Updated'))
        ->assertRedirect(route('admin.catalog.association_types.edit', $default->id));

    $this->assertDatabaseHas($this->getFullTableName(AssociationType::class), [
        'id'              => $default->id,
        'code'            => 'related_products',
        'is_user_defined' => 0,
    ]);
});

it('should delete a user-defined association type successfully', function () {
    $this->loginAsAdmin();

    $associationType = createAssociationType(['is_user_defined' => 1]);

    $this->delete(route('admin.catalog.association_types.delete', $associationType->id))
        ->assertOk();

    $this->assertDatabaseMissing($this->getFullTableName(AssociationType::class), ['id' => $associationType->id]);
});

it('should not delete a default association type and should return an error', function () {
    $this->loginAsAdmin();

    $default = createAssociationType(['code' => 'up_sells_test', 'is_user_defined' => 0]);

    $this->delete(route('admin.catalog.association_types.delete', $default->id))
        ->assertBadRequest();

    $this->assertDatabaseHas($this->getFullTableName(AssociationType::class), ['id' => $default->id]);
});

it('should mass delete user-defined association types successfully', function () {
    $this->loginAsAdmin();

    $ids = collect(range(1, 3))->map(fn () => createAssociationType(['is_user_defined' => 1])->id)->toArray();

    $this->post(route('admin.catalog.association_types.mass_delete'), ['indices' => $ids])
        ->assertOk();

    foreach ($ids as $id) {
        $this->assertDatabaseMissing($this->getFullTableName(AssociationType::class), ['id' => $id]);
    }
});

it('should not mass delete default association types', function () {
    $this->loginAsAdmin();

    $default = createAssociationType(['code' => 'cross_sells_test', 'is_user_defined' => 0]);

    $this->post(route('admin.catalog.association_types.mass_delete'), ['indices' => [$default->id]])
        ->assertBadRequest();

    $this->assertDatabaseHas($this->getFullTableName(AssociationType::class), ['id' => $default->id]);
});

it('should delete only the user-defined association type in a mixed massDestroy batch and keep the default type', function () {
    $this->loginAsAdmin();

    $default = createAssociationType(['code' => 'mixed_default_test', 'is_user_defined' => 0]);
    $userDefined = createAssociationType(['is_user_defined' => 1]);

    $this->post(route('admin.catalog.association_types.mass_delete'), [
        'indices' => [$default->id, $userDefined->id],
    ])->assertOk();

    $this->assertDatabaseHas($this->getFullTableName(AssociationType::class), ['id' => $default->id]);
    $this->assertDatabaseMissing($this->getFullTableName(AssociationType::class), ['id' => $userDefined->id]);
});

it('returns a localized 404 without delete events for stale association types', function (bool $mass): void {
    $this->loginAsAdmin();
    $id = createAssociationType()->id;
    $this->deleteJson(route('admin.catalog.association_types.delete', $id))->assertOk();

    Event::fake(['catalog.association_type.delete.before', 'catalog.association_type.delete.after']);

    $response = $mass
        ? $this->postJson(route('admin.catalog.association_types.mass_delete'), ['indices' => [(string) $id]])
        : $this->deleteJson(route('admin.catalog.association_types.delete', $id));

    $response->assertNotFound()
        ->assertExactJson(['message' => trans('admin::app.catalog.association_types.record-not-found')]);

    Event::assertNotDispatched('catalog.association_type.delete.before');
    Event::assertNotDispatched('catalog.association_type.delete.after');
})->with(['single' => false, 'mass' => true]);

it('deletes only remaining user-defined association types and reports skipped selections', function (bool $missingFirst): void {
    $this->loginAsAdmin();
    $missing = createAssociationType()->id;
    $protected = createAssociationType(['is_user_defined' => 0]);
    $remaining = createAssociationType();
    $this->deleteJson(route('admin.catalog.association_types.delete', $missing))->assertOk();

    Event::fake(['catalog.association_type.delete.before', 'catalog.association_type.delete.after']);

    $ids = [$missing, $protected->id, $remaining->id];

    $this->postJson(route('admin.catalog.association_types.mass_delete'), [
        'indices' => $missingFirst ? $ids : array_reverse($ids),
    ])->assertOk()->assertExactJson([
        'message' => trans('admin::app.catalog.association_types.index.datagrid.mass-delete-partial', ['count' => 2]),
    ]);

    Event::assertDispatchedTimes('catalog.association_type.delete.before', 1);
    Event::assertDispatchedTimes('catalog.association_type.delete.after', 1);
    $this->assertModelMissing($remaining);
    $this->assertModelExists($protected);
})->with(['missing first' => true, 'missing last' => false]);

it('returns a localized 404 when no association types match the delete filter', function (): void {
    $this->loginAsAdmin();

    $this->postJson(route('admin.catalog.association_types.mass_delete'), [
        'select_all' => true,
        'filters'    => ['code' => [uniqid('missing_')]],
    ])->assertNotFound()->assertExactJson(['message' => trans('admin::app.catalog.association_types.record-not-found')]);
});

it('requires delete permissions before looking up association types', function (): void {
    $this->loginWithPermissions('custom', ['catalog.association_types']);
    $type = createAssociationType();

    $this->deleteJson(route('admin.catalog.association_types.delete', $type->id))->assertForbidden();
    $this->postJson(route('admin.catalog.association_types.mass_delete'), ['indices' => [$type->id]])->assertForbidden();

    $this->assertModelExists($type);
});

it('rejects invalid association type IDs before deleting valid selections', function (): void {
    $this->loginAsAdmin();
    $type = createAssociationType();

    $this->postJson(route('admin.catalog.association_types.mass_delete'), ['indices' => [$type->id, 'invalid']])
        ->assertUnprocessable()->assertJsonValidationErrors('indices.1');

    $this->assertModelExists($type);
});

it('deletes a repeated association type ID only once', function (): void {
    $this->loginAsAdmin();
    $type = createAssociationType();
    Event::fake(['catalog.association_type.delete.before', 'catalog.association_type.delete.after']);

    $this->postJson(route('admin.catalog.association_types.mass_delete'), ['indices' => [$type->id, (string) $type->id]])
        ->assertOk()->assertExactJson(['message' => trans('admin::app.catalog.association_types.index.datagrid.mass-delete-success')]);

    Event::assertDispatchedTimes('catalog.association_type.delete.before', 1);
    Event::assertDispatchedTimes('catalog.association_type.delete.after', 1);
    $this->assertModelMissing($type);
});

it('rolls back failed association type deletes without leaking exception details', function (): void {
    $this->loginAsAdmin();
    $type = createAssociationType();

    Event::listen('catalog.association_type.delete.after', function (): void {
        throw new RuntimeException('Internal listener details');
    });

    $this->postJson(route('admin.catalog.association_types.mass_delete'), ['indices' => [$type->id]])
        ->assertInternalServerError()
        ->assertExactJson(['message' => trans('admin::app.components.datagrid.index.action-failed')]);

    $this->assertModelExists($type);
});

it('should mass update the status of association types', function () {
    $this->loginAsAdmin();

    $ids = collect(range(1, 2))->map(fn () => createAssociationType(['status' => 1])->id)->toArray();

    $this->post(route('admin.catalog.association_types.mass_update'), ['indices' => $ids, 'value' => 0])
        ->assertOk();

    foreach ($ids as $id) {
        $this->assertDatabaseHas($this->getFullTableName(AssociationType::class), ['id' => $id, 'status' => 0]);
    }
});

it('returns 404 without dispatching update events when the selected association type has been deleted', function (): void {
    $this->loginAsAdmin();
    $id = createAssociationType()->id;
    $this->deleteJson(route('admin.catalog.association_types.delete', $id))->assertOk();

    Event::fake(['catalog.association_type.update.before', 'catalog.association_type.update.after']);

    $this->post(route('admin.catalog.association_types.mass_update'), [
        'indices' => [(string) $id],
        'value'   => '1',
    ])->assertNotFound()
        ->assertExactJson(['message' => trans('admin::app.catalog.association_types.record-not-found')]);

    Event::assertNotDispatched('catalog.association_type.update.before');
    Event::assertNotDispatched('catalog.association_type.update.after');
    $this->assertDatabaseMissing($this->getFullTableName(AssociationType::class), ['id' => $id]);
});

it('updates association types on either side of a deleted selection and reports the skipped count', function (): void {
    $this->loginAsAdmin();
    $first = createAssociationType(['status' => 0]);
    $deleted = createAssociationType();
    $last = createAssociationType(['status' => 0]);
    $this->deleteJson(route('admin.catalog.association_types.delete', $deleted->id))->assertOk();

    $this->postJson(route('admin.catalog.association_types.mass_update'), [
        'indices' => [$first->id, $deleted->id, $last->id],
        'value'   => 1,
    ])->assertOk()
        ->assertJsonPath('message', trans('admin::app.catalog.association_types.index.datagrid.mass-update-partial', ['count' => 1]));

    expect((int) $first->refresh()->status)->toBe(1)
        ->and((int) $last->refresh()->status)->toBe(1);
});

it('denies status changes without the association type mass update permission', function (): void {
    $this->loginWithPermissions('custom', ['catalog.association_types']);
    $type = createAssociationType(['status' => 0]);

    $this->postJson(route('admin.catalog.association_types.mass_update'), [
        'indices' => [$type->id],
        'value'   => 1,
    ])->assertForbidden();

    expect((int) $type->refresh()->status)->toBe(0);
});

it('rejects invalid association type statuses before updating any records', function (): void {
    $this->loginAsAdmin();
    $type = createAssociationType(['status' => 0]);

    $this->postJson(route('admin.catalog.association_types.mass_update'), [
        'indices' => [$type->id],
        'value'   => 2,
    ])->assertUnprocessable()->assertJsonValidationErrors('value');

    expect((int) $type->refresh()->status)->toBe(0);
});

it('rolls back a failed status update and keeps exception details out of the response', function (): void {
    $this->loginAsAdmin();
    $type = createAssociationType(['status' => 0]);
    Event::listen('catalog.association_type.update.after', function (): void {
        throw new RuntimeException('Internal listener details');
    });

    $this->postJson(route('admin.catalog.association_types.mass_update'), [
        'indices' => [$type->id],
        'value'   => 1,
    ])->assertInternalServerError()
        ->assertExactJson(['message' => trans('admin::app.components.datagrid.index.action-failed')]);

    expect((int) $type->refresh()->status)->toBe(0);
});

it('creates a type from a code-only modal submit and redirects to its edit page', function () {
    $this->loginAsAdmin();

    $code = 'code_only_'.uniqid();

    $this->post(route('admin.catalog.association_types.store'), ['code' => $code])
        ->assertRedirect();

    $associationType = AssociationType::where('code', $code)->firstOrFail();

    $this->post(route('admin.catalog.association_types.store'), ['code' => $code.'_b'])
        ->assertRedirect(route(
            'admin.catalog.association_types.edit',
            AssociationType::where('code', $code.'_b')->firstOrFail()->id
        ));

    $this->assertDatabaseHas($this->getFullTableName(AssociationType::class), [
        'id'              => $associationType->id,
        'code'            => $code,
        'status'          => 1,
        'is_user_defined' => 1,
    ]);

    expect($associationType->position)->toBeGreaterThan(0);
});

it('seeds the requested-locale label to the code when the modal sends no label', function () {
    $this->loginAsAdmin();

    $code = 'seed_label_'.uniqid();

    $this->post(route('admin.catalog.association_types.store'), ['code' => $code])
        ->assertRedirect();

    $associationType = AssociationType::where('code', $code)->firstOrFail();

    expect($associationType->translate(core()->getRequestedLocaleCode())?->name)->toBe($code);
});

it('no longer requires a label when creating an association type', function () {
    $this->loginAsAdmin();

    $this->post(route('admin.catalog.association_types.store'), ['code' => 'no_label_'.uniqid()])
        ->assertValid('en_US.name');
});

it('auto-increments position so a new type sorts after existing ones', function () {
    $this->loginAsAdmin();

    createAssociationType(['position' => 7]);

    $code = 'auto_pos_'.uniqid();

    $this->post(route('admin.catalog.association_types.store'), ['code' => $code])
        ->assertRedirect();

    expect(AssociationType::where('code', $code)->firstOrFail()->position)->toBeGreaterThan(7);
});

it('no longer exposes a full-page create route', function () {
    expect(fn () => route('admin.catalog.association_types.create'))
        ->toThrow(RouteNotFoundException::class);
});

it('renders the create modal with a locale-aware name field and a code field on the index page', function () {
    $this->loginAsAdmin();

    $localeCode = core()->getRequestedLocaleCode();

    $response = $this->get(route('admin.catalog.association_types.index'));

    $response->assertStatus(200);
    $response->assertSee(trans('admin::app.catalog.association_types.create.title'), false);
    $response->assertSee('name="'.$localeCode.'[name]"', false);
    $response->assertSee('name="code"', false);
});

it('persists the submitted requested-locale name instead of seeding it from the code', function () {
    $this->loginAsAdmin();

    $code = 'named_type_'.uniqid();

    $this->post(route('admin.catalog.association_types.store'), [
        'code'                            => $code,
        core()->getRequestedLocaleCode()  => ['name' => 'Spare Parts'],
    ])->assertRedirect();

    $associationType = AssociationType::where('code', $code)->firstOrFail();

    expect($associationType->translate(core()->getRequestedLocaleCode())?->name)->toBe('Spare Parts');
});

it('searches active association types by name and code for the product-edit picker', function () {
    $this->loginAsAdmin();

    $match = createAssociationType(['code' => 'spare_parts_kit_'.uniqid(), 'en_US' => ['name' => 'Spare Parts Kit']]);
    $byCode = createAssociationType(['code' => 'zzcodehit_'.uniqid(), 'en_US' => ['name' => 'Nothing Alike']]);
    $miss = createAssociationType(['code' => 'unrelated_'.uniqid(), 'en_US' => ['name' => 'Totally Different']]);

    $byName = $this->json('GET', route('admin.catalog.association_types.search', ['query' => 'Spare Parts']))->assertOk();
    $names = collect($byName->json('data'))->pluck('code');
    expect($names)->toContain($match->code)->and($names)->not->toContain($miss->code);

    $codeHit = $this->json('GET', route('admin.catalog.association_types.search', ['query' => 'zzcodehit']))->assertOk();
    expect(collect($codeHit->json('data'))->pluck('code'))->toContain($byCode->code);
});

it('excludes disabled association types from the picker search', function () {
    $this->loginAsAdmin();

    $disabled = createAssociationType(['code' => 'disabled_pick_'.uniqid(), 'status' => 0, 'en_US' => ['name' => 'Hidden Type']]);

    $response = $this->json('GET', route('admin.catalog.association_types.search', ['query' => 'Hidden Type']))->assertOk();

    expect(collect($response->json('data'))->pluck('code'))->not->toContain($disabled->code);
});

it('returns association types with their active field definitions in the picker payload', function () {
    $this->loginAsAdmin();

    $code = 'picker_fields_'.uniqid();

    $this->post(route('admin.catalog.association_types.store'), [
        'code'   => $code,
        'fields' => [
            ['code' => 'note', 'type' => 'text', 'status' => 1] + associationTypeNames('Note'),
        ],
    ] + associationTypeNames('With Fields'))->assertRedirect();

    $response = $this->json('GET', route('admin.catalog.association_types.search', ['query' => 'With Fields']))->assertOk();

    $type = collect($response->json('data'))->firstWhere('code', $code);

    expect($type)->not->toBeNull()
        ->and($type['name'])->toBe('With Fields')
        ->and(collect($type['fields'])->pluck('code'))->toContain('note');
});

it('should render the edit page with the reusable field-builder component', function () {
    $this->loginAsAdmin();

    $associationType = createAssociationType();

    $response = $this->get(route('admin.catalog.association_types.edit', $associationType->id));

    $response->assertStatus(200);

    // The field-builder component renders the "Type" field-select label
    // (borrowed from the category field form) for every field row.
    $response->assertSee(trans('admin::app.catalog.category_fields.create.type'), false);

    // Every association-field type option (sourced from
    // `config('association_field_types')`) must be present in the type dropdown.
    $response->assertSee(trans('admin::app.catalog.attributes.create.text'), false);
    $response->assertSee(trans('admin::app.catalog.attributes.create.boolean'), false);

    $response->assertSee(trans('admin::app.catalog.association_types.fields.add-field-btn'), false);
});

it('should render the edit page with the quantity field prefilled', function () {
    $this->loginAsAdmin();

    $data = [
        'code'     => 'edit_prefill_'.uniqid(),
        'status'   => 1,
        'position' => 1,
        'en_US'    => ['name' => 'Edit Prefill'],
        'fields'   => [
            [
                'code'    => 'quantity',
                'type'    => 'text',
                'status'  => 1,
                'en_US'   => ['name' => 'Quantity'],
            ],
        ],
    ];

    $this->post(route('admin.catalog.association_types.store'), $data);

    $associationType = AssociationType::where('code', $data['code'])->firstOrFail();

    $response = $this->get(route('admin.catalog.association_types.edit', $associationType->id));

    $response->assertStatus(200);

    // The `quantity` field's code is embedded server-side in the field-builder's
    // initial Vue data payload, so it must be present in the raw HTML response.
    $response->assertSee('quantity', false);
    $response->assertSee($associationType->code, false);
});

it('should not render the update button on the association type history tab', function () {
    $this->loginAsAdmin();

    $associationType = createAssociationType();

    $this->get(route('admin.catalog.association_types.edit', $associationType->id))
        ->assertStatus(200)
        ->assertSee(trans('admin::app.catalog.association_types.edit.save-btn'), false);

    $this->get(route('admin.catalog.association_types.edit', $associationType->id).'?history=1')
        ->assertStatus(200)
        ->assertDontSee(trans('admin::app.catalog.association_types.edit.save-btn'), false);
});

it('should not render the display section control in the association type field form', function () {
    $this->loginAsAdmin();

    $associationType = createAssociationType();

    $content = $this->get(route('admin.catalog.association_types.edit', $associationType->id))
        ->assertStatus(200)
        ->getContent();

    expect(substr_count($content, 'name="section"'))->toBe(0);
});

it('searches association types case-insensitively by name and code', function () {
    $this->loginAsAdmin();

    $match = createAssociationType([
        'code'  => 'zzcasehit_'.uniqid(),
        'en_US' => ['name' => 'Related Products'],
    ]);

    DB::enableQueryLog();

    $byName = $this->json('GET', route('admin.catalog.association_types.search', ['query' => 'related']))->assertOk();

    $sql = collect(DB::getQueryLog())->pluck('query')->implode(' ');

    DB::disableQueryLog();

    expect($sql)->not->toContain(' LIKE ');

    expect(collect($byName->json('data'))->pluck('code'))->toContain($match->code);

    $byCode = $this->json('GET', route('admin.catalog.association_types.search', ['query' => 'ZZCASEHIT']))->assertOk();

    expect(collect($byCode->json('data'))->pluck('code'))->toContain($match->code);
});

it('updates an association type with untranslated locale labels and never leaks the raw locale key', function () {
    $this->loginAsAdmin();

    $code = 'locale_label_'.uniqid();

    $this->post(route('admin.catalog.association_types.store'), ['code' => $code])->assertRedirect();

    $associationType = AssociationType::where('code', $code)->firstOrFail();

    $payload = ['position' => 1, 'status' => 1];

    foreach (app(LocaleRepository::class)->getActiveLocales() as $locale) {
        $payload[$locale->code] = ['name' => ''];
    }

    $this->put(route('admin.catalog.association_types.update', $associationType->id), $payload)
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $attributes = app(AssociationTypeRequest::class)->attributes();

    foreach (app(LocaleRepository::class)->getActiveLocales() as $locale) {
        expect($attributes)->toHaveKey($locale->code.'.name');
        expect($attributes[$locale->code.'.name'])->toContain($locale->code);
    }
});

it('mass updates only the association types matching the filters when all matching are selected', function () {
    $this->loginAsAdmin();

    $matching = collect(range(1, 3))->map(fn (int $i) => createAssociationType(['code' => 'selall_match_'.$i, 'status' => 0])->id)->all();
    $other = createAssociationType(['code' => 'selall_other', 'status' => 0])->id;

    $this->postJson(route('admin.catalog.association_types.mass_update'), [
        'select_all' => 1,
        'filters'    => ['code' => ['selall_match_']],
        'value'      => 1,
    ])->assertOk();

    expect(AssociationType::whereIn('id', $matching)->where('status', 1)->count())->toBe(3)
        ->and((int) AssociationType::find($other)->status)->toBe(0);
});

it('mass deletes only the user defined association types matching the filters when all matching are selected', function () {
    $this->loginAsAdmin();

    $matching = collect(range(1, 3))->map(fn (int $i) => createAssociationType(['code' => 'seldel_match_'.$i])->id)->all();
    $system = createAssociationType(['code' => 'seldel_match_system', 'is_user_defined' => 0])->id;
    $other = createAssociationType(['code' => 'seldel_other'])->id;

    $this->postJson(route('admin.catalog.association_types.mass_delete'), [
        'select_all' => 1,
        'filters'    => ['code' => ['seldel_match_']],
    ])->assertOk();

    expect(AssociationType::whereIn('id', $matching)->count())->toBe(0)
        ->and(AssociationType::whereIn('id', [$system, $other])->count())->toBe(2);
});

it('still requires an id list on association type mass actions when all matching are not selected', function () {
    $this->loginAsAdmin();

    $this->postJson(route('admin.catalog.association_types.mass_delete'), [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('indices');

    $this->postJson(route('admin.catalog.association_types.mass_update'), ['value' => 1])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('indices');
});
