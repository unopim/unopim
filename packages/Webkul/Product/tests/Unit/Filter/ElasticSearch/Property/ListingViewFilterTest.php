<?php

use Illuminate\Database\Query\Builder;
use Webkul\ElasticSearch\ElasticSearchQuery;
use Webkul\ElasticSearch\Enums\FilterOperators;
use Webkul\Product\Contracts\ListingView;
use Webkul\Product\Filter\ElasticSearch\Property\ListingViewFilter;

beforeEach(function (): void {
    config(['elasticsearch.enabled' => true]);
});

function listingViewClauses(mixed $value, FilterOperators $operator = FilterOperators::IN): array
{
    $query = new ElasticSearchQuery;

    $filter = new ListingViewFilter;
    $filter->setQueryManager($query);

    $filter->applyPropertyFilter('listing_view', $operator, $value);

    return $query->build()['query']['constant_score']['filter']['bool']['filter'] ?? [];
}

it('keeps only products without a parent on the top level view', function () {
    $clauses = listingViewClauses(['top_level']);

    expect($clauses)->toBe([[
        'bool' => [
            'should'               => [['bool' => ['must_not' => [['exists' => ['field' => 'parent_id']]]]]],
            'minimum_should_match' => 1,
        ],
    ]]);
});

it('keeps only simple products on the sellable view', function () {
    $clauses = listingViewClauses(['sellable']);

    expect($clauses[0]['bool']['should'])->toBe([['terms' => ['type' => ['simple']]]]);
});

it('matches either view when both are selected', function () {
    $clauses = listingViewClauses(['top_level', 'sellable', 'top_level']);

    expect($clauses)->toHaveCount(1)
        ->and($clauses[0]['bool']['should'])->toHaveCount(2)
        ->and($clauses[0]['bool']['minimum_should_match'])->toBe(1);
});

it('adds no clause for an unknown view or an unsupported operator', function () {
    expect(listingViewClauses(['everything']))->toBe([])
        ->and(listingViewClauses([['nested']]))->toBe([])
        ->and(listingViewClauses(['top_level'], FilterOperators::CONTAINS))->toBe([]);
});

it('rejects a property it does not support', function () {
    $filter = new ListingViewFilter;
    $filter->setQueryManager(new ElasticSearchQuery);

    $filter->applyPropertyFilter('type', FilterOperators::IN, ['top_level']);
})->throws(InvalidArgumentException::class);

it('uses the clause of a view registered by a package', function () {
    config(['product_listing_views.disabled' => ListingViewFilterTestDisabledView::class]);

    expect(listingViewClauses(['disabled'])[0]['bool']['should'])->toBe([['term' => ['status' => 0]]]);
});

class ListingViewFilterTestDisabledView implements ListingView
{
    public function label(): string
    {
        return 'Disabled';
    }

    public function hint(): string
    {
        return 'Disabled products';
    }

    public function applyToDatabase(Builder $query, string $table): void
    {
        $query->where("$table.status", 0);
    }

    public function elasticSearchClause(): array
    {
        return ['term' => ['status' => 0]];
    }
}
