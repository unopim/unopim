<?php

use Illuminate\Testing\TestResponse;
use Webkul\DataGrid\DataGrid;
use Webkul\Product\Models\Product;
use Webkul\User\Tests\Concerns\UserAssertions;

use function Pest\Laravel\getJson;

uses(UserAssertions::class);

beforeEach(function (): void {
    $this->loginAsAdmin();
});

function gridRequest(array $query): TestResponse
{
    return getJson(route('admin.settings.roles.index', $query), [
        'X-Requested-With' => 'XMLHttpRequest',
    ]);
}

function gridPage(array $pagination): TestResponse
{
    return gridRequest(['pagination' => $pagination]);
}

it('rejects page sizes outside the supported range', function (int|string $perPage): void {
    gridPage(['per_page' => $perPage, 'page' => 1])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('pagination.per_page');
})->with([0, -5, 'abc']);

it('clamps an oversized page size instead of rejecting it', function (int $perPage): void {
    gridPage(['per_page' => $perPage, 'page' => 1])
        ->assertOk()
        ->assertJsonPath('meta.per_page', max(DataGrid::PER_PAGE_OPTIONS));
})->with([51, 100, 100000]);

it('rejects invalid page numbers', function (int|string $page): void {
    gridPage(['per_page' => 10, 'page' => $page])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('pagination.page');
})->with([0, -1, 'abc']);

it('caps the offset a page number can reach', function (int $perPage): void {
    $response = gridPage(['per_page' => $perPage, 'page' => PHP_INT_MAX])->assertOk();

    expect(($response->json('meta.current_page') - 1) * $perPage)
        ->toBeLessThanOrEqual(DataGrid::MAX_PAGE_OFFSET)
        ->toBeGreaterThan(DataGrid::MAX_PAGE_OFFSET - $perPage);
})->with(DataGrid::PER_PAGE_OPTIONS);

it('accepts every page size the UI offers', function (int $perPage): void {
    gridPage(['per_page' => $perPage, 'page' => 1])->assertOk();
})->with(DataGrid::PER_PAGE_OPTIONS);

it('still works without pagination parameters', function (): void {
    gridRequest([])->assertOk();
});

it('rejects a sort direction other than asc or desc', function (): void {
    gridRequest(['sort' => ['column' => 'id', 'order' => 'sideways']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('sort.order');
});

it('rejects a scalar filter value and an export without a format', function (): void {
    gridRequest(['filters' => ['id' => 1]])->assertUnprocessable()->assertJsonValidationErrors('filters.id');

    gridRequest(['export' => 1])->assertUnprocessable()->assertJsonValidationErrors('format');
});

it('ignores an unknown sort column instead of failing', function (): void {
    gridRequest(['sort' => ['column' => 'no_such_column', 'order' => 'asc']])->assertOk();
});

it('ignores productIds on a non-product grid', function (): void {
    gridRequest(['productIds' => [1]])->assertOk();
});

function productGridRequest(array $query): TestResponse
{
    return getJson(route('admin.catalog.products.index', $query), [
        'X-Requested-With' => 'XMLHttpRequest',
    ]);
}

it('ignores an unknown sort column on the product grid instead of failing', function (): void {
    productGridRequest(['sort' => ['column' => 'no_such_column', 'order' => 'asc']])->assertOk();
});

it('clamps an oversized page size on the product grid', function (): void {
    productGridRequest(['pagination' => ['per_page' => 100000, 'page' => 1]])
        ->assertOk()
        ->assertJsonPath('meta.per_page', max(DataGrid::PER_PAGE_OPTIONS));
});

it('narrows the product grid to the given productIds', function (): void {
    config(['elasticsearch.enabled' => false]);

    $kept = Product::factory()->simple()->create(['sku' => 'scope-kept']);
    Product::factory()->simple()->create(['sku' => 'scope-other']);

    $skus = collect(productGridRequest(['productIds' => [$kept->id]])->assertOk()->json('records'))->pluck('sku');

    expect($skus->all())->toBe(['scope-kept']);
});

it('caps the offset a page number can reach on the product grid', function (): void {
    config(['elasticsearch.enabled' => false]);

    productGridRequest(['pagination' => ['per_page' => 50, 'page' => PHP_INT_MAX]])
        ->assertOk()
        ->assertJsonPath('meta.current_page', intdiv(DataGrid::MAX_PAGE_OFFSET, 50) + 1);
});
