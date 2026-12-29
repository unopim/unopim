<?php

use Webkul\Core\Models\CoreConfig;
use Webkul\Core\Repositories\CoreConfigRepository;

beforeEach(function (): void {
    config()->set('core', [
        [
            'key'    => 'test.first',
            'fields' => [['name' => 'value', 'type' => 'text'], ['name' => 'items', 'type' => 'multiselect']],
        ],
        [
            'key'    => 'test.second',
            'fields' => [['name' => 'value', 'type' => 'text']],
        ],
    ]);
});

it('flattens only the submitted group on each call', function (): void {
    $repository = app(CoreConfigRepository::class);

    expect($repository->recursiveArray(['first' => ['value' => 'one']], 'test'))
        ->toBe(['test.first.value' => 'one'])
        ->and($repository->recursiveArray(['second' => ['value' => 'two']], 'test'))
        ->toBe(['test.second.value' => 'two']);
});

it('does not write the values of an earlier save again on the next save', function (): void {
    $repository = app(CoreConfigRepository::class);

    $repository->create(['test' => ['first' => ['value' => 'one']]]);

    CoreConfig::query()->where('code', 'test.first.value')->delete();

    $repository->create(['test' => ['second' => ['value' => 'two']]]);

    $this->assertDatabaseHas('core_config', ['code' => 'test.second.value', 'value' => 'two']);
    $this->assertDatabaseMissing('core_config', ['code' => 'test.first.value']);
});

it('preserves scalar siblings of array fields in either order', function (bool $reverse): void {
    $fields = ['items' => ['a', 'b'], 'value' => 'one'];

    $values = app(CoreConfigRepository::class)->recursiveArray(['first' => $reverse ? array_reverse($fields) : $fields], 'test');

    expect($values)->toEqual(['test.first.items' => ['a', 'b'], 'test.first.value' => 'one']);
})->with([true, false]);

it('keeps system settings multiselect values under the declared field code', function (): void {
    config()->set('system_settings', [['key' => 'options.general', 'fields' => [['name' => 'items', 'type' => 'multiselect']]]]);

    expect(app(CoreConfigRepository::class)->recursiveArray(['general' => ['items' => ['a', 'b']]], 'options'))
        ->toBe(['options.general.items' => ['a', 'b']]);
});
