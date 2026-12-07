<?php

namespace Webkul\CalculatedAttribute\Services;

use Illuminate\Support\Facades\Schema;
use Webkul\Attribute\Models\Attribute;
use Webkul\Attribute\Repositories\AttributeRepository;

/**
 * A lightweight view of the attribute table: which attributes exist, which are
 * calculated, and how each one scopes its value.
 *
 * Only what formulas need is read: every calculated attribute, and the
 * attributes their formulas reference, chunked through the repository. Any
 * other code is looked up on demand the first time it is asked about, so an
 * installation with thousands of attributes and a handful of formulas never
 * loads its whole attribute table. The rows are flattened into plain arrays:
 * the export loop reads this per product per channel-locale pair, and
 * Astrotomic's translatable models resolve configuration on every property
 * read — the same trap documented in the product Exporter, which precomputes
 * its own flat attribute metadata for exactly this reason.
 *
 * The snapshot lives no longer than one request or one queued job: the binding
 * is `scoped()`, so Octane and the queue worker discard it between units of
 * work rather than serving yesterday's attribute list. Within a request, a save
 * invalidates it through the `catalog.attribute.*` events.
 */
class AttributeRegistry
{
    /**
     * How many codes are looked up per query.
     */
    protected const CHUNK = 500;

    /**
     * The attribute columns the snapshot needs.
     */
    protected const COLUMNS = ['code', 'type', 'formula', 'value_per_locale', 'value_per_channel'];

    /**
     * Attributes loaded so far, by code.
     *
     * @var array<string, array{type: string, formula: string|null, per_locale: bool, per_channel: bool}>|null
     */
    protected ?array $attributes = null;

    /**
     * Codes looked up that do not exist.
     *
     * @var array<string, true>
     */
    protected array $missing = [];

    protected ?bool $hasCalculated = null;

    /**
     * Incremented on every flush. Anything caching work derived from the
     * snapshot compares this instead of subscribing to events of its own.
     */
    protected int $version = 0;

    /**
     * Create the attribute registry.
     */
    public function __construct(
        protected AttributeRepository $attributeRepository,
    ) {}

    /**
     * Codes of attributes of type `calculated`, in a stable order.
     *
     * @return array<int, string>
     */
    public function calculatedCodes(): array
    {
        if (! $this->hasCalculated()) {
            return [];
        }

        return array_keys(array_filter(
            $this->all(),
            static fn (array $meta): bool => $meta['type'] === Attribute::CALCULATED_FIELD_TYPE
        ));
    }

    /**
     * Whether any calculated attribute exists at all.
     *
     * Answered with one count query and remembered for the snapshot, so the
     * product page, the API and every export batch can ask it without loading
     * the attribute table on an installation that does not use the feature.
     * The column check is skipped too: a `calculated` row can only have been
     * saved once this package's migration added the column.
     */
    public function hasCalculated(): bool
    {
        if ($this->attributes !== null) {
            return $this->hasCalculated ??= in_array(
                Attribute::CALCULATED_FIELD_TYPE,
                array_column($this->attributes, 'type'),
                true
            );
        }

        return $this->hasCalculated ??= $this->attributeRepository
            ->count(['type' => Attribute::CALCULATED_FIELD_TYPE]) > 0;
    }

    /**
     * Determine if the attribute is of the calculated type.
     */
    public function isCalculated(string $code): bool
    {
        return ($this->meta($code)['type'] ?? null) === Attribute::CALCULATED_FIELD_TYPE;
    }

    /**
     * Determine if an attribute with the given code exists.
     */
    public function exists(string $code): bool
    {
        return $this->meta($code) !== null;
    }

    /**
     * Get the stored formula of an attribute, or null when it has none.
     */
    public function formula(string $code): ?string
    {
        return $this->meta($code)['formula'] ?? null;
    }

    /**
     * The identifiers the given formula may reference: the attribute codes it
     * mentions that exist and are valid expression identifiers, plus the
     * system variables.
     *
     * Only the names the formula itself mentions are looked up, so parsing a
     * new formula on save never loads the whole attribute table. A code that
     * is not a valid identifier (an attribute code may legally start with a
     * digit) can never be named by the grammar anyway.
     *
     * @return array<int, string>
     */
    public function allowedNamesFor(string $formula): array
    {
        $mentioned = array_filter(
            self::identifiersIn($formula),
            fn (string $code): bool => ! in_array($code, FormulaValidator::SYSTEM_VARIABLES, true) && $this->exists($code)
        );

        return array_values(array_unique(array_merge(array_values($mentioned), FormulaValidator::SYSTEM_VARIABLES)));
    }

    /**
     * Get every word in a formula that could name an attribute.
     *
     * A superset on purpose: function names and words inside string literals
     * are included and simply turn out not to be attributes.
     *
     * @return array<int, string>
     */
    public static function identifiersIn(string $formula): array
    {
        preg_match_all('/[a-zA-Z_\x7f-\xff][a-zA-Z0-9_\x7f-\xff]*/', $formula, $matches);

        return array_values(array_unique($matches[0]));
    }

    /**
     * The identity of the current snapshot.
     */
    public function version(): int
    {
        return $this->version;
    }

