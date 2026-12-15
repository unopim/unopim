<?php

namespace Webkul\SmartImport\Services;

use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Enums\VariantLevel;
use Webkul\Product\Repositories\VariantStructureRepository;
use Webkul\Product\Services\VariantStructureWriter;
use Webkul\SmartImport\Catalog\Catalog;
use Webkul\SmartImport\Catalog\Targets;
use Webkul\SmartImport\Models\SmartImportRow;
use Webkul\SmartImport\Models\SmartImportRun;
use Webkul\SmartImport\Recipe\Recipe;
use Webkul\SmartImport\Repositories\SmartImportRowRepository;

/**
 * Gives the family a variant structure for the axes of a file when it has none, so imported products with variants open on the variant screen.
 */
class StructureCreator
{
    protected const int CHUNK = 500;

    /**
     * Use the variant structure writer when the family's existing structures cannot supply the staged axes.
     */
    public function __construct(
        protected VariantStructureWriter $writer,
        protected VariantStructureRepository $structures,
        protected Catalog $catalog,
    ) {}

    /**
     * Whether the signed-in admin may add variant structures.
     */
    public static function isAllowed(): bool
    {
        return bouncer()->hasPermission('catalog.families.variant-structures.create');
    }

    /**
     * Create the structure once the rows are grouped; whether one was made.
     *
     * A field stays on the parent unless a variant states a value its parent does not share, and unique fields are the variant's.
     * A structure the family may not have, such as one on an axis that is no choice attribute, is left out.
     */
    public function ensure(SmartImportRun $run, Recipe $recipe): bool
    {
        $axes = array_values(array_unique($recipe->variants['axes'] ?? []));
        $code = (string) ($recipe->defaults['family'] ?? '');
        $family = $this->catalog->family($code);

        if ($axes === [] || $family === null || ! self::isAllowed() || $this->catalog->structure($code, $axes) !== null) {
            return false;
        }

        if (! $run->rows()->where('type', ProductType::Configurable->value)->exists()) {
            return false;
        }

        if (array_diff($axes, $family->getConfigurableAttributes()->pluck('code')->all()) !== []) {
            return false;
        }

        $fields = $this->variantFields($run, $code, $axes);

        try {
            return $family->getConnection()->transaction(function () use ($family, $code, $axes, $fields): bool {
                $family->newQuery()->whereKey($family->id)->lockForUpdate()->firstOrFail(['id']);
                $this->catalog->forget();

                if ($this->catalog->structure($code, $axes) !== null) {
                    return false;
                }

                $this->writer->create($family, [
                    'code'       => $this->code($family->id, $axes),
                    'name'       => implode(' / ', array_map(fn (string $axis): string => (string) ($this->catalog->attributes($code)[$axis]->name ?? $axis), $axes)),
                    'levels'     => 1,
                    'axes'       => ['level_1' => $axes],
                    'placements' => [VariantLevel::Variant->value => $fields],
                ]);

                return true;
            });
        } catch (ValidationException) {
            return false;
        } finally {
            $this->catalog->forget();
        }
    }

    /**
     * @param  list<string>  $axes
     * @return list<string>
     */
    protected function variantFields(SmartImportRun $run, string $family, array $axes): array
    {
        $attributes = $this->catalog->attributes($family);
        $own = [];

        foreach ($attributes as $code => $attribute) {
            if ($attribute->is_unique) {
                $own[$code] = true;
            }
        }

        $rows = resolve(SmartImportRowRepository::class);
        $run->rows()->whereNotNull('parent_sku')->chunkById(self::CHUNK, function (Collection $variants) use ($run, $rows, &$own): void {
            $parents = $rows->firstBySku($run->id, $variants->pluck('parent_sku'));

            foreach ($variants as $variant) {
                $shared = $this->values($parents->get($variant->parent_sku));

                foreach ($this->values($variant) as $key => $value) {
                    if (($shared[$key] ?? null) !== $value) {
                        $own[explode("\n", $key, 2)[0]] = true;
                    }
                }
            }
        });

        return array_values(array_filter(
            array_map(strval(...), array_keys($own)),
            fn (string $code): bool => isset($attributes[$code]) && ! in_array($code, [...$axes, ...Targets::STRUCTURAL], true),
        ));
    }

    /**
     * Values of a row by field and scope.
     *
     * @return array<string, string>
     */
    protected function values(?SmartImportRow $row): array
    {
        $values = [];

        foreach ($row->fields ?? [] as $field) {
            $values[implode("\n", [$field['to'], $field['locale'] ?? '', $field['channel'] ?? '', $field['currency'] ?? ''])] = (string) $field['value'];
        }

        return $values;
    }

    /**
     * @param  list<string>  $axes
     */
    protected function code(int $familyId, array $axes): string
    {
        $base = substr('by_'.implode('_', $axes), 0, 180);
        $code = $base;

        for ($number = 2; $this->structures->findByFamilyAndCode($familyId, $code) !== null; $number++) {
            $code = "{$base}_{$number}";
        }

        return $code;
    }
}
