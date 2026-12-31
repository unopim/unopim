<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function makeImageZip(array $entries): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'imgzip').'.zip';

    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

    foreach ($entries as $name => $content) {
        $zip->addFromString($name, $content);
    }

    $zip->close();

    return new UploadedFile($path, 'payload.zip', 'application/zip', null, true);
}

$onePixelPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');

it('does not extract script/executable files from an imported image zip', function () use ($onePixelPng) {
    $this->loginWithPermissions(permissions: ['data_transfer', 'data_transfer.imports.edit']);

    $zip = makeImageZip([
        'evil.svg'   => '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(1)</script></svg>',
        'evil.html'  => '<html><body><script>alert(document.cookie)</script></body></html>',
        'evil.php'   => '<?php echo "pwned"; ?>',
        'evil.phtml' => '<?php echo "pwned"; ?>',
        'good.png'   => $onePixelPng,
    ]);

    $path = $this->post(route('admin.settings.data_transfer.imports.upload_images_zip'), [
        'images_zip' => $zip,
    ])->json('path');

    expect($path)->not->toBeNull();

    foreach (['evil.svg', 'evil.html', 'evil.php', 'evil.phtml'] as $dangerous) {
        expect(Storage::disk('public')->exists($path.'/'.$dangerous))->toBeFalse();
    }

    Storage::disk('public')->deleteDirectory($path);
});

it('does not extract active image content disguised with a raster extension', function () {
    $this->loginWithPermissions(permissions: ['data_transfer', 'data_transfer.imports.edit']);

    $zip = makeImageZip([
        'disguised.png' => '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(document.domain)"></svg>',
    ]);

    $response = $this->post(route('admin.settings.data_transfer.imports.upload_images_zip'), [
        'images_zip' => $zip,
    ]);

    $path = $response->json('path');

    expect(Storage::disk('public')->exists($path.'/disguised.png'))->toBeFalse()
        ->and($response->json('files_count'))->toBe(0);

    Storage::disk('public')->deleteDirectory($path);
});

it('still extracts legitimate image files from an imported zip', function () use ($onePixelPng) {
    $this->loginWithPermissions(permissions: ['data_transfer', 'data_transfer.imports.edit']);

    $zip = makeImageZip([
        'product.png' => $onePixelPng,
        'evil.php'    => '<?php echo "pwned"; ?>',
    ]);

    $path = $this->post(route('admin.settings.data_transfer.imports.upload_images_zip'), [
        'images_zip' => $zip,
    ])->json('path');

    expect(Storage::disk('public')->exists($path.'/product.png'))->toBeTrue()
        ->and(Storage::disk('public')->exists($path.'/evil.php'))->toBeFalse();

    Storage::disk('public')->deleteDirectory($path);
});

it('rejects oversized zip entries to prevent memory-exhaustion DoS', function () use ($onePixelPng) {
    $this->loginWithPermissions(permissions: ['data_transfer', 'data_transfer.imports.edit']);

    config([
        'image_import.max_entry_size'        => 1024 * 1024,
        'image_import.max_compression_ratio' => 0,
    ]);

    $zip = makeImageZip([
        'huge.png' => $onePixelPng.str_repeat("\0", 2 * 1024 * 1024),
        'good.png' => $onePixelPng,
    ]);

    $response = $this->post(route('admin.settings.data_transfer.imports.upload_images_zip'), [
        'images_zip' => $zip,
    ]);

    $path = $response->json('path');

    expect(Storage::disk('public')->exists($path.'/huge.png'))->toBeFalse()
        ->and(Storage::disk('public')->exists($path.'/good.png'))->toBeTrue()
        ->and($response->json('files_count'))->toBe(1);

    Storage::disk('public')->deleteDirectory($path);
});

