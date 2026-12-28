<?php

namespace Webkul\SmartImport\Sources;

use Webkul\SmartImport\Analysis\ColumnProfile;
use Webkul\SmartImport\Analysis\DetectedTable;
use Webkul\SmartImport\Analysis\ScopeDetector;
use Webkul\SmartImport\Catalog\ScopedName;
use Webkul\SmartImport\Catalog\Targets;
use Webkul\SmartImport\Contracts\RecipeSource;
use Webkul\SmartImport\Recipe\Recipe;
use Webkul\SmartImport\Services\RunDefaults;

/**
 * Columns named like a target, or like one of its usual names.
 */
class NameSource implements RecipeSource
{
    protected const array NUMBER_WORDS = ['no', 'nr', 'num', 'number', 'nummer', 'numéro', 'numero', '#', '№'];

    /**
     * Use catalog targets and scope suffixes to map supplier column names.
     */
    public function __construct(
        protected Targets $targets,
        protected RunDefaults $defaults,
        protected ScopedName $scoped,
        protected ScopeDetector $scopes,
    ) {}

    /**
     * Propose a recipe definition for a file, or null to leave it to the next source.
     */
    public function propose(DetectedTable $table, array $profiles): ?array
    {
        $defaults = $this->defaults->make($this->scopes->detect($profiles), $this->defaults->recent($table->columns));
        $filled = array_filter($profiles, fn (ColumnProfile $profile): bool => ! $profile->isEmpty());
        $columns = array_column($filled, 'samples', 'column');
        $matches = $this->match($columns, $defaults['family']);
        $mapped = array_values($matches);
        $byColumn = array_column($filled, null, 'column');

        return [
            'version'  => Recipe::VERSION,
            'targets'  => array_map(fn (string $column, string $target): array => $this->entry($defaults['family'], $column, $target, $byColumn[$column]), array_map(strval(...), array_keys($matches)), $mapped),
            'defaults' => $defaults,
            'reasons'  => $this->classify($matches, $columns, $defaults['family']),
            'variants' => ['axes' => array_intersect(['group', 'parent', 'children'], $mapped) === [] ? [] : array_values(array_intersect(config('smart_import.axes', []), $mapped))],
        ];
    }

    /**
     * Recipe target for a column mapped to a field: its scope, clean-up and, for a gallery, the join.
     *
     * @return array<string, mixed>
     */
    public function entry(string $family, string $column, string $target, ColumnProfile $profile): array
    {
        return [
            'from'       => $column,
            'to'         => $target,
            ...$this->scoped->of($column, $family, $target),
            'transforms' => $this->targets->transforms($family, $target, $profile->decimal, $profile->samples, $profile->separator),
            ...$this->targets->isGallery($family, $target) ? ['join' => true] : [],
        ];
    }

    /**
     * Target of each column whose name is known, using every target once per locale, channel and currency.
     *
     * @param  array<string, list<string>>  $columns  Sample values by column name
     * @return array<string, string>
     */
    public function match(array $columns, string $family): array
    {
        $names = $this->names($family);
        $matches = [];
        $taken = [];

        foreach ($columns as $column => $samples) {
            [$target, $scope] = $this->named((string) $column, $names, $family);
            $slot = $target.'|'.implode('|', $scope);

            if ($target !== null && ! isset($taken[$slot]) && $this->fits($target, $samples)) {
                $matches[$column] = $target;
                $taken[$slot] = true;
            }
        }

        $matches = array_filter($matches, fn (string $target, int|string $column): bool => ! $this->isMediaTarget($family, $target) || $this->isMedia((string) $column, $columns[$column]), ARRAY_FILTER_USE_BOTH);
        $matches += $this->matchMedia(array_diff_key($columns, $matches), $family, $matches);

        return $matches + $this->matchEndings(array_diff_key($columns, $matches), $names, $matches);
    }

    /**
     * Why each matched column got its target: name, synonym, ending or media.
     *
     * @param  array<string, list<string>>  $columns  Sample values by column name
     * @return array<string, string>
     */
    public function reasons(array $columns, string $family): array
    {
        return $this->classify($this->match($columns, $family), $columns, $family);
    }

