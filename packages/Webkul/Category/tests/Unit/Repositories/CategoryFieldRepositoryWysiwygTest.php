<?php

use Webkul\Category\Models\CategoryField;
use Webkul\Category\Repositories\CategoryFieldRepository;

dataset('non textarea types', ['text', 'boolean', 'select', 'date', 'image']);

it('creates a textarea field with wysiwyg on', function (): void {
    $field = app(CategoryFieldRepository::class)->create([
        'code'           => 'repo_wysiwyg_textarea',
        'type'           => 'textarea',
        'section'        => 'left',
        'enable_wysiwyg' => 1,
    ]);

    expect((bool) $field->fresh()->enable_wysiwyg)->toBeTrue();
});

it('creates a field that is not a textarea with wysiwyg off', function (string $type): void {
    $field = app(CategoryFieldRepository::class)->create([
        'code'           => 'repo_wysiwyg_'.$type,
        'type'           => $type,
        'section'        => 'left',
        'enable_wysiwyg' => 1,
    ]);

    expect((bool) $field->fresh()->enable_wysiwyg)->toBeFalse();
})->with('non textarea types');

it('turns wysiwyg on for a textarea field on update', function (): void {
    $field = CategoryField::factory()->create(['type' => 'textarea', 'enable_wysiwyg' => 0]);

    app(CategoryFieldRepository::class)->update(['enable_wysiwyg' => 1], $field->id);

    expect((bool) $field->fresh()->enable_wysiwyg)->toBeTrue();
});

it('keeps wysiwyg off for a field that is not a textarea on update', function (string $type): void {
    $field = CategoryField::factory()->create(['type' => $type, 'enable_wysiwyg' => 0]);

    app(CategoryFieldRepository::class)->update(['enable_wysiwyg' => 1], $field->id);

    expect((bool) $field->fresh()->enable_wysiwyg)->toBeFalse();
})->with('non textarea types');

it('clears a wysiwyg flag stored on a field that is not a textarea when it is next updated', function (): void {
    $field = CategoryField::factory()->create(['type' => 'text', 'enable_wysiwyg' => 1]);

    app(CategoryFieldRepository::class)->update(['position' => 4], $field->id);

    $field->refresh();

    expect((bool) $field->enable_wysiwyg)->toBeFalse()
        ->and((int) $field->position)->toBe(4);
});

it('keeps the wysiwyg flag of a textarea field when an update leaves it out', function (): void {
    $field = CategoryField::factory()->create(['type' => 'textarea', 'enable_wysiwyg' => 1]);

    app(CategoryFieldRepository::class)->update(['position' => 4], $field->id);

    expect((bool) $field->fresh()->enable_wysiwyg)->toBeTrue();
});
