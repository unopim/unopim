<?php

use Illuminate\Support\Facades\DB;
use Webkul\Admin\Http\Controllers\Catalog\Options\AjaxOptionsController;
use Webkul\Core\Eloquent\Repository;

use function Pest\Laravel\get;

beforeEach(function (): void {
    $this->loginAsAdmin();
});

it('allows extensions to resolve additional option sources', function (): void {
    $this->app->bind(AjaxOptionsController::class, ExtendedOptionsController::class);

    $this->getJson(route('admin.catalog.options.fetch-all', ['entity_name' => 'custom_attributes']))
        ->assertOk()
        ->assertJsonStructure(['options', 'page', 'lastPage', 'total']);
});

it('rejects unsupported option sources', function (string $key, string|array $value): void {
    get(route('admin.catalog.options.fetch-all', [$key => $value]), ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$key]);
})->with([
    'unknown entity'   => ['entityName', 'unknown'],
    'legacy parameter' => ['entity_name', 'unknown'],
    'array input'      => ['entityName', ['attributes']],
    'zero string'      => ['entityName', '0'],
]);

it('returns an empty options page when the entity name is missing', function (): void {
    get(route('admin.catalog.options.fetch-all'), ['Accept' => 'application/json'])
        ->assertOk()
        ->assertExactJson(['options' => [], 'page' => 1, 'lastPage' => 1]);
});

// Contract + N+1 regression for AjaxOptionsController::getOptions (powers searchable multiselects).
it('returns translated attribute options with the paginated envelope', function (): void {
    $response = get(
        route('admin.catalog.options.fetch-all', ['entityName' => 'attributes']),
        ['Accept' => 'application/json']
    )->assertOk();

    $options = $response->json('options');

    expect($options)->toBeArray()->not->toBeEmpty()
        ->and($response->json('total'))->toBeGreaterThan(0)
        ->and($response->json('page'))->toBe(1)
        ->and($response->json('lastPage'))->toBeGreaterThanOrEqual(1);

    foreach ($options as $option) {
        expect($option)->toHaveKeys(['id', 'code', 'label'])
            ->and($option['label'])->toBeString()->not->toBe('');
    }
});

it('formats an options page without an N+1 translation load', function (): void {
    $countFor = function (int $perPage): int {
        $queries = 0;
        $listener = function () use (&$queries): void {
            $queries++;
        };

        DB::listen($listener);

        get(
            route('admin.catalog.options.fetch-all', ['entityName' => 'attributes', 'perPage' => $perPage]),
            ['Accept' => 'application/json']
        )->assertOk();

        return $queries;
    };

    $countFor(5);

    $small = $countFor(5);
    $large = $countFor(40);

    // Eager loading makes the query count independent of page size. Under the old
    // lazy-per-row behaviour a 40-row page would fire ~35 more queries than a 5-row page.
    expect($large - $small)->toBeLessThanOrEqual(2);
});

class ExtendedOptionsController extends AjaxOptionsController
{
    /**
     * Expose an extension-defined alias for the attribute repository.
     */
    protected function getRepository(string $entityName): Repository
    {
        return $entityName === 'custom_attributes'
            ? $this->attributeRepository
            : parent::getRepository($entityName);
    }
}