it('preserves subfolders so same-named images do not collide', function () use ($onePixelPng) {
    $this->loginWithPermissions(permissions: ['data_transfer', 'data_transfer.imports.edit']);

    $zip = makeImageZip([
        'a/logo.png' => $onePixelPng,
        'b/logo.png' => $onePixelPng,
    ]);

    $response = $this->post(route('admin.settings.data_transfer.imports.upload_images_zip'), [
        'images_zip' => $zip,
    ]);

    $path = $response->json('path');

    expect(Storage::disk('public')->exists($path.'/a/logo.png'))->toBeTrue()
        ->and(Storage::disk('public')->exists($path.'/b/logo.png'))->toBeTrue()
        ->and($response->json('files_count'))->toBe(2);

    Storage::disk('public')->deleteDirectory($path);
});

it('isolates same-name media uploads and restricts shared swatches to attribute editors', function () use ($onePixelPng): void {
    Storage::fake('public');
    $this->freezeTime();
    $permissions = ['data_transfer', 'data_transfer.imports.edit'];
    $swatch = 'attribute_option/colour/red/0000-red.png';
    $upload = function () use ($swatch, $onePixelPng): string {
        $zip = makeImageZip([
            $swatch                                        => $onePixelPng,
            '././attribute_option/colour/red/0001-red.png' => $onePixelPng,
            '/attribute_option/colour/red/0002-red.png'    => $onePixelPng,
            './/attribute_option/colour/red/0003-red.png'  => $onePixelPng,
            '.attribute_option/photo.png'                  => $onePixelPng,
            'product/photo.png'                            => $onePixelPng,
        ]);

        try {
            return $this->post(route('admin.settings.data_transfer.imports.upload_images_zip'), [
                'images_zip' => $zip,
            ])->assertOk()->json('path');
        } finally {
            unlink($zip->getPathname());
        }
    };

    $this->loginWithPermissions(permissions: [...$permissions, 'catalog.attributes.edit']);
    $first = $upload();
    $this->loginWithPermissions(permissions: $permissions);
    $second = $upload();

    expect($first)->not->toBe($second);
    $disk = Storage::disk('public');
    $disk->assertExists([$first.'/'.$swatch, $second.'/product/photo.png', $second.'/.attribute_option/photo.png']);
    expect($disk->allFiles($first.'/attribute_option'))->toHaveCount(4)
        ->and($disk->allFiles($second.'/attribute_option'))->toBeEmpty();
});

it('rejects archives exceeding the configured entry-count limit', function () use ($onePixelPng) {
    $this->loginWithPermissions(permissions: ['data_transfer', 'data_transfer.imports.edit']);
    config(['image_import.max_entries' => 2]);

    $zip = makeImageZip([
        'one.png'   => $onePixelPng,
        'two.png'   => $onePixelPng,
        'three.png' => $onePixelPng,
    ]);

    $this->post(route('admin.settings.data_transfer.imports.upload_images_zip'), [
        'images_zip' => $zip,
    ])->assertUnprocessable();
});

it('rejects archives exceeding the cumulative uncompressed-size limit', function () use ($onePixelPng) {
    $this->loginWithPermissions(permissions: ['data_transfer', 'data_transfer.imports.edit']);
    config([
        'image_import.max_total_size'        => strlen($onePixelPng),
        'image_import.max_compression_ratio' => 0,
    ]);

    $zip = makeImageZip([
        'one.png' => $onePixelPng,
        'two.png' => $onePixelPng,
    ]);

    $this->post(route('admin.settings.data_transfer.imports.upload_images_zip'), [
        'images_zip' => $zip,
    ])->assertUnprocessable();
});

it('rejects archives exceeding the configured compression ratio', function () use ($onePixelPng) {
    $this->loginWithPermissions(permissions: ['data_transfer', 'data_transfer.imports.edit']);
    config(['image_import.max_compression_ratio' => 1]);

    $zip = makeImageZip([
        'compressed.png' => $onePixelPng.str_repeat("\0", 4096),
    ]);

    $this->post(route('admin.settings.data_transfer.imports.upload_images_zip'), [
        'images_zip' => $zip,
    ])->assertUnprocessable();
});
