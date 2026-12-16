<?php

namespace Webkul\SmartImport\Media;

use Illuminate\Support\Collection;
use Webkul\Attribute\Contracts\Attribute;
use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Models\SmartImportRow;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Recipe\Recipe;

/**
 * Gives images named after a SKU, in a folder named after it or placed on its row to that product.
 */
class SkuImages
{
    protected const int CHUNK = 500;

    /**
     * Match the run's stored images to staged products and their media attributes.
     */
    public function __construct(
        protected Catalog $catalog,
        protected MediaLibrary $library,
    ) {}

    /**
     * Give rows the files of the run named after their SKU.
     */
    public function attach(SmartImportRun $run, Recipe $recipe): void
    {
        $files = $this->library->files($run);

        if ($files === []) {
            return;
        }

        usort($files, fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));

        $onRows = [];

        foreach ($files as $file) {
            if ($file['row'] !== null) {
                $onRows[$file['row']][] = $file['path'];
            }
        }

        $bySku = $this->bySku($run, array_filter($files, fn (array $file): bool => $file['row'] === null && ! References::isLink($file['name'])));

        $run->rows()->chunkById(self::CHUNK, function (Collection $rows) use ($recipe, $bySku, $onRows): void {
            foreach ($rows as $row) {
                $this->fill($recipe, $row, array_unique([...$onRows[$row->number] ?? [], ...$bySku[$this->key((string) $row->sku)] ?? []]));
            }
        });
    }

    /**
     * What the row states itself comes first, so these also stand in for links that fail.
     *
     * @param  array<int, string>  $paths
     */
    protected function fill(Recipe $recipe, SmartImportRow $row, array $paths): void
    {
        $attribute = $paths === [] ? null : $this->attribute($recipe, $row);

        if ($attribute === null) {
            return;
        }

        $fields = $row->fields;
        $index = array_find_key($fields, fn (array $field): bool => $field['to'] === $attribute->code);

        if ($index !== null) {
            $fields[$index]['value'] .= "\n".implode("\n", $paths);

            $row->update(['fields' => $fields]);

            return;
        }

        $row->fields = [...$fields, [
            'to'       => $attribute->code,
            'locale'   => $attribute->value_per_locale ? $row->value('locale') ?? $recipe->defaults['locale'] ?? null : null,
            'channel'  => $attribute->value_per_channel ? $row->value('channel') ?? $recipe->defaults['channel'] ?? null : null,
            'currency' => null,
            'value'    => implode("\n", $attribute->type === 'image' ? array_slice($paths, 0, 1) : $paths),
        ]];

        $row->save();
    }

    protected function attribute(Recipe $recipe, SmartImportRow $row): ?Attribute
    {
        $family = $row->value('attribute_family') ?? $recipe->defaults['family'] ?? '';
        $mapped = array_column($recipe->targets, 'to');

        return array_find(
            $this->catalog->attributes($family),
            fn (Attribute $attribute): bool => $attribute->type !== 'file' && in_array($attribute->type, $this->catalog->mediaTypes(), true) && in_array($attribute->code, $mapped, true),
        ) ?? $this->catalog->mediaAttribute($family);
    }

    /**
     * Paths by SKU; a file goes to the closest SKU of the run only.
     *
     * @param  array<int, array{name: string, path: string, row: int|null}>  $files
     * @return array<string, list<string>>
     */
    protected function bySku(SmartImportRun $run, array $files): array
    {
        $candidates = array_map(fn (array $file): array => $this->candidates($file['name']), $files);
        $wanted = array_fill_keys(array_merge(...array_values($candidates) ?: [[]]), true);
        $known = [];

        foreach ($run->rows()->select(['id', 'sku'])->whereNotNull('sku')->lazyById(self::CHUNK) as $row) {
            $key = $this->key($row->sku);

            if (isset($wanted[$key])) {
                $known[$key] = true;
            }
        }

        $found = [];

        foreach ($files as $number => $file) {
            $sku = array_find($candidates[$number], fn (string $candidate): bool => isset($known[$candidate]));

            if ($sku !== null) {
                $found[$sku][] = $file['path'];
            }
        }

        return $found;
    }

    /**
     * SKUs a file name may stand for, closest first.
     *
     * @return list<string>
     */
    protected function candidates(string $name): array
    {
        $folders = explode('/', $name);
        $stem = pathinfo((string) array_pop($folders), PATHINFO_FILENAME);
        $views = implode('|', array_map(preg_quote(...), config('smart_import.media.views', [])));
        $short = preg_replace('/(?:[\s_.\-]+|\s*\()(?:\d{1,2}|'.$views.')\)?$/iu', '', $stem);

        return array_values(array_unique(array_filter(array_map($this->key(...), [$stem, (string) $short, ...array_reverse($folders)]), fn (string $key): bool => $key !== '')));
    }

    /**
     * File names cannot hold a slash, so a dash or underscore stands for it.
     */
    protected function key(string $sku): string
    {
        return mb_strtolower(str_replace(['/', '\\', ':', '_', ' '], '-', trim($sku)));
    }
}
