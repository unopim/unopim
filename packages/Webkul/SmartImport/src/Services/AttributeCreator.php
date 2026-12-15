<?php

namespace Webkul\SmartImport\Services;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Webkul\Attribute\Contracts\AttributeFamily;
use Webkul\Attribute\Repositories\AttributeFamilyRepository;
use Webkul\Attribute\Repositories\AttributeGroupRepository;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Attribute\Rules\NotSupportedAttributes;
use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Catalog\Targets;
use Webkul\SmartImport\Media\MediaLibrary;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Recipe\Text;
use Webkul\SmartImport\Sources\NameSource;

/**
 * Gives every column without a field an attribute: one the catalog has already, else a new one.
 */
class AttributeCreator
{
    protected const int MAX_OPTIONS = 30;

    /**
     * Columns already mapped, by attribute code.
     *
     * @var array<string, true>
     */
    protected array $taken = [];

    /**
     * Attribute types by code.
     *
     * @var array<string, string>
     */
    protected array $types = [];

    /**
     * Attribute codes by how the code, and how a name, is compared.
     *
     * @var array{codes: array<string, string>, names: array<string, array<string, true>>}
     */
    protected array $known = ['codes' => [], 'names' => []];

    /**
     * Attribute names by code.
     *
     * @var array<string, string>
     */
    protected array $labels = [];

    /**
     * Whether attributes are only planned, not created.
     */
    protected bool $isPreview = false;

    /**
     * Match columns and uploaded media against existing attributes before extending a family.
     */
    public function __construct(
        protected AttributeRepository $attributes,
        protected AttributeFamilyRepository $families,
        protected AttributeGroupRepository $groups,
        protected Catalog $catalog,
        protected NameSource $names,
        protected MediaLibrary $library,
    ) {}

    /**
     * Whether the current user may add attributes and put them in a family.
     */
    public static function isAllowed(): bool
    {
        return bouncer()->hasPermission('catalog.attributes.create') && bouncer()->hasPermission('catalog.families.edit');
    }

    /**
     * What each column without a field would get, without creating anything.
     *
     * @return array<int, array{code: string, name: string, type: string, exists: bool}>
     */
    public function preview(SmartImportRun $run, string $family, ?string $currency, string $locale): array
    {
        $this->load();
        $this->isPreview = true;
        $this->taken = array_fill_keys(array_column($run->definition['targets'] ?? [], 'to'), true);
        $mapped = array_column($run->definition['targets'] ?? [], 'from');
        $input = ['family' => $family, 'currency' => $currency, 'locale' => $locale];
        $created = [];
        $plan = [];

        try {
            foreach ($run->analysis['columns'] ?? [] as $index => $column) {
                if ($column['filled'] === 0 || in_array($column['column'], $mapped, true)) {
                    continue;
                }

                $code = $this->forColumn($column, $input, $created);

                if ($code === null) {
                    continue;
                }

                $plan[$index] = [
                    'code'   => $code,
                    'name'   => $this->labels[$code] ?? $code,
                    'type'   => in_array($code, $created, true) && ($this->types[$code] ?? null) === 'text' && $this->isNumber($column) ? 'number' : $this->types[$code] ?? 'text',
                    'exists' => ! in_array($code, $created, true),
                ];

                $this->taken[$code] = true;
            }
        } finally {
            $this->isPreview = false;
        }

        return $plan;
    }

    /**
     * The choices with a target for every column the user did not leave out, and the codes of new attributes.
     * Without "create_attributes", only the columns listed in "create_indexes" get one.
     *
     * When another admin creates the same attribute at that moment, the work runs once more and uses theirs.
     * Before listeners run inside each attempt and may run twice. Defer external side effects until after commit.
     *
     * @param  array<string, mixed>  $input
     * @return array{columns: array<int, string|null>, created: list<string>}
     */
    public function create(SmartImportRun $run, array $input): array
    {
        try {
            return $this->createOnce($run, $input);
        } catch (UniqueConstraintViolationException) {
            $this->catalog->forget();

            return $this->createOnce($run, $input);
        }
    }