    /**
     * @param  array<string, string>  $matches
     * @param  array<string, list<string>>  $columns
     * @return array<string, string>
     */
    protected function classify(array $matches, array $columns, string $family): array
    {
        $names = $this->names($family);
        $targets = array_column($this->targets->all($family), null, 'id');
        $reasons = [];

        foreach (array_intersect_key($columns, $matches) as $column => $samples) {
            $target = $matches[$column];
            $column = (string) $column;
            $own = $names[self::key($column)] ?? null;
            $stem = $own === null ? $names[self::key($this->scoped->split($column)[0])] ?? null : null;

            $reasons[$column] = match (true) {
                $own === $target && $this->isNamed($column, $target, $targets) => 'name',
                $own === $target                                               => 'synonym',
                $stem === $target                                              => $this->isNamed($this->scoped->split($column)[0], $target, $targets) ? 'name' : 'synonym',
                $this->isMediaTarget($family, $target)                         => 'media',
                default                                                        => 'ending',
            };
        }

        return $reasons;
    }

    /**
     * @param  array<string, array<string, mixed>>  $targets
     */
    protected function isNamed(string $name, string $target, array $targets): bool
    {
        $key = self::key($name);

        return $key === self::key($target) || $key === self::key((string) ($targets[$target]['label'] ?? ''));
    }

    /**
     * Target a column is named after, and the scope its name ends in, such as "Name (de_DE)".
     *
     * @param  array<string, string>  $names
     * @return array{0: string|null, 1: array<string, string>}
     */
    protected function named(string $column, array $names, string $family): array
    {
        $target = $names[self::key($column)] ?? null;

        if ($target !== null) {
            return [$target, $this->scoped->of($column, $family, $target)];
        }

        [$name, $scope] = $this->scoped->split($column);
        $target = $scope === [] ? null : $names[self::key($name)] ?? null;

        return $target !== null && $this->scoped->fits($family, $target, $scope) ? [$target, $scope] : [null, []];
    }

    /**
     * Image columns share the family's gallery, or fill its image fields one by one.
     *
     * @param  array<string, list<string>>  $columns
     * @param  array<string, string>  $matches
     * @return array<string, string>
     */
    protected function matchMedia(array $columns, string $family, array $matches): array
    {
        $fields = array_filter($this->targets->all($family), fn (array $target): bool => in_array($target['type'], ['image', 'gallery'], true));
        $gallery = array_find($fields, fn (array $target): bool => $target['type'] === 'gallery')['id'] ?? null;
        $free = array_values(array_diff(array_column($fields, 'id'), $matches, [$gallery]));
        $found = [];

        foreach ($columns as $column => $samples) {
            if ($this->isMedia((string) $column, $samples)) {
                $target = $gallery ?? array_shift($free);

                if ($target !== null) {
                    $found[$column] = $target;
                }
            }
        }

        return $found;
    }

    protected function isMediaTarget(string $family, string $target): bool
    {
        return array_any($this->targets->all($family), fn (array $field): bool => $field['id'] === $target && in_array($field['type'], ['image', 'gallery'], true));
    }

    /**
     * Columns whose name ends in a known one, such as "Final SKU"; two candidates for a target mean neither is certain.
     *
     * @param  array<string, list<string>>  $columns
     * @param  array<string, string>  $names
     * @param  array<string, string>  $matches
     * @return array<string, string>
     */
    protected function matchEndings(array $columns, array $names, array $matches): array
    {
        $allowed = array_diff(config('smart_import.name_endings.targets', []), $matches);
        $found = [];

        foreach ($columns as $column => $samples) {
            $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower((string) $column), flags: PREG_SPLIT_NO_EMPTY) ?: [];

            if (isset($names[self::key((string) $column)]) || array_intersect($words, config('smart_import.name_endings.except', [])) !== []) {
                continue;
            }

            for ($start = 1; $start < count($words); $start++) {
                $target = $names[self::key(implode(' ', array_slice($words, $start)))] ?? null;

                if ($target !== null) {
                    if (in_array($target, $allowed, true) && $this->fits($target, $samples)) {
                        $found[$target][] = (string) $column;
                    }

                    break;
                }
            }
        }

