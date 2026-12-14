<?php

use Illuminate\Support\Facades\Storage;
use Webkul\Attribute\Models\Attribute;
use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Contracts\MediaStore;
use Webkul\SmartImport\Enums\RowStatus;
use Webkul\SmartImport\Enums\RunState;
use Webkul\SmartImport\Media\MediaCollector;
use Webkul\SmartImport\Media\MediaLibrary;
use Webkul\SmartImport\Media\MediaStores;
use Webkul\SmartImport\Models\SmartImportRun;

class LibraryStore implements MediaStore
{
    /**
     * @var list<string>
     */
    public static array $stored = [];

    public static bool $isAllowed = true;

    public function type(): string
    {
        return 'library_file';
    }

    public function isAvailable(): bool
    {
        return true;
    }

    public function isAllowed(): bool
    {
        return self::$isAllowed;
    }

    public function store(SmartImportRun $run, string $path): ?string
    {
        self::$stored[] = $path;

        return 'library/'.basename($path);
    }

    public function stored(string $reference): ?string
    {
        return str_starts_with($reference, 'library/') ? $reference : null;
    }
}

class MissingStore extends LibraryStore
{
    public function type(): string
    {
        return 'missing_file';
    }

    public function isAvailable(): bool
    {
        return false;
    }
}

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('private');

    LibraryStore::$stored = [];
    LibraryStore::$isAllowed = true;

    config(['smart_import.media_stores' => [LibraryStore::class, MissingStore::class]]);
});

it('offers only the stores whose needs are installed, by attribute type', function (): void {
    $stores = app(MediaStores::class);

    expect($stores->types())->toBe(['library_file'])
        ->and($stores->for('library_file'))->toBeInstanceOf(LibraryStore::class)
        ->and($stores->for('missing_file'))->toBeNull()
        ->and(app(Catalog::class)->mediaTypes())->toContain('image', 'gallery', 'file', 'library_file');
});

function storeRun(string $value): array
{
    $attribute = Attribute::factory()->create(['type' => 'library_file', 'value_per_locale' => 0, 'value_per_channel' => 0]);

    $run = SmartImportRun::query()->create([
        'file_name'  => 'feed.zip',
        'state'      => RunState::Importing,
        'definition' => ['defaults' => ['family' => 'default', 'locale' => 'en_US']],
    ]);

    $library = app(MediaLibrary::class);
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

    $library->add($run, 'front.png', $png);
    $library->add($run, 'back.png', $png."\0");
    $library->save($run);

    $row = $run->rows()->create([
        'number'   => 2,
        'sku'      => 'A-1',
        'status'   => RowStatus::Ready->value,
        'fields'   => [['to' => $attribute->code, 'locale' => null, 'channel' => null, 'currency' => null, 'value' => $value]],
        'problems' => [],
    ]);

    return [$run->fresh(), $row];
}

it('leaves the files out when the user may not use the store, and says so', function (): void {
    LibraryStore::$isAllowed = false;

    [$run, $row] = storeRun('front.png');

    app(MediaCollector::class)->collect($run, 0, 30);

    expect($row->fresh()->fields)->toBe([])
        ->and(LibraryStore::$stored)->toBe([])
        ->and(array_column($row->fresh()->problems, 'code'))->toBe(['media_not_allowed']);
});

it('hands the files of a row to the store of its attribute and keeps every one', function (): void {
    $attribute = Attribute::factory()->create(['type' => 'library_file', 'value_per_locale' => 0, 'value_per_channel' => 0]);

    $run = SmartImportRun::query()->create([
        'file_name'  => 'feed.zip',
        'state'      => RunState::Importing,
        'definition' => ['defaults' => ['family' => 'default', 'locale' => 'en_US']],
    ]);

    $library = app(MediaLibrary::class);
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

    $library->add($run, 'front.png', $png);
    $library->add($run, 'back.png', $png."\0");
    $library->save($run);

    $row = $run->rows()->create([
        'number'   => 2,
        'sku'      => 'A-1',
        'status'   => RowStatus::Ready->value,
        'fields'   => [['to' => $attribute->code, 'locale' => null, 'channel' => null, 'currency' => null, 'value' => 'front.png, back.png, library/kept.png']],
        'problems' => [],
    ]);

    app(MediaCollector::class)->collect($run->fresh(), 0, 30);

    expect($row->fresh()->fields[0]['value'])->toBe('library/front.png,library/back.png,library/kept.png')
        ->and(LibraryStore::$stored)->toHaveCount(2)
        ->and($row->fresh()->problems)->toBe([]);
});
