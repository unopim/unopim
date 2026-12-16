<?php

it('fails a test on a deprecation raised by first-party code', function (): void {
    expect(fn (): bool => trigger_error('first-party deprecation', E_USER_DEPRECATED))
        ->toThrow(ErrorException::class, 'first-party deprecation');
});

it('leaves a deprecation raised outside the first-party code to Laravel', function (): void {
    $file = tempnam(sys_get_temp_dir(), 'deprecation');

    file_put_contents($file, "<?php trigger_error('outside deprecation', E_USER_DEPRECATED);");

    try {
        expect(fn (): mixed => require $file)->not->toThrow(ErrorException::class);
    } finally {
        unlink($file);
    }
});

it('ignores a first-party deprecation silenced with the error control operator', function (): void {
    expect(fn (): bool => @trigger_error('silenced deprecation', E_USER_DEPRECATED))
        ->not->toThrow(ErrorException::class);
});
