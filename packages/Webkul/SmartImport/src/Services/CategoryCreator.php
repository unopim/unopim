<?php

namespace Webkul\SmartImport\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Webkul\Category\Repositories\CategoryRepository;
use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Contracts\CatalogCreator;
use Webkul\SmartImport\Models\SmartImportRun;

/**
 * Builds the category paths a file names but the catalog lacks, one level at a time.
 */
class CategoryCreator implements CatalogCreator
{
    public const string PERMISSION = 'catalog.categories.create';

    /**
     * More paths than this means the column does not hold categories.
     */
    protected const int MAX_PATHS = 2000;

    /**
     * Ids of the paths made or found so far, by lower-case path.
     *
     * @var array<string, int>
     */
    protected array $known = [];

    /**
     * Resolve missing path segments within the channel tree before creating categories.
     */
    public function __construct(
        protected CategoryRepository $categories,
        protected Catalog $catalog,
    ) {}

    /**
     * Create every missing category the rows of the run name; how many were made.
     */
    public function create(SmartImportRun $run): int
    {
        $paths = [];

        foreach ($run->rows()->whereJsonLength('problems', '>', 0)->select(['id', 'problems'])->lazyById(500) as $row) {
            foreach ($row->problems as $problem) {
                if ($problem['code'] === 'unknown_category' && trim((string) ($problem['value'] ?? '')) !== '') {
                    $paths[mb_strtolower($problem['value'])] = $problem['value'];

                    if (count($paths) === self::MAX_PATHS) {
                        break 2;
                    }
                }
            }
        }

        $this->known = [];
        $channel = (string) $run->definition['defaults']['channel'];
        $root = $this->catalog->categoryRoot($channel);
        $made = 0;

        foreach ($paths as $path) {
            $made += $this->path($path, $root, $channel, $run->definition['defaults']['locale']);
        }

        $this->catalog->forgetCategories();

        return $made;
    }

    /**
     * Walk the path from its top, making each level that does not exist under the one above it.
     * Only categories of the channel's tree are reused, so a path is never built onto another tree.
     */
    protected function path(string $path, ?int $root, string $channel, string $locale): int
    {
        $names = array_values(array_filter(array_map(trim(...), preg_split('/\s*(?:>|›|»|\/)\s*/u', $path) ?: []), fn (string $name): bool => $name !== ''));
        $parent = $root;
        $walked = [];
        $made = 0;

        foreach ($names as $name) {
            $walked[] = $name;
            $key = mb_strtolower(implode('>', $walked));

            if (! isset($this->known[$key])) {
                $code = $root === null
                    ? $this->catalog->categoryCode(implode(' > ', $walked))
                    : $this->catalog->channelCategoryCode(implode(' > ', $walked), $channel);
                $id = $code !== null ? DB::table('categories')->where('code', $code)->value('id') : null;

                if ($id === null) {
                    $id = $this->add($name, $parent, $locale);
                    $made++;
                }

                $this->known[$key] = (int) $id;
            }

            $parent = $this->known[$key];
        }

        return $made;
    }

    protected function add(string $name, ?int $parent, string $locale): int
    {
        $data = [
            'code'            => $this->code($name),
            'parent_id'       => $parent,
            'additional_data' => ['locale_specific' => [$locale => ['name' => mb_substr($name, 0, 255)]]],
        ];

        Event::dispatch('catalog.category.create.before');

        $category = $this->categories->create($data, withoutFormattingValues: true);

        Event::dispatch('catalog.category.create.after', $category);

        return (int) $category->id;
    }

    protected function code(string $name): string
    {
        $base = substr(trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower(Str::ascii($name))), '_'), 0, 180) ?: 'category_'.substr(md5($name), 0, 8);
        $code = $base;

        for ($number = 2; DB::table('categories')->where('code', $code)->exists(); $number++) {
            $code = "{$base}_{$number}";
        }

        return $code;
    }
}
