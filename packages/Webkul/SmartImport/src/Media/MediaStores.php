<?php

namespace Webkul\SmartImport\Media;

use Webkul\SmartImport\Contracts\MediaStore;

/**
 * The media stores of "smart_import.media_stores" whose needs are installed, by attribute type.
 */
class MediaStores
{
    /**
     * @var array<string, MediaStore>|null
     */
    protected ?array $stores = null;

    /**
     * Store keeping files of this attribute type, or null when none is registered.
     */
    public function for(string $type): ?MediaStore
    {
        return $this->all()[$type] ?? null;
    }

    /**
     * List the attribute types handled by installed media stores.
     *
     * @return list<string>
     */
    public function types(): array
    {
        return array_keys($this->all());
    }

    /**
     * @return array<string, MediaStore>
     */
    protected function all(): array
    {
        if ($this->stores !== null) {
            return $this->stores;
        }

        $this->stores = [];

        foreach (config('smart_import.media_stores', []) as $class) {
            $store = resolve($class);

            if ($store instanceof MediaStore && $store->isAvailable()) {
                $this->stores[$store->type()] = $store;
            }
        }

        return $this->stores;
    }
}
