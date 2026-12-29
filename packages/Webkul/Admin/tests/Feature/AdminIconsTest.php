<?php

use Symfony\Component\Finder\Finder;

it('only uses icons defined in the admin stylesheet', function (): void {
    $css = file_get_contents(base_path('packages/Webkul/Admin/src/Resources/assets/css/app.css'));

    preg_match_all('/\.(icon-[a-z0-9-]+)::?before\s*\{\s*content\s*:\s*["\x27][^"\x27]+["\x27]/', $css, $defined);
    $defined[1][] = 'icon-mask';

    // The installer ships its own stylesheet and icon font.
    $files = Finder::create()
        ->files()
        ->in(base_path('packages/Webkul/*/src'))
        ->notPath('node_modules')
        ->notPath('Resources/lang')
        ->filter(fn (SplFileInfo $file): bool => ! str_contains($file->getPathname(), '/Webkul/Installer/'))
        ->name('*.php');

    $missing = [];

    foreach ($files as $file) {
        // Skips image paths (images/icon-x.svg) and component props (icon-position="left").
        preg_match_all('/(?<![\w\/-])icon-[a-z][a-z0-9-]*+(?![.=])/', $file->getContents(), $used);

        foreach (array_diff(array_unique($used[0]), $defined[1]) as $icon) {
            $missing[] = $icon.' in '.$file->getRelativePathname();
        }
    }

    expect($missing)->toBe([]);
});
