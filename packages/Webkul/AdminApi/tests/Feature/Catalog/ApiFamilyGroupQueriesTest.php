<?php

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Attribute\Models\AttributeGroup;

it('batches family group and attribute translations without changing the family payload', function (bool $listing): void {
    config(['api.structure_cache.enabled' => false]);

    $headers = $this->getAuthenticationHeaders();
    $family = AttributeFamily::factory()->create();
    $other = AttributeFamily::factory()->create();
    $shared = AttributeGroup::factory()->create();
    $first = AttributeGroup::factory()->create(['name' => 'Details']);
    $title = Attribute::factory()->create(['type' => 'text', 'name' => 'Product title']);
    $image = Attribute::factory()->create(['type' => 'image']);
    $family->update(['title_attribute_id' => $title->id, 'image_attribute_id' => $image->id]);
    $labels = $family->translations()->pluck('name', 'locale')->all();

    $family->familyGroups()->attach($shared, ['position' => 2]);
    $family->familyGroups()->attach($first, ['position' => 1]);
    $other->familyGroups()->attach($shared, ['position' => 3]);
    $family->attributeFamilyGroupMappings()->firstOrFail()->customAttributes()->attach([
        $image->id => ['position' => 4],
        $title->id => ['position' => 1],
    ]);

    $url = $listing
        ? route('admin.api.families.index', [
            'filters' => json_encode(['code' => [['operator' => 'IN', 'value' => [$family->code, $other->code]]]]),
        ])
        : route('admin.api.families.get', ['code' => $family->code]);

    $grammar = DB::connection()->getQueryGrammar();
    $queries = [
        $grammar->wrapTable('attribute_groups')             => 0,
        $grammar->wrapTable('attribute_group_translations') => 0,
        $grammar->wrapTable('attribute_translations')       => 0,
    ];

    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        foreach (array_keys($queries) as $table) {
            if (str_contains($query->sql, $table)) {
                $queries[$table]++;
            }
        }
    });

    $response = $this->withHeaders($headers)->getJson($url)->assertOk();
    $families = collect($listing ? $response->json('data') : [$response->json()])->keyBy('code');

    expect($families[$family->code])->toEqual([
        'code'             => $family->code,
        'labels'           => $labels,
        'attribute_groups' => [
            [
                'code'              => $first->code,
                'position'          => 1,
                'custom_attributes' => [
                    ['code' => $title->code, 'position' => 1],
                    ['code' => $image->code, 'position' => 4],
                ],
            ],
            ['code' => $shared->code, 'position' => 2, 'custom_attributes' => []],
        ],
        'title_attribute' => $title->code,
        'image_attribute' => $image->code,
    ]);

    if ($listing) {
        expect($families[$other->code]['attribute_groups'])->toEqual([
            ['code' => $shared->code, 'position' => 3, 'custom_attributes' => []],
        ]);
    }

    foreach ($queries as $table => $count) {
        expect($count)->toBe(1, "Expected one query for {$table}");
    }
})->with(['family list' => true, 'single family' => false]);
