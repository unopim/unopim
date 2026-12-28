<?php

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Attribute\Models\AttributeGroup;

it('loads all group codes in one query and preserves each family mapping', function (bool $listing): void {
    config(['api.structure_cache.enabled' => false]);

    $headers = $this->getAuthenticationHeaders();
    $family = AttributeFamily::factory()->create();
    $other = AttributeFamily::factory()->create();
    $shared = AttributeGroup::factory()->create();
    $first = AttributeGroup::factory()->create();
    $attribute = Attribute::factory()->create();

    $family->familyGroups()->attach($shared, ['position' => 2]);
    $family->familyGroups()->attach($first, ['position' => 1]);
    $other->familyGroups()->attach($shared, ['position' => 3]);
    $family->attributeFamilyGroupMappings()->firstOrFail()->customAttributes()->attach($attribute, ['position' => 4]);

    $url = $listing
        ? route('admin.api.families.index', [
            'filters' => json_encode(['code' => [['operator' => 'IN', 'value' => [$family->code, $other->code]]]]),
        ])
        : route('admin.api.families.get', ['code' => $family->code]);

    $table = DB::connection()->getQueryGrammar()->wrapTable('attribute_groups');
    $queries = 0;

    DB::listen(function (QueryExecuted $query) use ($table, &$queries): void {
        if (str_contains($query->sql, $table)) {
            $queries++;
        }
    });

    $response = $this->withHeaders($headers)->getJson($url)->assertOk();
    $families = collect($listing ? $response->json('data') : [$response->json()])->keyBy('code');

    expect($families[$family->code]['attribute_groups'])->toEqual([
        ['code' => $first->code, 'position' => 1, 'custom_attributes' => [['code' => $attribute->code, 'position' => 4]]],
        ['code' => $shared->code, 'position' => 2, 'custom_attributes' => []],
    ]);

    if ($listing) {
        expect($families[$other->code]['attribute_groups'])->toEqual([
            ['code' => $shared->code, 'position' => 3, 'custom_attributes' => []],
        ]);
    }

    expect($queries)->toBe(1);
})->with(['family list' => true, 'single family' => false]);