    /**
     * Codes of the calculated attributes whose formula text mentions `$code`.
     *
     * Textual containment alone is not enough — `price` must not match
     * `price_net` — so the match is on a word boundary, and the caller confirms
     * the hit against the parsed dependency list.
     *
     * @return array<int, string>
     */
    public function formulasMentioning(string $code): array
    {
        if ($code === '') {
            return [];
        }

        $pattern = '/\b'.preg_quote($code, '/').'\b/';

        return array_keys(array_filter(
            $this->all(),
            fn (array $meta): bool => $meta['type'] === Attribute::CALCULATED_FIELD_TYPE
                && is_string($meta['formula'])
                && preg_match($pattern, $meta['formula']) === 1
        ));
    }

    /**
     * The attributes loaded so far: every calculated attribute and everything
     * their formulas reference, plus any code asked about since.
     *
     * The column is guarded rather than the table: the attribute type is
     * registered by this package's service provider, so a boot that happens
     * before this package's migration has run (a fresh install, or an upgrade
     * mid-deploy) degrades to "no calculated attributes" instead of throwing on
     * every product page.
     *
     * @return array<string, array{type: string, formula: string|null, per_locale: bool, per_channel: bool}>
     */
    public function all(): array
    {
        if ($this->attributes !== null) {
            return $this->attributes;
        }

        if (! $this->hasCalculated() || ! Schema::hasColumn('attributes', 'formula')) {
            return $this->attributes = [];
        }

        $this->attributes = [];

        $this->remember($this->attributeRepository->findWhere(
            ['type' => Attribute::CALCULATED_FIELD_TYPE],
            self::COLUMNS
        ));

        $referenced = [];

        foreach ($this->attributes as $meta) {
            foreach (self::identifiersIn((string) $meta['formula']) as $code) {
                $referenced[$code] = true;
            }
        }

        $this->load(array_keys($referenced));

        return $this->attributes;
    }

    /**
     * Get one attribute's metadata, looking it up if it has not been loaded yet.
     *
     * @return array{type: string, formula: string|null, per_locale: bool, per_channel: bool}|null
     */
    public function meta(string $code): ?array
    {
        $attributes = $this->all();

        if (! isset($attributes[$code]) && ! isset($this->missing[$code])) {
            $this->load([$code]);
        }

        return $this->attributes[$code] ?? null;
    }

    /**
     * Look up the given codes that are neither loaded nor known to be missing.
     *
     * @param  array<int, string>  $codes
     */
    protected function load(array $codes): void
    {
        $wanted = array_values(array_filter(
            $codes,
            fn (string $code): bool => $code !== '' && ! isset($this->attributes[$code]) && ! isset($this->missing[$code])
        ));

        foreach (array_chunk($wanted, self::CHUNK) as $chunk) {
            $this->remember($this->attributeRepository->findWhereIn('code', $chunk, self::COLUMNS));

            foreach ($chunk as $code) {
                if (! isset($this->attributes[$code])) {
                    $this->missing[$code] = true;
                }
            }
        }
    }

    /**
     * Flatten attribute rows into the snapshot.
     *
     * @param  iterable<object>  $rows
     */
    protected function remember(iterable $rows): void
    {
        foreach ($rows as $row) {
            $this->attributes[(string) $row->code] = [
                'type'        => (string) $row->type,
                'formula'     => isset($row->formula) ? (string) $row->formula : null,
                'per_locale'  => (bool) $row->value_per_locale,
                'per_channel' => (bool) $row->value_per_channel,
            ];
        }
    }

    /**
     * Read an attribute's value out of a product `values` array, honouring the
     * attribute's own scope flags.
     *
     * Mirrors Attribute::getValueFromProductValues() without needing the model.
     *
     * @param  array<string, mixed>  $values  variant-resolved product values
     */
    public function valueFrom(array $values, string $code, ?string $channel, ?string $locale): mixed
    {
        $meta = $this->meta($code);

        if ($meta === null) {
            return null;
        }

        if ($meta['per_locale'] && $meta['per_channel']) {
            return $values['channel_locale_specific'][$channel][$locale][$code] ?? null;
        }

        if ($meta['per_channel']) {
            return $values['channel_specific'][$channel][$code] ?? null;
        }

        if ($meta['per_locale']) {
            return $values['locale_specific'][$locale][$code] ?? null;
        }

        return $values['common'][$code] ?? null;
    }

    /**
     * Write a computed value into a product `values` array under the scope the
     * attribute declares.
     *
     * @param  array<string, mixed>  $values
     */
    public function placeValue(array &$values, string $code, mixed $value, ?string $channel, ?string $locale): void
    {
        $meta = $this->meta($code);

        if ($meta === null) {
            return;
        }

        if ($meta['per_locale'] && $meta['per_channel']) {
            $values['channel_locale_specific'][$channel][$locale][$code] = $value;

            return;
        }

        if ($meta['per_channel']) {
            $values['channel_specific'][$channel][$code] = $value;

            return;
        }

        if ($meta['per_locale']) {
            $values['locale_specific'][$locale][$code] = $value;

            return;
        }

        $values['common'][$code] = $value;
    }

    /**
     * Drop the cached snapshot. Needed after an attribute is created or edited
     * within the same request, and by tests.
     */
    public function flush(): void
    {
        $this->attributes = null;
        $this->missing = [];
        $this->hasCalculated = null;
        $this->version++;
    }
}
