<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Webkul\Attribute\Models\Attribute;
use Webkul\DataTransfer\Helpers\Error;
use Webkul\DataTransfer\Helpers\Export;
use Webkul\DataTransfer\Helpers\Exporters\Product\Exporter;
use Webkul\DataTransfer\Helpers\Import;
use Webkul\DataTransfer\Helpers\Importers\FieldProcessor;
use Webkul\DataTransfer\Helpers\Importers\Product\Importer;
use Webkul\DataTransfer\Helpers\ProductSwatchMedia;
use Webkul\DataTransfer\Jobs\Export\File\JSONFileBuffer;
use Webkul\DataTransfer\Jobs\Export\File\LocalTemporaryFile;
use Webkul\DataTransfer\Models\JobInstances;
use Webkul\DataTransfer\Models\JobTrack;
use Webkul\DataTransfer\Models\JobTrackBatch;
use Webkul\Product\Models\Product;

/**
 * Build a product export profile with optional media and scope filters.
 */
function mediaExportJobTrack(array $filters = []): JobTrack
{
    $jobInstance = JobInstances::create([
        'code'                => 'media_export_'.uniqid(),
        'entity_type'         => 'products',
        'type'                => 'export',
        'action'              => 'export',
        'validation_strategy' => 'stop-on-errors',
        'filters'             => $filters + ['file_format' => 'Csv'],
    ]);

    return JobTrack::create([
        'state'               => Export::STATE_PROCESSING,
        'type'                => 'export',
        'action'              => 'export',
        'validation_strategy' => 'stop-on-errors',
        'job_instances_id'    => $jobInstance->id,
        'meta'                => $jobInstance->toArray(),
    ]);
}

/**
 * Run a product batch and read the rows before the final file is written.
 */
function exportMediaRows(array $products, array $filters = []): array
{
    $jobTrack = mediaExportJobTrack($filters);

    (new ReflectionProperty(Exporter::class, 'staticInitCache'))->setValue(null, null);

    $exporter = app(Exporter::class);
    $exporter->setExport($jobTrack);
    $exporter->initilize();

    $buffer = JSONFileBuffer::initialize($jobTrack);
    $exporter->setExportBuffer($buffer);

    $batch = new JobTrackBatch(['data' => array_map(fn (Product $product): array => ['id' => $product->id], $products)]);

    $exporter->prepareProducts($batch, new LocalTemporaryFile('products.csv', 'export'));

    $buffer->rewind();

    $rows = [];

    while ($buffer->valid()) {
        foreach ($buffer->current() as $row) {
            $rows[] = $row;
        }

        $buffer->next();
    }

    return $rows;
}

function mediaImportJobTrack(?string $imagesDirectory = null): JobTrack
{
    (new ReflectionProperty(FieldProcessor::class, 'pathExistsCache'))->setValue(null, []);

    return JobTrack::factory()->create([
        'action'                => Import::ACTION_APPEND,
        'images_directory_path' => $imagesDirectory,
    ]);
}

function stageImportMedia(string $imagesDirectory, string $relativePath): void
{
    Storage::disk('local')->put('public/'.$imagesDirectory.'/'.$relativePath, 'binary');

    Storage::disk('public')->put($imagesDirectory.'/'.$relativePath, 'binary');
}

function freshMediaImporter(): Importer
{
    foreach (['staticInitCache', 'staticInitCacheJobId'] as $property) {
        $reflected = new ReflectionProperty(Importer::class, $property);
        $reflected->setValue(null, null);
    }

    return resolve(Importer::class);
}

function productWithReplacedImage(): array
{
    $attribute = Attribute::factory()->create(['code' => 'media_rt_'.Str::random(8), 'type' => 'image']);

    $product = seedRequiredProductValues(Product::factory()->simple()->create());

    $product->attribute_family->attributeFamilyGroupMappings->first()?->customAttributes()?->attach($attribute);

    $uri = route('admin.catalog.products.update', $product->id);

    submitMultipartForm($uri, 'PUT', ['sku' => $product->sku], [
        'values' => ['common' => [$attribute->code => [UploadedFile::fake()->image('exported-first.jpg')]]],
    ]);

    submitMultipartForm($uri, 'PUT', ['sku' => $product->sku, 'values' => ['common' => [$attribute->code => '']]], [
        'values' => ['common' => [$attribute->code => [UploadedFile::fake()->image('exported-second.jpg')]]],
    ]);

    return [$product->refresh(), $attribute->code];
}

