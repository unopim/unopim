<?php

namespace Webkul\SmartImport\Media\Stores;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Webkul\DAM\Helpers\AssetHelper;
use Webkul\DAM\Jobs\ProcessAssetUpload;
use Webkul\DAM\Models\Asset;
use Webkul\DAM\Models\Directory;
use Webkul\DAM\Repositories\DirectoryRepository;
use Webkul\DAM\Services\DirectoryPermissionService;
use Webkul\SmartImport\Contracts\MediaStore;
use Webkul\SmartImport\Models\SmartImportRun;

/**
 * Keeps the files of asset attributes in the asset library, in the folder of "smart_import.assets.directory", and gives the product their paths, which the asset importer turns into ids.
 * A file the folder already holds under the same name and content is reused, so importing a file again adds no copies.
 */
class AssetStore implements MediaStore
{
    protected ?Directory $directory = null;

    public function type(): string
    {
        return 'asset';
    }

    public function isAvailable(): bool
    {
        return class_exists(Asset::class) && class_exists(DirectoryRepository::class);
    }

    /**
     * Uploading assets, and access to the folder, or to its parent and making folders while it does not exist yet.
     */
    public function isAllowed(): bool
    {
        if (! bouncer()->hasPermission('dam.asset.upload')) {
            return false;
        }

        $permissions = $this->permissions();
        $root = $this->root();
        $folder = $root === null ? null : $this->folder($root);

        return match (true) {
            $root === null    => false,
            $folder !== null  => $permissions->canAccess($folder->id),
            default           => $permissions->canAccess($root->id) && bouncer()->hasPermission('dam.directory.store'),
        };
    }

    public function store(SmartImportRun $run, string $path): ?string
    {
        $source = Storage::disk('public');
        $name = basename($path);
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $mimeType = $source->mimeType($path) ?: null;
        $size = (int) $source->size($path);
        $directory = $this->directory();

        if ($directory === null || AssetHelper::isForbiddenFile($extension, $mimeType, $name, $source->path($path))) {
            return null;
        }

        $folder = Directory::ASSETS_DIRECTORY.'/'.$directory->generatePath();

        if (str_contains($folder, ',')) {
            return null;
        }

        return Cache::lock('smart-import-asset:'.md5("{$folder}/{$name}"), 30)->block(15, function () use ($run, $source, $path, $directory, $folder, $name, $extension, $mimeType, $size): ?string {
            $disk = Storage::disk(Directory::getAssetDisk());
            $asset = $this->existing($directory, $folder, $name, $size, $disk, $this->fingerprint($source, $path));

            if ($asset !== null) {
                return (string) $asset->path;
            }

            $target = $this->freePath($folder, $name);

            if (! $disk->writeStream($target, $source->readStream($path))) {
                return null;
            }

            $asset = Asset::query()->create([
                'file_name' => basename($target),
                'file_type' => AssetHelper::getFileTypeUsingExtension($extension),
                'file_size' => $size,
                'mime_type' => $mimeType,
                'extension' => $extension,
                'path'      => $target,
            ]);

            $directory->assets()->attach($asset->id);

            ProcessAssetUpload::dispatch($asset->id, userId: $run->admin_id)->afterCommit();

            return (string) $asset->path;
        });
    }

    public function stored(string $reference): ?string
    {
        $path = ltrim(trim($reference), '/');
        $asset = Asset::query()->whereIn('path', array_unique([$path, Directory::ASSETS_DIRECTORY.'/'.$path]))->orderBy('id')->first(['id', 'path']);

        if ($asset === null) {
            return null;
        }

        $permissions = $this->permissions();

        if ($permissions->bypass()) {
            return (string) $asset->path;
        }

        $folders = $asset->directories()->pluck('dam_directories.id')->map(intval(...));

        return $folders->contains(fn (int $id): bool => $permissions->canAccess($id)) ? (string) $asset->path : null;
    }

    /**
     * The service keeps answers between calls, and a worker runs jobs of different users.
     */
    protected function permissions(): DirectoryPermissionService
    {
        $permissions = resolve(DirectoryPermissionService::class);

        $permissions->flush();

        return $permissions;
    }

    protected function root(): ?Directory
    {
        return Directory::query()->whereNull('parent_id')->orderBy('id')->first();
    }

    protected function folder(Directory $root): ?Directory
    {
        $name = (string) config('smart_import.assets.directory');

        return $name === '' ? $root : Directory::query()->where('parent_id', $root->id)->where('name', $name)->first();
    }

    protected function directory(): ?Directory
    {
        if ($this->directory !== null) {
            return $this->directory;
        }

        $root = $this->root();

        if ($root === null) {
            return null;
        }

        return $this->directory = $this->folder($root)
            ?? resolve(DirectoryRepository::class)->create(['name' => (string) config('smart_import.assets.directory'), 'parent_id' => $root->id]);
    }

    /**
     * Only files of the same size are read, so a large folder is not read through.
     */
    protected function existing(Directory $directory, string $folder, string $name, int $size, Filesystem $disk, ?string $fingerprint): ?Asset
    {
        $pattern = '/^'.preg_quote($folder.'/'.pathinfo($name, PATHINFO_FILENAME), '/').'(-\\d+)?'.preg_quote('.'.pathinfo($name, PATHINFO_EXTENSION), '/').'$/u';

        return $directory->assets()
            ->where('file_size', $size)
            ->where('extension', strtolower(pathinfo($name, PATHINFO_EXTENSION)))
            ->orderBy('dam_assets.id')
            ->get(['dam_assets.id', 'dam_assets.path'])
            ->first(fn (Asset $asset): bool => preg_match($pattern, (string) $asset->path) === 1 && $fingerprint !== null && $this->fingerprint($disk, (string) $asset->path) === $fingerprint);
    }

    protected function fingerprint(Filesystem $disk, string $path): ?string
    {
        $stream = $disk->readStream($path);

        if (! is_resource($stream)) {
            return null;
        }

        $context = hash_init('xxh128');

        hash_update_stream($context, $stream);
        fclose($stream);

        return hash_final($context);
    }

    protected function freePath(string $folder, string $name): string
    {
        $stem = pathinfo($name, PATHINFO_FILENAME);
        $extension = pathinfo($name, PATHINFO_EXTENSION);
        $path = "{$folder}/{$name}";

        for ($number = 2; Asset::query()->where('path', $path)->exists(); $number++) {
            $path = "{$folder}/{$stem}-{$number}.{$extension}";
        }

        return $path;
    }
}