    /**
     * The "after" events wait for the commit, so listeners never act on an attribute a rollback or the retry removes.
     *
     * @param  array<string, mixed>  $input
     * @return array{columns: array<int, string|null>, created: list<string>}
     */
    protected function createOnce(SmartImportRun $run, array $input): array
    {
        return DB::transaction(function () use ($run, $input): array {
            $this->load();

            $family = $this->families->findOneByField('code', $input['family']);
            $columns = $input['columns'];
            $this->taken = array_fill_keys(array_filter($columns), true);
            $created = [];
            $used = [];

            foreach ($run->analysis['columns'] ?? [] as $index => $column) {
                $isChosen = ($input['create_attributes'] ?? false) || in_array($index, $input['create_indexes'] ?? [], true);

                if (! $isChosen || ($columns[$index] ?? null) !== null || $column['filled'] === 0 || in_array($column['column'], $input['skipped'], true)) {
                    continue;
                }

                $code = $this->forColumn($column, $input, $created);

                if ($code !== null) {
                    $columns[$index] = $code;
                    $this->taken[$code] = true;
                    $used[] = $code;
                }
            }

            if ($this->needsMedia($run, $input['family']) && array_intersect(['image', 'gallery'], array_map(fn (string $code): string => $this->types[$code] ?? '', array_keys($this->taken))) === []) {
                $used[] = $this->forMedia('', $input, $created);
            }

            $this->addToFamily($family, array_unique($used));

            $this->catalog->forget();

            return ['columns' => $columns, 'created' => $created];
        });
    }

    /**
     * Images uploaded with the file are matched by SKU, so they need an image attribute even when no column names one.
     */
    public function needsMedia(SmartImportRun $run, string $family): bool
    {
        return $this->library->files($run) !== [] && $this->catalog->mediaAttribute($family) === null;
    }

    /**
     * Type that holds the values of a column safely; text unless the values clearly say otherwise.
     *
     * @param  array{column: string, filled: int, distinct: int, samples: list<string>}  $column
     */
    public function type(array $column, ?string $currency): string
    {
        $samples = $column['samples'];
        $isAll = fn (string $pattern): bool => $samples !== [] && array_all($samples, fn (string $sample): bool => preg_match($pattern, $sample) === 1);
        $isNumber = $isAll('/^\D{0,4}\d[\d.,\s\']*\D{0,4}$/u');

        return match (true) {
            $isAll('/^\S.*\.(pdf|docx?|pptx?|rtf)(\?\S*)?$/iu')                                                                          => 'file',
            array_any($samples, fn (string $sample): bool => mb_strlen($sample) >= 120 || preg_match('/\n|<\w+[^>]*>/', $sample) === 1)  => 'textarea',
            $column['distinct'] <= 2 && $this->isYesNo($samples)                                                                         => 'boolean',
            $isAll('/^\d{4}-\d{2}-\d{2}$/')                                                                                              => 'date',
            (string) $currency !== '' && $isNumber && Text::isPriceName($column['column'])                                               => 'price',
            $isAll('~^https?://~i')                                                                                                      => 'text',
            $this->isAxis($column)                                                                                                       => 'select',
            ! $isNumber && $this->isList($column)                                                                                        => 'multiselect',
            ! $isNumber && $this->isChoice($column)                                                                                      => 'select',
            default                                                                                                                      => 'text',
        };
    }

    /**
     * Whether every value of the column is a number, stored as one or typed as plain digits.
     *
     * @param  array{filled: int, numbers?: int, plainNumbers?: int, column?: string, samples?: list<string>}  $column
     */
    protected function isNumber(array $column): bool
    {
        return $column['filled'] > 0
            && max($column['numbers'] ?? 0, $column['plainNumbers'] ?? 0) === $column['filled']
            && ! $this->isCode($column);
    }

    /**
     * Barcodes and long or zero-led digit runs identify things rather than count them, so they stay plain text.
     *
     * @param  array{column?: string, samples?: list<string>}  $column
     */
    protected function isCode(array $column): bool
    {
        $samples = $column['samples'] ?? [];

        return in_array(NameSource::key((string) ($column['column'] ?? '')), array_map(NameSource::key(...), config('smart_import.gtin_attributes', [])), true)
            || array_any($samples, fn (string $sample): bool => preg_match('/^0\d/', trim($sample)) === 1)
            || ($samples !== [] && array_all($samples, fn (string $sample): bool => preg_match('/^\d{8,}$/', trim($sample)) === 1));
    }

    /**
     * @param  list<string>  $samples
     */
    protected function isYesNo(array $samples): bool
    {
        $words = array_map(mb_strtolower(...), [...config('smart_import.booleans.true', []), ...config('smart_import.booleans.false', [])]);

        return $samples !== [] && array_all($samples, fn (string $sample): bool => ! is_numeric($sample) && in_array(mb_strtolower(trim($sample)), $words, true));
    }

    /**
     * @param  array{column: string, filled: int, distinct: int, samples: list<string>}  $column
     */
    protected function isChoice(array $column): bool
    {
        return $column['filled'] >= 20
            && $column['distinct'] <= self::MAX_OPTIONS
            && $column['filled'] >= $column['distinct'] * 5
            && array_all($column['samples'], fn (string $sample): bool => mb_strlen($sample) <= 60);
    }

