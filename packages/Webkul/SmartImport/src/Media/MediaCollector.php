<?php

namespace Webkul\SmartImport\Media;

use Webkul\Attribute\Contracts\Attribute;
use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Checks\CheckContext;
use Webkul\SmartImport\Enums\RowStatus;
use Webkul\SmartImport\Models\SmartImportRow;
use Webkul\SmartImport\Models\SmartImportRun;

/**
 * Replaces what rows say about images by stored files. A bad image is reported; its product still imports.
 */
class MediaCollector
{
    /**
     * @var array<string, true>
     */
    protected array $failed = [];

    /**
     * Resolve references against the run's library and the configured media stores.
     */
    public function __construct(
        protected Catalog $catalog,
        protected MediaLibrary $library,
        protected Downloader $downloader,
        protected MediaStores $stores,
    ) {}

    /**
     * Work through the rows after the given one for some seconds; the last row done, or null when all are.
     */
    public function collect(SmartImportRun $run, int $after, int $seconds): ?int
    {
        $attributes = $this->catalog->mediaAttributes();
        $deadline = microtime(true) + $seconds;
        $reached = null;

        foreach ($run->rows()->where('status', RowStatus::Ready)->where('id', '>', $after)->lazyById(200) as $row) {
            if (array_any($row->fields, fn (array $field): bool => isset($attributes[$field['to']]))) {
                $this->resolve($run, $row, $attributes);
            }

            if (microtime(true) >= $deadline) {
                $reached = $row->id;

                break;
            }
        }

        $this->library->save($run);

        return $reached;
    }

    /**
     * @param  array<string, Attribute>  $attributes
     */
    protected function resolve(SmartImportRun $run, SmartImportRow $row, array $attributes): void
    {
        $fields = [];
        $problems = $row->problems;

        foreach ($row->fields as $field) {
            $attribute = $attributes[$field['to']] ?? null;

            if (! $attribute instanceof Attribute) {
                $fields[] = $field;

                continue;
            }

            $store = $this->stores->for((string) $attribute->type);

            if ($store !== null && ! $store->isAllowed()) {
                $problems[] = ['code' => 'media_not_allowed', 'column' => $field['to'], 'level' => CheckContext::NOTE, 'value' => mb_substr($field['value'], 0, 300)];

                continue;
            }

            $paths = [];

            $references = array_slice($this->library->references($run, $field['value'], $this->hints($row)), 0, (int) config('media.gallery.max_files', 50));

            foreach ($references as $index => $reference) {
                if ($paths !== [] && ! $this->isMultiple($attribute)) {
                    break;
                }

                if ($index % Downloader::PARALLEL === 0 && $this->isMultiple($attribute)) {
                    $this->prefetch($run, $row, array_slice($references, $index, Downloader::PARALLEL));
                }

                [$path, $problem] = $this->path($run, $row, $attribute, $reference);

                if ($problem !== null) {
                    $problems[] = ['code' => $problem, 'column' => $field['to'], 'level' => CheckContext::NOTE, 'value' => mb_substr($reference, 0, 300)];
                } else {
                    $paths[] = $path;
                }
            }

            if ($paths !== []) {
                $fields[] = [...$field, 'value' => implode(',', array_unique($paths))];
            }
        }

        $row->fields = $fields;
        $row->problems = array_values(array_unique($problems, SORT_REGULAR));

        $row->save();
    }

    /**
     * @return array{0: string|null, 1: string|null} Stored path, or the problem
     */
    protected function path(SmartImportRun $run, SmartImportRow $row, Attribute $attribute, string $reference): array
    {
        $store = $this->stores->for((string) $attribute->type);
        $stored = $store === null || References::isLink($reference) ? null : $store->stored($reference);

        if ($stored !== null) {
            return [$stored, null];
        }

        $path = $this->library->find($run, $reference, $this->hints($row)) ?? $this->fetch($run, $reference);

        if ($path === null) {
            return [null, References::isLink($reference) ? 'media_failed' : 'media_missing'];
        }

        if ($store !== null) {
            $value = $store->store($run, "{$run->media_path}/{$path}");

            return $value === null ? [null, 'media_invalid'] : [$value, null];
        }

        $isValid = validator(['file' => "{$run->media_path}/{$path}"], ['file' => $attribute->fieldTypeValidations(null, [$run->media_path])])->passes();

        return $isValid ? [$path, null] : [null, 'media_invalid'];
    }

    /**
     * Galleries and stores, such as an asset library, hold several files; other attributes one.
     */
    protected function isMultiple(Attribute $attribute): bool
    {
        return $attribute->type === 'gallery' || $this->stores->for((string) $attribute->type) !== null;
    }

    /**
     * @return list<string>
     */
    protected function hints(SmartImportRow $row): array
    {
        return [(string) $row->sku, (string) $row->value('name')];
    }

    /**
     * Fetch the links among these references that the run does not hold yet, together.
     *
     * @param  list<string>  $references
     */
    protected function prefetch(SmartImportRun $run, SmartImportRow $row, array $references): void
    {
        $links = array_filter($references, fn (string $reference): bool => References::isLink($reference)
            && ! isset($this->failed[$reference])
            && $this->library->find($run, $reference, $this->hints($row)) === null);

        if (count($links) > 1) {
            $this->downloader->prefetch(array_values(array_map(References::address(...), $links)));
        }
    }

    protected function fetch(SmartImportRun $run, string $reference): ?string
    {
        if (isset($this->failed[$reference])) {
            return null;
        }

        $contents = match (true) {
            References::isLink($reference)                   => $this->downloader->get(References::address($reference)),
            str_starts_with(strtolower($reference), 'data:') => base64_decode(explode(',', $reference, 2)[1] ?? '', true) ?: null,
            default                                          => null,
        };

        $path = $contents === null ? null : $this->library->add($run, strlen($reference) > 2000 ? 'image' : $reference, $contents);

        if ($path === null) {
            $this->failed[$reference] = true;
        }

        return $path;
    }
}
