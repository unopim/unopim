<?php

namespace Webkul\SmartImport\Contracts;

use Webkul\SmartImport\Models\SmartImportRun;

/**
 * Keeps a file of an import somewhere other than the product itself, such as an asset library, and says what the product stores instead.
 * Register one under "smart_import.media_stores".
 */
interface MediaStore
{
    /**
     * Type of the attributes whose files this store keeps.
     */
    public function type(): string;

    /**
     * Whether what the store needs is installed.
     */
    public function isAvailable(): bool;

    /**
     * Whether the signed-in user may put files in the store; imports run as the user who started them.
     */
    public function isAllowed(): bool;

    /**
     * Value the product keeps for a file of the run, or null when the file cannot be kept.
     *
     * @param  string  $path  Path of the file on the "public" disk
     */
    public function store(SmartImportRun $run, string $path): ?string;

    /**
     * Value the product keeps for a reference that already names a file of the store the signed-in user may use, such as its path, or null.
     */
    public function stored(string $reference): ?string;
}
