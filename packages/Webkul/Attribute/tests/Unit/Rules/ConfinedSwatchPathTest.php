<?php

use Webkul\Attribute\Rules\ConfinedSwatchPath;

/**
 * Run the swatch path rule and report whether it failed.
 */
function swatchPathFails(?string $value, ?string $swatchType): bool
{
    $failed = false;

    (new ConfinedSwatchPath(null, $swatchType))->validate('swatch_value', $value, function () use (&$failed): object {
        $failed = true;

        return new class
        {
            public function translate(): static
            {
                return $this;
            }
        };
    });

    return $failed;
}

it('rejects a path outside the swatch directory', function (string $value): void {
    expect(swatchPathFails($value, 'image'))->toBeTrue();
})->with([
    'another directory' => 'private/secrets.txt',
    'traversal'         => 'attribute_option/../.env',
    'backslash'         => 'attribute_option\\a.png',
    'bare filename'     => 'logo.png',
    'second path'       => 'attribute_option/a.png,private/x.txt',
]);

it('accepts paths inside the swatch directory', function (string $value): void {
    expect(swatchPathFails($value, 'image'))->toBeFalse();
})->with([
    'single' => 'attribute_option/a.png',
    'list'   => 'attribute_option/a.png, attribute_option/b.png',
]);

it('accepts a colour and empty values', function (?string $value): void {
    expect(swatchPathFails($value, 'color'))->toBeFalse();
})->with(['#ff0000', 'red', '', null]);

it('still rejects a path-like value on a colour swatch', function (): void {
    expect(swatchPathFails('private/x.txt', 'color'))->toBeTrue();
});
