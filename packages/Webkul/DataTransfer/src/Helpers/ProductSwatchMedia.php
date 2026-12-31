<?php

namespace Webkul\DataTransfer\Helpers;

use Illuminate\Http\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Webkul\Attribute\Contracts\Attribute;
use Webkul\Attribute\Contracts\AttributeOption;
use Webkul\Attribute\Rules\ConfinedSwatchPath;

class ProductSwatchMedia
{
    /**
     * Keep the CSV unchanged and identify each image by its attribute and option in the ZIP.
     */
    public static function directory(string $attribute, string $option): string
    {
        $segment = static function (string $code): string {
            $encoded = str_replace('.', '%2E', rawurlencode($code));

            return strlen($encoded) > 255 ? '@'.hash('sha256', $code) : $encoded;
        };

        return ConfinedSwatchPath::DIRECTORY.'/'.$segment($attribute).'/'.$segment($option);
    }

    /**
     * Collect distinct option codes from both stored arrays and comma-separated import cells.
     *
     * @return array<array-key, string>
     */
    public static function codes(mixed $value): array
    {
        $codes = [];

        foreach (is_string($value) ? explode(',', $value) : (array) $value as $item) {
            if ((is_string($item) || is_int($item)) && trim((string) $item) !== '') {
                $option = trim((string) $item);
                $codes[$option] = $option;
            }
        }

        return $codes;
    }

    /**
     * Resolve only the image options in the imported family rows, once per batch.
     *
     * @param  array<string, array<array-key, string>>  $selected
     * @param  array<string, Attribute>  $attributes
     */
    public function restore(array $selected, array $attributes, string $directory): void
    {
        foreach ($selected as $code => $options) {
            foreach (array_chunk($options, 1000) as $chunk) {
                foreach ($attributes[$code]->options()->whereIn('code', $chunk)->get(['id', 'attribute_id', 'code', 'swatch_value']) as $option) {
                    $this->restoreOption($option, $directory.'/'.self::directory($code, $option->code));
                }
            }
        }
    }

    /**
     * Swatches are shared across products. Never replace an image already in the catalogue.
     */
    private function restoreOption(AttributeOption $option, string $directory): void
    {
        $media = Storage::disk();
        $source = Storage::disk('public');

        $paths = array_map('trim', explode(',', (string) $option->swatch_value));
        $stored = [];

        $entries = $source->files($directory);
        sort($entries, SORT_STRING);

        try {
            foreach ($entries as $entry) {
                if (! preg_match('/^(\d{4})-/', basename($entry), $match)) {
                    continue;
                }

                $index = (int) $match[1];

                if ($index > count($paths) || ($index > 0 && empty($paths[$index - 1]))) {
                    continue;
                }

                $existing = $paths[$index] ?? '';

                if (ConfinedSwatchPath::isImagePath($existing) && $media->exists($existing)) {
                    continue;
                }

                $image = new File($source->path($entry));

                if (! in_array($image->getMimeType(), ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp', 'image/tiff'], true)) {
                    continue;
                }

                $path = $media->putFile(ConfinedSwatchPath::DIRECTORY, $image);

                if ($path === false) {
                    throw new \RuntimeException('Unable to store the imported swatch image.');
                }

                $stored[] = $path;
                $paths[$index] = $path;

                if (strlen(implode(',', $paths)) > 255) {
                    Log::warning('Skipped swatch import because the combined image paths exceed 255 characters.', [
                        'attribute_id' => $option->attribute_id,
                        'option_id'    => $option->id,
                    ]);

                    return;
                }
            }

            if ($stored === []) {
                return;
            }

            ksort($paths);
            $updated = $option->newQuery()->whereKey($option->id)
                ->where('attribute_id', $option->attribute_id)
                ->where('code', $option->code)
                ->where('swatch_value', $option->swatch_value)
                ->update(['swatch_value' => implode(',', array_filter($paths))]);

            if ($updated) {
                $stored = [];
            }
        } finally {
            if ($stored !== []) {
                $media->delete($stored);
            }
        }
    }
}
