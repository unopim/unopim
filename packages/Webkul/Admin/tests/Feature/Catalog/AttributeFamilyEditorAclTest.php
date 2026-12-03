<?php

use Illuminate\Support\Str;
use Webkul\Attribute\Models\AttributeFamily;

beforeEach(function (): void {
    $this->family = AttributeFamily::factory()->create(['code' => 'qa_acl_family_'.Str::random(6)]);
});

it('forbids reading a family\'s groups without the family edit permission', function (): void {
    $this->loginWithPermissions(permissions: ['dashboard']);

    $this->getJson(route('admin.catalog.families.groups', $this->family->id))->assertForbidden();
});

it('forbids reading a family group\'s attributes without the family edit permission', function (): void {
    $this->loginWithPermissions(permissions: ['dashboard']);

    $this->getJson(route('admin.catalog.families.group-attributes', [$this->family->id, 1]))->assertForbidden();
});

it('allows reading a family\'s groups and group attributes with the family edit permission', function (): void {
    $this->loginWithPermissions(permissions: ['dashboard', 'catalog', 'catalog.families', 'catalog.families.edit']);

    $this->getJson(route('admin.catalog.families.groups', $this->family->id))->assertOk();

    $this->getJson(route('admin.catalog.families.group-attributes', [$this->family->id, 1]))->assertOk();
});