        return array_flip(array_map(
            fn (array $candidates): string => $candidates[0],
            array_filter($found, fn (array $candidates): bool => count($candidates) === 1),
        ));
    }

    /**
     * Whether the values can be the target's: bare addresses only fit media and links, and numbers shortened by a spreadsheet identify nothing.
     *
     * @param  list<string>  $samples
     */
    public function fits(string $target, array $samples): bool
    {
        $isAll = fn (string $pattern): bool => $samples !== [] && array_all($samples, fn (string $sample): bool => preg_match($pattern, $sample) === 1);

        return match (true) {
            in_array($target, ['sku', 'group', 'parent', 'categories', 'name', ...config('smart_import.axes', [])], true) => ! $isAll('/^https?:\/\//i'),
            $target === 'type'                                                                                            => $samples !== [] && array_all($samples, fn (string $sample): bool => array_key_exists(mb_strtolower(trim($sample)), (array) config('product_types', []))),
            in_array($target, config('smart_import.gtin_attributes', []), true)                                           => ! array_any($samples, fn (string $sample): bool => preg_match('/^\d([.,]\d+)?E\+?\d+$/i', $sample) === 1),
            default                                                                                                       => true,
        };
    }

    /**
     * @return array<string, string>
     */
    protected function names(string $family): array
    {
        $names = [];

        foreach (config('smart_import.synonyms', []) as $target => $synonyms) {
            foreach ($this->targets->exists($family, $target) ? $synonyms : [] as $synonym) {
                $names[self::key($synonym)] = $target;
            }
        }

        foreach ($this->targets->all($family) as $target) {
            $names[self::key($target['label'])] = $target['id'];
        }

        foreach ($this->targets->all($family) as $target) {
            $names[self::key($target['id'])] = $target['id'];
        }

        return $names;
    }

    /**
     * A column name reduced to lower-case words, without dates, for comparing names.
     */
    public static function key(string $name): string
    {
        $words = preg_split('/[^\p{L}\p{N}#№]+/u', mb_strtolower(self::withoutDates($name)), flags: PREG_SPLIT_NO_EMPTY) ?: [];

        return implode('', array_map(fn (string $word): string => in_array($word, self::NUMBER_WORDS, true) ? 'number' : $word, $words));
    }

    /**
     * A column name without the dates exports stamp on it, such as "Stock (2026-12-01)", which change from file to file.
     */
    public static function withoutDates(string $name): string
    {
        $name = (string) preg_replace('~(?<!\d)(\d{4}[-/.]\d{1,2}[-/.]\d{1,2}|\d{1,2}[-/.]\d{1,2}[-/.]\d{2,4})(?!\d)~u', '', $name);
        $name = (string) preg_replace('~\(\s*\)|\[\s*\]~u', '', $name);

        return trim((string) preg_replace('/\s{2,}/u', ' ', $name), " \t-_:|,");
    }

    /**
     * Target a column's usual name stands for, in any family.
     */
    public function known(string $column): ?string
    {
        $key = self::key($column);

        return array_find_key(
            config('smart_import.synonyms', []),
            fn (array $synonyms, string $target): bool => self::key($target) === $key || in_array($key, array_map(self::key(...), $synonyms), true),
        );
    }

    /**
     * Whether a column holds images: files or links that look like one, or any links under a name that says so.
     *
     * @param  list<string>  $samples
     */
    public function isMedia(string $column, array $samples): bool
    {
        $words = preg_split('/[^\p{L}]+/u', mb_strtolower($column), flags: PREG_SPLIT_NO_EMPTY) ?: [];
        $isAll = fn (string $pattern): bool => $samples !== [] && array_all($samples, fn (string $sample): bool => preg_match($pattern, $sample) === 1);

        return $isAll('/\.(jpe?g|jfif|png|gif|webp|bmp|tiff?)\b/i') && $isAll('/^\S/')
            || array_intersect($words, config('smart_import.media.words', [])) !== [] && $isAll('~^(https?:)?//|^data:image/|<img|=IMAGE\(|\(https?://~i');
    }
}
