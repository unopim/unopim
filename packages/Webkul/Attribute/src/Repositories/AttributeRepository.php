<?php

namespace Webkul\Attribute\Repositories;

use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Webkul\Attribute\Contracts\Attribute;
use Webkul\Attribute\Models\AttributeFamily;
use Webkul\Core\Eloquent\Repository;
use Webkul\Core\Traits\HtmlPurifier;

class AttributeRepository extends Repository
{
    use HtmlPurifier;

    const BOOLEAN_FIELDS = ['is_required', 'is_unique', 'enable_wysiwyg', 'is_filterable', 'ai_translate', 'enable_templates'];

    const TEMPLATE_SETTINGS = ['type', 'validation', 'is_unique', 'enable_templates'];

    protected $attributes = [];

    /**
     * Create a new repository instance.
     */
    public function __construct(
        protected AttributeOptionRepository $attributeOptionRepository,
        Container $container
    ) {
        parent::__construct($container);
    }

    /**
     * Specify model class name.
     */
    public function model(): string
    {
        return Attribute::class;
    }

    /**
     * Create attribute.
     *
     * @return Attribute
     */
    public function create(array $data)
    {
        $validatedData = $this->validateUserInput($data);

        $this->ensureTemplatesAreSupported($validatedData);

        $options = $validatedData['options'] ?? [];

        unset($validatedData['options']);

        $attribute = $this->model->create($validatedData);

        if (in_array($attribute->type, ['select', 'multiselect', 'checkbox']) && $options) {
            foreach ($options as $optionInputs) {
                $this->attributeOptionRepository->create(array_merge($optionInputs, [
                    'attribute_id' => $attribute->id,
                ]));
            }
        }

        return $attribute;
    }

    /**
     * Update attribute.
     *
     * @param  int  $id
     * @param  string  $attribute
     * @return Attribute
     */
    public function update(array $data, $id, $attribute = 'id')
    {
        $validatedData = $this->validateUserInput($data);

        $attribute = $this->find($id);

        $this->ensureTemplatesAreSupported($validatedData, $attribute);

        $hasOptions = in_array($attribute->type, ['select', 'multiselect', 'checkbox']) && isset($data['options']);

        if ($hasOptions) {
            $this->ensureOptionsBelongToAttribute($data['options'], $attribute);

            $this->ensureUsedOptionsAreKept($data['options']);
        }

        if ($attribute->code === 'sku' && isset($data['is_filterable']) && $data['is_filterable'] === 0) {
            $data['is_filterable'] = 1;
        }

        if (! $hasOptions) {
            $attribute->update($this->withoutUnchangedFlags($validatedData, $attribute));

            return $attribute;
        }

        $attribute->getConnection()->transaction(function () use ($attribute, $validatedData, $data): void {
            $attribute->update($this->withoutUnchangedFlags($validatedData, $attribute));

            foreach ($data['options'] as $optionId => $optionInputs) {
                if ($optionInputs['isNew'] == 'true') {
                    if (empty($optionInputs['code'])) {
                        $optionInputs['code'] = 'option_'.strtolower(Str::random(8));
                    }
                    $this->attributeOptionRepository->create(array_merge($optionInputs, [
                        'attribute_id' => $attribute->id,
                    ]));
                } elseif ($optionInputs['isDelete'] == 'true') {
                    $this->attributeOptionRepository->delete($optionId);
                } else {
                    $this->attributeOptionRepository->update(array_merge($optionInputs, [
                        'attribute_id' => $attribute->id,
                    ]), $optionId);
                }
            }
        });

        return $attribute;
    }

    /**
     * Postgres hands these columns back as PHP booleans, so submitting the same
     * flag as 0/1 reads as dirty and rewrites the row — plus an audit entry —
     * on every save, even a label-only one.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withoutUnchangedFlags(array $data, Attribute $attribute): array
    {
        foreach (self::BOOLEAN_FIELDS as $field) {
            if (
                array_key_exists($field, $data)
                && (int) $attribute->{$field} === (int) $data[$field]
            ) {
                unset($data[$field]);
            }
        }

        return $data;
    }

    /**
     * Determine if the given settings leave templates disabled or describe an attribute that can hold them.
     */
    public function supportsTemplates(array $data, ?Attribute $attribute = null): bool
    {
        $candidate = ($attribute ? clone $attribute : $this->model->newInstance())
            ->forceFill(Arr::only($data, self::TEMPLATE_SETTINGS));

        return ! $candidate->enable_templates || $candidate->canHoldTemplate();
    }

    /**
     * Reject existing option ids that do not belong to the attribute, before anything is written.
     */
    private function ensureOptionsBelongToAttribute(array $options, Attribute $attribute): void
    {
        $optionIds = array_keys(array_filter(
            $options,
            fn (mixed $optionInputs): bool => ($optionInputs['isNew'] ?? null) != 'true',
        ));

        if ($optionIds === []) {
            return;
        }

        $ownedIds = $attribute->options()
            ->whereIn('id', $optionIds)
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        if (array_diff(array_map(intval(...), $optionIds), $ownedIds) !== []) {
            throw ValidationException::withMessages([
                'options' => trans('validation.exists', ['attribute' => 'options']),
            ]);
        }
    }