describe('product media export', function () {
    it('includes only selected image swatches in the media directory', function (string $type, bool $withMedia, bool $included): void {
        Storage::fake();
        $disk = Storage::fake('private');
        $attribute = Attribute::factory()->create(['type' => $type, 'swatch_type' => 'image']);
        $attribute->options()->create(['code' => 'first', 'swatch_value' => 'attribute_option/a.png, attribute_option/b.png']);
        $attribute->options()->create(['code' => 'second', 'swatch_value' => 'attribute_option/c.png']);
        $attribute->options()->create(['code' => 'unused', 'swatch_value' => 'attribute_option/unused.png']);
        $attribute->options()->create(['code' => 'invalid', 'swatch_value' => 'attribute_option/../outside.png']);

        foreach (['attribute_option/a.png', 'attribute_option/b.png', 'attribute_option/c.png', 'attribute_option/unused.png', 'outside.png'] as $path) {
            Storage::put($path, $path);
        }

        $multi = $type === 'multiselect';
        $product = Product::factory()->simple()->create([
            'values' => ['common' => [$attribute->code => $multi ? ['first', 'second', 'invalid'] : 'first']],
        ]);

        $rows = exportMediaRows([$product], [
            'with_media' => $withMedia,
            'attributes' => [$included ? $attribute->code : 'name'],
        ]);

        $expected = [];
        if ($included && $withMedia) {
            $expected = ["export/attribute_option/{$attribute->code}/first/0000-a.png", "export/attribute_option/{$attribute->code}/first/0001-b.png"];
            if ($multi) {
                $expected[] = "export/attribute_option/{$attribute->code}/second/0000-c.png";
            }
        }

        expect($disk->allFiles('export'))->toBe($expected);

        if ($included) {
            expect($rows[0][$attribute->code])->toBe($multi ? 'first, second, invalid' : 'first');
        } else {
            expect($rows[0])->not->toHaveKey($attribute->code);
        }
    })->with([
        'select'             => ['select', true, true],
        'multiselect'        => ['multiselect', true, true],
        'without media'      => ['select', false, true],
        'excluded attribute' => ['multiselect', true, false],
    ]);

    it('uses option codes for media lookup even when the row contains translated labels', function (): void {
        Storage::fake();
        $disk = Storage::fake('private');
        $channel = core()->getDefaultChannel();
        $locale = $channel->locales->first()->code;
        $image = Attribute::factory()->create(['type' => 'select', 'swatch_type' => 'image']);
        $color = Attribute::factory()->create(['type' => 'select', 'swatch_type' => 'color']);
        $option = $image->options()->create(['code' => '0', 'swatch_value' => 'attribute_option/red.png']);
        $option->translateOrNew($locale)->label = 'Crimson';
        $option->save();
        $color->options()->create(['code' => '0', 'swatch_value' => '#ff0000']);
        Storage::put('attribute_option/red.png', 'red image');

        $product = Product::factory()->simple()->create([
            'values' => ['common' => [$image->code => '0', $color->code => '0']],
        ]);
        $rows = exportMediaRows([$product], [
            'with_media' => '1',
            'use_labels' => '1',
            'channels'   => [$channel->code],
            'locales'    => [$locale],
        ]);

        expect($rows[0][$image->code])->toBe('Crimson')
            ->and($rows[0][$color->code])->toBe('0')
            ->and($disk->get("export/attribute_option/{$image->code}/0/0000-red.png"))->toBe('red image');
    });

    it('exports the image path that the last save stored', function () {
        $this->loginAsAdmin();

        Storage::fake();

        [$product, $code] = productWithReplacedImage();

        $stored = $product->values['common'][$code];

        expect($stored)->toContain('exported-second.jpg');

        $rows = exportMediaRows([$product]);

        $row = collect($rows)->firstWhere('sku', $product->sku);

        expect($row)->not->toBeNull()
            ->and($row[$code] ?? null)->toBe($stored);
    });

    it('exports an empty media column once the image is removed', function () {
        $this->loginAsAdmin();

        Storage::fake();

        [$product, $code] = productWithReplacedImage();

        submitMultipartForm(
            route('admin.catalog.products.update', $product->id),
            'PUT',
            ['sku' => $product->sku, 'values' => ['common' => [$code => '']]]
        );

        $product->refresh();

        $rows = exportMediaRows([$product]);

        $row = collect($rows)->firstWhere('sku', $product->sku);

        expect($row[$code] ?? '')->toBe('');
    });
});

