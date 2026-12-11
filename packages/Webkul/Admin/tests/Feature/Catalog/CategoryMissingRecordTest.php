<?php

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Event;
use Webkul\Category\Models\Category;

beforeEach(function (): void {
    $this->withoutMiddleware(PreventRequestForgery::class);

    $this->loginAsAdmin();
});

/**
 * Create a category, delete it and return its id.
 */
function deletedCategoryId(): int
{
    $category = Category::factory()->create();

    $category->delete();

    return $category->id;
}

it('returns 404 when updating a category that no longer exists', function (array $data): void {
    Event::fake(['catalog.category.update.before']);

    $this->put(route('admin.catalog.categories.update', deletedCategoryId()), $data)
        ->assertNotFound();

    Event::assertNotDispatched('catalog.category.update.before');
})->with([
    'without parent' => [['locale' => 'en_US']],
    'with parent'    => [['locale' => 'en_US', 'parent_id' => 1]],
]);

it('returns 404 when deleting a category that no longer exists', function (): void {
    $this->delete(route('admin.catalog.categories.delete', deletedCategoryId()))
        ->assertNotFound();
});