    /**
     * Whether the column is one the variants of a product usually differ by.
     *
     * @param  array{column: string}  $column
     */
    protected function isAxis(array $column): bool
    {
        return in_array($this->names->known($column['column']), config('smart_import.axes', []), true);
    }

    /**
     * Whether cells hold several choices from a short list, such as "Cotton, Wool" or "Cotton|Wool".
     * A short file shows it when most cells are lists and each choice comes back in other cells.
     *
     * @param  array{filled: int, samples: list<string>, lists?: int, entries?: int, separator?: string|null, listed?: int}  $column
     */
    protected function isList(array $column): bool
    {
        $lists = $column['lists'] ?? 0;
        $entries = $column['entries'] ?? 0;
        $isFrequent = $column['filled'] >= 20 && $column['filled'] >= $entries * 5;
        $isRepeated = $lists * 2 >= $column['filled'] && ($column['listed'] ?? 0) >= $entries * 2;

        return $lists > 0
            && $entries <= self::MAX_OPTIONS
            && ($isFrequent || $isRepeated)
            && array_all($column['samples'], fn (string $sample): bool => array_all(explode($column['separator'] ?? ',', $sample), fn (string $entry): bool => mb_strlen(trim($entry)) <= 60));
    }

    /**
     * @param  array{column: string, filled: int, distinct: int, samples: list<string>}  $column
     * @param  array<string, mixed>  $input
     * @param  list<string>  $created
     */
    protected function forColumn(array $column, array $input, array &$created): ?string
    {
        $name = $column['column'];
        $key = NameSource::key($name);

        if ($key === '') {
            return null;
        }

        if ($this->names->isMedia($name, $column['samples'])) {
            return $this->forMedia($name, $input, $created);
        }

        $same = isset($this->known['codes'][$key]) ? [$this->known['codes'][$key] => true] : $this->known['names'][$key] ?? [];

        if ($same !== []) {
            $code = (string) array_key_first($same);

            return count($same) === 1 && $this->isFree($code) && $this->names->fits($code, $column['samples']) ? $code : null;
        }

        $synonym = $this->names->known($name);

        if ($synonym !== null && ! $this->names->fits($synonym, $column['samples'])) {
            return null;
        }

        if ($synonym !== null && isset($this->types[$synonym]) && $this->isFree($synonym)) {
            return $synonym;
        }

        $type = $this->type($column, $input['currency'] ?? null);

        return $this->add($name, $type, $input['locale'], $created, $type === 'text' && $this->isNumber($column) ? 'number' : null);
    }

    /**
     * All image columns share one gallery.
     *
     * @param  array<string, mixed>  $input
     * @param  list<string>  $created
     */
    protected function forMedia(string $name, array $input, array &$created): string
    {
        $gallery = array_find(
            [...array_map(strval(...), array_keys($this->taken)), ...array_keys($this->catalog->attributes($input['family'])), 'images', 'gallery'],
            fn (string $code): bool => ($this->types[$code] ?? null) === 'gallery',
        );

        return $gallery ?? $this->add(trim((string) preg_replace(['/[\s_#\-]*(?<!\p{L})\d+(?![\p{L}\d])/u', '/\s{2,}/'], ['', ' '], $name)) ?: $name, 'gallery', $input['locale'], $created);
    }

    /**
     * @param  list<string>  $created
     */
    protected function add(string $name, string $type, string $locale, array &$created, ?string $validation = null): string
    {
        $name = NameSource::withoutDates($name) ?: $name;
        $defaultGallery = $type === 'gallery' && $name === '';
        $code = $this->code($defaultGallery ? 'images' : $name);
        $translations = [];

        foreach (array_unique([$locale, app()->getLocale()]) as $language) {
            $label = $defaultGallery ? trans('admin::app.catalog.products.edit.images.title', [], $language) : $name;
            $translations[$language] = ['name' => mb_substr($label, 0, 191)];
        }

        $data = [
            'code'              => $code,
            'type'              => $type,
            'validation'        => $validation,
            'is_required'       => 0,
            'is_unique'         => 0,
            'value_per_locale'  => 0,
            'value_per_channel' => 0,
            ...$type === 'select' ? ['swatch_type' => 'text'] : [],
            ...$translations,
        ];

        if (! $this->isPreview) {
            Event::dispatch('catalog.attribute.create.before');

            $attribute = $this->attributes->create($data);

            DB::afterCommit(function () use ($attribute): void {
                Event::dispatch('catalog.attribute.create.after', $attribute);
            });
        }

        $this->types[$code] = $type;
        $name = $defaultGallery ? $translations[app()->getLocale()]['name'] : $name;
        $this->labels[$code] = $name;
        $this->known['codes'][NameSource::key($code)] = $code;
        $this->known['names'][NameSource::key($name)][$code] = true;

        return $created[] = $code;
    }