describe('product media import', function () {
    it('restores numbered swatches in order when the disk lists them in reverse', function (): void {
        config(['filesystems.default' => 'private']);
        $media = Storage::fake('private');
        $disk = Storage::fake('public');
        $attribute = Attribute::factory()->create(['type' => 'select', 'swatch_type' => 'image']);
        $option = $attribute->options()->create(['code' => 'red']);
        $directory = 'import-images/test/'.ProductSwatchMedia::directory($attribute->code, 'red');
        $first = UploadedFile::fake()->image('first.png', 1, 1)->get();
        $second = UploadedFile::fake()->image('second.png', 2, 2)->get();
        $disk->put($directory.'/0000-first.png', $first);
        $disk->put($directory.'/0001-second.png', $second);

        $source = Mockery::mock($disk)->makePartial();
        $source->shouldReceive('files')->once()->with($directory)->andReturn(array_reverse($disk->files($directory)));
        Storage::set('public', $source);

        app(ProductSwatchMedia::class)->restore([$attribute->code => ['red']], [$attribute->code => $attribute], 'import-images/test');

        $paths = explode(',', $option->refresh()->swatch_value);
        expect($paths)->toHaveCount(2)
            ->and($media->get($paths[0]))->toBe($first)
            ->and($media->get($paths[1]))->toBe($second);
    });

    it('logs an oversized swatch and cleans up only its files while restoring other options', function (): void {
        config(['filesystems.default' => 'private']);
        $media = Storage::fake('private');
        $source = Storage::fake('public');
        $attribute = Attribute::factory()->create(['type' => 'select', 'swatch_type' => 'image']);
        $oversized = $attribute->options()->create(['code' => 'red', 'swatch_value' => 'attribute_option/original.png']);
        $valid = $attribute->options()->create(['code' => 'blue']);
        $image = UploadedFile::fake()->image('swatch.png')->get();
        $media->put('attribute_option/original.png', $image);
        $directory = 'import-images/test/'.ProductSwatchMedia::directory($attribute->code, 'red');

        foreach (range(1, 4) as $index) {
            $source->put($directory.'/000'.$index.'-red.png', $image);
        }

        $source->put('import-images/test/'.ProductSwatchMedia::directory($attribute->code, 'blue').'/0000-blue.png', $image);
        Log::spy();

        app(ProductSwatchMedia::class)->restore([$attribute->code => ['red', 'blue']], [$attribute->code => $attribute], 'import-images/test');

        expect($oversized->refresh()->swatch_value)->toBe('attribute_option/original.png')
            ->and($media->get($valid->refresh()->swatch_value))->toBe($image)
            ->and($media->allFiles('attribute_option'))->toEqualCanonicalizing(['attribute_option/original.png', $valid->swatch_value]);

        Log::shouldHaveReceived('warning')->once()->withArgs(
            fn (string $message, array $context): bool => $context['option_id'] === $oversized->id
        );
    });

    it('round trips image swatches through the uploaded product media ZIP', function (string $type, bool $authorized, bool $superseded): void {
        $admin = $this->loginWithPermissions('all');
        $track = mediaImportJobTrack();
        $disk = Storage::fake('public');
        $export = Storage::fake('private');
        $attribute = Attribute::factory()->create(['type' => $type, 'swatch_type' => 'image']);
        $option = $attribute->options()->create(['code' => 'red', 'swatch_value' => 'attribute_option/red.png']);
        $other = $attribute->options()->create(['code' => 'blue', 'swatch_value' => 'attribute_option/blue.png']);
        $red = UploadedFile::fake()->image('red.png')->get();
        $disk->put('attribute_option/red.png', $red);
        $disk->put('attribute_option/blue.png', UploadedFile::fake()->image('blue.png')->get());
        $selection = $type === 'select' ? 'red' : ['red', 'blue'];
        $product = seedRequiredProductValues(Product::factory()->simple()->create([
            'values' => ['common' => [$attribute->code => $selection]],
        ]));
        $product->attribute_family->attributeFamilyGroupMappings->firstOrFail()->customAttributes()->attach($attribute);
        $row = exportMediaRows([$product], ['with_media' => '1'])[0];

        $archive = tempnam(sys_get_temp_dir(), 'swatches');
        $zip = new ZipArchive;
        $zip->open($archive, ZipArchive::OVERWRITE);
        foreach ($export->allFiles('export') as $path) {
            $zip->addFromString(Str::after($path, 'export/'), $export->get($path));
        }
        $zip->close();

        try {
            $directory = $this->post(route('admin.settings.data_transfer.imports.upload_images_zip'), [
                'images_zip' => new UploadedFile($archive, 'products.zip', 'application/zip', null, true),
            ])->assertOk()->json('path');
        } finally {
            unlink($archive);
        }

        $disk->delete('attribute_option/red.png');
        if ($type === 'select') {
            $option->update(['swatch_value' => null]);
        }
        $disk->put('attribute_option/blue.png', 'newer image');
        $track->images_directory_path = $directory;
        $track->user_id = $admin->id;
        if (! $authorized) {
            $track->meta = ['file_uploaded_by' => $this->createAdminWithPermissions('custom', ['data_transfer.imports.edit'])->id];
        }
        $track->save();
        $importer = freshMediaImporter()->setImport($track);
        $importer->setErrorHelper(app(Error::class));
        $row['sku'] = 'imported-'.Str::random(8);
        expect($importer->validateRow($row, 1))->toBeTrue();
        $rows = [$row];

        if ($superseded) {
            $rows[] = array_replace($row, [$attribute->code => 'blue']);
        }

        $importer->importBatch(JobTrackBatch::factory()->create(['data' => $rows, 'job_track_id' => $track->id]));

        $imported = Product::where('sku', $row['sku'])->firstOrFail();
        expect($imported->values['common'][$attribute->code])->toBe($superseded ? 'blue' : $row[$attribute->code])
            ->and($disk->get($other->refresh()->swatch_value))->toBe('newer image');

        if ($authorized && ! $superseded) {
            expect($option->refresh()->swatch_value)->toStartWith('attribute_option/')
                ->and($disk->get($option->swatch_value))->toBe($red);

            $export->deleteDirectory('export');
            exportMediaRows([$imported], ['with_media' => '1']);
            $folder = "export/attribute_option/{$attribute->code}";
            expect($export->allFiles($folder.'/red'))->toHaveCount(1)
                ->and($export->allFiles($folder.'/blue'))->toHaveCount($type === 'multiselect' ? 1 : 0);
        } else {
            expect($option->refresh()->swatch_value)->toBeNull();
        }
    })->with([
        'select'                => ['select', true, false],
        'multiselect'           => ['multiselect', true, false],
        'restricted CSV upload' => ['select', false, false],
        'superseded option'     => ['select', true, true],
    ]);

    it('imports an exported media row into a new product and relocates the file', function () {
        $this->loginAsAdmin();

        $jobTrack = mediaImportJobTrack();

        Storage::fake('public');

        [$product, $code] = productWithReplacedImage();

        $rows = exportMediaRows([$product]);

        $row = collect($rows)->firstWhere('sku', $product->sku);

        $importedSku = 'imported-'.Str::random(8);

        $row['sku'] = $importedSku;

        $importer = freshMediaImporter();

        $importer->setImport($jobTrack);
        $importer->setErrorHelper(app(Error::class));

        expect($importer->validateRow($row, 1))->toBeTrue();

        $batch = JobTrackBatch::factory()->create([
            'data'         => [$row],
            'job_track_id' => $jobTrack->id,
        ]);

        $importer->importBatch($batch);

        $imported = Product::where('sku', $importedSku)->first();

        expect($imported)->not->toBeNull();

        $importedPath = $imported->values['common'][$code] ?? null;

        expect($importedPath)->not->toBeNull()
            ->and($importedPath)->toContain('exported-second.jpg')
            ->and($importedPath)->toStartWith('product/'.$imported->id.'/'.$code.'/')
            ->and(Storage::disk('public')->exists($importedPath))->toBeTrue();
    });

    it('resolves a media column against the job images directory', function () {
        $this->loginAsAdmin();

        $imagesDirectory = 'import-images/product-'.uniqid();

        $jobTrack = mediaImportJobTrack($imagesDirectory);

        Storage::fake('local');
        Storage::fake('public');

        [$product, $code] = productWithReplacedImage();

        stageImportMedia($imagesDirectory, 'staged.jpg');

        $rows = exportMediaRows([$product]);

        $row = collect($rows)->firstWhere('sku', $product->sku);

        $row[$code] = 'staged.jpg';

        $importer = freshMediaImporter();

        $importer->setImport($jobTrack);
        $importer->setErrorHelper(app(Error::class));

        $validated = $row;

        expect($importer->validateRow($validated, 1))->toBeTrue();

        $batch = JobTrackBatch::factory()->create([
            'data'         => [$row],
            'job_track_id' => $jobTrack->id,
        ]);

        $importer->importBatch($batch);

        $product->refresh();

        $stored = $product->values['common'][$code] ?? null;

        expect($stored)->toContain('staged.jpg')
            ->and($stored)->toStartWith('product/'.$product->id.'/'.$code.'/')
            ->and(Storage::disk('public')->exists($stored))->toBeTrue();
    });

    it('drops a media column whose file is absent from the job images directory', function () {
        $this->loginAsAdmin();

        $imagesDirectory = 'import-images/product-'.uniqid();

        $jobTrack = mediaImportJobTrack($imagesDirectory);

        Storage::fake('local');
        Storage::fake('public');

        [$product, $code] = productWithReplacedImage();

        $stored = $product->values['common'][$code];

        $rows = exportMediaRows([$product]);

        $row = collect($rows)->firstWhere('sku', $product->sku);

        $row[$code] = 'never-staged.jpg';

        $importer = freshMediaImporter();

        $importer->setImport($jobTrack);
        $importer->setErrorHelper(app(Error::class));

        $batch = JobTrackBatch::factory()->create([
            'data'         => [$row],
            'job_track_id' => $jobTrack->id,
        ]);

        $importer->importBatch($batch);

        $product->refresh();

        expect($product->values['common'][$code] ?? null)->toBe($stored);
    });

    it('updates the media value of an existing product on re-import', function () {
        $this->loginAsAdmin();

        $jobTrack = mediaImportJobTrack();

        Storage::fake('public');

        [$product, $code] = productWithReplacedImage();

        $replacement = 'import-images/product-1/product/99/'.$code.'/aHashedFolder/reimported.jpg';

        Storage::disk('public')->put($replacement, 'binary');

        $rows = exportMediaRows([$product]);

        $row = collect($rows)->firstWhere('sku', $product->sku);

        $row[$code] = $replacement;

        $importer = freshMediaImporter();

        $importer->setImport($jobTrack);
        $importer->setErrorHelper(app(Error::class));

        expect($importer->validateRow($row, 1))->toBeTrue();

        $batch = JobTrackBatch::factory()->create([
            'data'         => [$row],
            'job_track_id' => $jobTrack->id,
        ]);

        $importer->importBatch($batch);

        $product->refresh();

        $stored = $product->values['common'][$code] ?? null;

        expect($stored)->toContain('reimported.jpg')
            ->and($stored)->toStartWith('product/'.$product->id.'/'.$code.'/')
            ->and(Storage::disk('public')->exists($stored))->toBeTrue();
    });
});