    /**
     * Reject an update that deletes an option products still hold, reading the flags as the option loop does.
     */
    private function ensureUsedOptionsAreKept(array $options): void
    {
        $deletedIds = array_keys(array_filter(
            $options,
            fn (mixed $optionInputs): bool => is_array($optionInputs)
                && ($optionInputs['isNew'] ?? null) != 'true'
                && ($optionInputs['isDelete'] ?? null) == 'true',
        ));

        if ($deletedIds !== [] && $this->attributeOptionRepository->usedByProducts($deletedIds) !== []) {
            throw ValidationException::withMessages([
                'options' => trans('admin::app.catalog.attributes.edit.option.delete-in-use'),
            ]);
        }
    }

    private function ensureTemplatesAreSupported(array $data, ?Attribute $attribute = null): void
    {
        if (! $this->supportsTemplates($data, $attribute)) {
            throw ValidationException::withMessages([
                'enable_templates' => trans('admin::app.catalog.attributes.create.templates-unsupported'),
            ]);
        }
    }

    /**
     * Validate user input.
     */
    public function validateUserInput(array $data): array
    {
        if (isset($data['type']) && $data['type'] !== 'text') {
            unset($data['is_unique']);
        }

        // Cast boolean fields to 0/1 — unchecked checkboxes send null/empty
        // which violates PostgreSQL NOT NULL constraints.
        foreach (self::BOOLEAN_FIELDS as $boolField) {
            if (array_key_exists($boolField, $data)) {
                $data[$boolField] = (int) (bool) $data[$boolField];
            }
        }

        if (
            ($data['type'] ?? null) === 'textarea'
            && ! empty($data['enable_wysiwyg'])
            && ! empty($data['default_value'])
        ) {
            $data['default_value'] = $this->purifyText($data['default_value']);
        }

        return $data;
    }

    /**
     * Get product default attributes.
     *
     * @param  array  $codes
     * @return Collection
     */
    public function getProductDefaultAttributes($codes = null)
    {
        $attributeColumns = [
            'id',
            'code',
            'value_per_channel',
            'value_per_locale',
            'type',
        ];

        if (
            ! is_array($codes)
            && ! $codes
        ) {
            return $this->findWhereIn('code', [
                'name',
                'description',
                'short_description',
                'url_key',
                'price',
                'special_price',
                'special_price_from',
                'special_price_to',
                'status',
            ], $attributeColumns);
        }

        if (in_array('*', $codes)) {
            return $this->all($attributeColumns);
        }

        return $this->findWhereIn('code', $codes, $attributeColumns);
    }

    /**
     * Get family attributes.
     *
     * @param  \Webkul\Attribute\Contracts\AttributeFamily  $attributeFamily
     * @return Attribute
     */
    public function getFamilyAttributes($attributeFamily)
    {
        if (array_key_exists($attributeFamily->id, $this->attributes)) {
            return $this->attributes[$attributeFamily->id];
        }

        return $this->attributes[$attributeFamily->id] = $attributeFamily->customAttributes;
    }

    /**
     * Get partials.
     */
    public function getPartial(): array
    {
        $attributes = $this->model->all();

        $trimmed = [];

        foreach ($attributes as $attribute) {
            if ($attribute->code != 'tax_category_id'
            && (
                in_array($attribute->type, ['select', 'multiselect'])
                || $attribute->code == 'sku'
            )) {
                $trimmed[] = [
                    'id'      => $attribute->id,
                    'name'    => $attribute->admin_name,
                    'type'    => $attribute->type,
                    'code'    => $attribute->code,
                    'options' => $attribute->options,
                ];
            }
        }

        return $trimmed;
    }

    public function findVariantOption(string $attribute, string $option)
    {
        return $this->queryBuilder()->scopeQuery(function ($query) use ($attribute, $option) {
            $query->join('attribute_options', 'attributes.id', '=', 'attribute_options.attribute_id')
                ->whereIn('attributes.type', AttributeFamily::ALLOWED_VARIANT_OPTION_TYPES)
                ->where('attributes.code', $attribute)
                ->where('attribute_options.code', $option);

            return $query;
        })->get();
    }

    /**
     * This function returns a query builder instance for the Attribute model.
     * It eager loads the 'translations' relationship for the Attribute.
     *
     * @return Builder
     */
    public function queryBuilder()
    {
        return $this->with(['translations']);
    }

    /**
     * Get Attribute list by search query
     */
    public function getAttributeListBySearch(string $search, array $columns = ['*'], array $excludeTypes = []): array
    {
        // Resolve ambiguous columns — `name` lives on attribute_translations, not attributes.
        $resolvedColumns = array_map(function ($col) {
            if ($col === '*') {
                return 'attributes.*';
            }
            if ($col === 'name') {
                return 'attribute_name.name as name';
            }

            return str_contains($col, '.') ? $col : 'attributes.'.$col;
        }, $columns);

        $query = DB::table('attributes')
            ->select($resolvedColumns)
            ->leftJoin('attribute_translations as attribute_name', function ($join): void {
                $join->on('attribute_name.attribute_id', '=', 'attributes.id')
                    ->where('attribute_name.locale', '=', core()->getRequestedLocaleCode());
            })
            ->where(function (\Illuminate\Contracts\Database\Query\Builder $query) use ($search): void {
                $query->where('attributes.code', 'LIKE', '%'.$search.'%')
                    ->orWhere('attribute_name.name', 'LIKE', '%'.$search.'%');
            });

        if ($excludeTypes !== []) {
            $query->whereNotIn('attributes.type', $excludeTypes);
        }

        return $query->get()->toArray();
    }
}