    /**
     * Names the importer or the mapping screen reserves get an ending.
     */
    protected function code(string $name): string
    {
        $words = trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower(Str::ascii($name))), '_');
        $base = substr($words, 0, 150) ?: 'attribute_'.substr(md5($name), 0, 8);

        if (in_array($base, [...NotSupportedAttributes::ATTRIBUTE_CODES, ...Targets::STRUCTURAL, 'variant_structure'], true)) {
            $base .= '_attribute';
        }

        $code = $base;

        for ($number = 2; isset($this->types[$code]); $number++) {
            $code = "{$base}_{$number}";
        }

        return $code;
    }

    protected function isFree(string $code): bool
    {
        return ! isset($this->taken[$code]) && ! in_array($code, Targets::STRUCTURAL, true);
    }

    /**
     * Index every attribute by code and name. Matching compares normalised names, which SQL cannot, so the index
     * is built in pieces and kept until an attribute is added or changed.
     */
    protected function load(): void
    {
        $version = DB::table('attributes')->selectRaw('count(*) as total, max(updated_at) as changed')->first();
        $translations = DB::table('attribute_translations')->selectRaw('count(*) as total, max(id) as last')->first();

        $key = 'smart_import.attribute_index.'.hash('sha256', implode('|', [
            app()->getLocale(), $version?->total, $version?->changed, $translations?->total, $translations?->last,
        ]));

        [$this->types, $this->labels, $this->known] = Cache::remember($key, now()->addMinutes(10), fn (): array => $this->index());
    }

    /**
     * @return array{0: array<string, string>, 1: array<string, string>, 2: array{codes: array<string, string>, names: array<string, array<string, true>>}}
     */
    protected function index(): array
    {
        $types = $labels = [];
        $known = ['codes' => [], 'names' => []];
        $locale = app()->getLocale();

        DB::table('attributes')->select(['id', 'code', 'type'])->chunkById(1000, function (Collection $attributes) use (&$types, &$labels, &$known, $locale): void {
            $codes = $attributes->pluck('code', 'id');

            foreach ($attributes as $attribute) {
                $types[$attribute->code] = $attribute->type;
                $known['codes'][NameSource::key($attribute->code)] = $attribute->code;
            }

            $names = DB::table('attribute_translations')
                ->whereIn('attribute_id', $codes->keys())
                ->whereNotNull('name')
                ->where('name', '!=', '')
                ->orderBy('id')
                ->get(['attribute_id', 'locale', 'name']);

            foreach ($names as $name) {
                $code = $codes[$name->attribute_id];

                if (! isset($labels[$code]) || $name->locale === $locale) {
                    $labels[$code] = (string) $name->name;
                }

                $known['names'][NameSource::key($name->name)][$code] = true;
            }
        });

        return [$types, $labels, $known];
    }

    /**
     * New attributes join the family's first group; its other groups are stated as kept.
     *
     * @param  array<int, string>  $codes
     */
    protected function addToFamily(AttributeFamily $family, array $codes): void
    {
        $missing = array_values(array_diff($codes, $family->customAttributes()->pluck('attributes.code')->all()));

        if ($missing === []) {
            return;
        }

        $mappings = $family->attributeFamilyGroupMappings()->orderBy('position')->get();
        $mapping = $mappings->first();
        $present = [];

        foreach ($mapping?->customAttributes()->get() ?? [] as $attribute) {
            $present[] = ['id' => $attribute->id, 'position' => (int) $attribute->pivot->position];
        }

        $position = max([0, ...array_column($present, 'position')]);
        $ids = $this->attributes->findWhereIn('code', $missing)->pluck('id', 'code');

        foreach ($missing as $code) {
            $present[] = ['id' => $ids[$code], 'position' => ++$position];
        }

        Event::dispatch('catalog.attribute_family.update.before', $family->id);

        $updated = $this->families->update([
            'attribute_groups' => [
                $mapping->attribute_group_id ?? $this->groups->first()->id => array_filter([
                    'attribute_groups_mapping' => $mapping?->id,
                    'position'                 => $mapping->position ?? 1,
                    'custom_attributes'        => $present,
                ]),
            ],
            'retained_group_mappings' => $mappings->pluck('id')->all(),
        ], $family->id);

        DB::afterCommit(function () use ($updated): void {
            Event::dispatch('catalog.attribute_family.update.after', $updated);
        });
    }
}
