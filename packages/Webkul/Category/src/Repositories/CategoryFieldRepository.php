<?php

namespace Webkul\Category\Repositories;

use Illuminate\Container\Container;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Webkul\Category\Contracts\CategoryField;
use Webkul\Category\Services\CategoryFieldValueService;
use Webkul\Core\Eloquent\Repository;

class CategoryFieldRepository extends Repository
{
    protected array $fieldWithOptions = [
        'select',
        'multiselect',
        'checkbox',
    ];

    /**
     * Create a new category field repository instance
     */
    public function __construct(
        Container $container,
        protected CategoryFieldOptionRepository $categoryFieldOptionRepository,
        protected CategoryFieldValueService $categoryFieldValueService
    ) {
        parent::__construct($container);
    }

    /**
     * Specify Model class name
     */
    public function model(): string
    {
        return CategoryField::class;
    }

    /**
     * Create a new category field according to type and options
     *
     * @return CategoryField
     */
    public function create(array $data)
    {
        $data = $this->withoutStaleRegexPattern($data);
        $data = $this->withWysiwygOnlyForTextarea($data, $data['type'] ?? null);

        $categoryField = parent::create($data);

        if (
            ! in_array($categoryField->type, $this->fieldWithOptions)
            || ! isset($data['options'])
        ) {
            return $categoryField;
        }

        foreach ($data['options'] as $option) {
            $this->categoryFieldOptionRepository->create(array_merge($option, [
                'category_field_id' => $categoryField->id,
            ]));
        }

        return $categoryField;
    }

    /**
     * Update a category field in the database and its options if present.
     *
     * @param  int  $id
     * @return CategoryField
     */
    public function update(array $data, $id)
    {
        $data = $this->withoutStaleRegexPattern($data);

        if (! empty($data['options']) && is_array($data['options'])) {
            $this->ensureOptionsBelongToField($data['options'], (int) $id);
        }

        $existing = $this->find($id);

        $data = $this->withWysiwygOnlyForTextarea($data, $data['type'] ?? $existing?->type);

        $wasPerLocale = (bool) $existing?->value_per_locale;

        $categoryField = parent::update($data, $id);

        if (array_key_exists('value_per_locale', $data) && (bool) $categoryField->value_per_locale !== $wasPerLocale) {
            $this->categoryFieldValueService->moveValues($categoryField->code, (bool) $categoryField->value_per_locale);
        }

        if (
            ! in_array($categoryField->type, $this->fieldWithOptions)
            || ! isset($data['options'])
        ) {
            return $categoryField;
        }

        foreach ($data['options'] as $optionId => $option) {
            if ($option['isNew'] == 'true') {
                $this->categoryFieldOptionRepository->create(array_merge($option, [
                    'category_field_id' => $categoryField->id,
                ]));

                continue;
            }

            if ($option['isDelete'] == 'true') {
                $this->categoryFieldOptionRepository->delete($optionId);
            } else {
                $this->categoryFieldOptionRepository->update(array_merge($option, [
                    'category_field_id' => $categoryField->id,
                ]), $optionId);
            }
        }

        return $categoryField;
    }

    /**
     * Force enable_wysiwyg off unless the field is a textarea.
     */
    protected function withWysiwygOnlyForTextarea(array $data, ?string $type): array
    {
        if ($type !== null && $type !== 'textarea') {
            $data['enable_wysiwyg'] = 0;
        }

        return $data;
    }

    /**
     * Reject existing option ids that belong to another category field, before anything is written.
     *
     * @throws ValidationException
     */
    protected function ensureOptionsBelongToField(array $options, int $categoryFieldId): void
    {
        $existingIds = collect($options)
            ->reject(fn (mixed $option): bool => is_array($option) && ($option['isNew'] ?? null) == 'true')
            ->keys()
            ->map(fn (int|string $optionId): int => (int) $optionId)
            ->unique();

        if ($existingIds->isEmpty()) {
            return;
        }

        $ownedCount = $this->find($categoryFieldId)?->options()->whereIn('id', $existingIds->all())->count() ?? 0;

        if ($ownedCount !== $existingIds->count()) {
            throw ValidationException::withMessages([
                'options' => trans('validation.exists', ['attribute' => 'options']),
            ]);
        }
    }

    protected function withoutStaleRegexPattern(array $data): array
    {
        if (array_key_exists('validation', $data) && $data['validation'] !== 'regex') {
            $data['regex_pattern'] = null;
        }

        return $data;
    }

    /**
     * Retrieves active category fields by section
     */
    public function getActiveCategoryFieldsBySection(string $section = 'left'): Collection
    {
        return $this->where(['status' => 1, 'section' => $section])->with(['translations', 'options', 'options.translations'])->orderBy('position')->get();
    }

    /**
     * Retrieves active category fields
     */
    public function getActiveCategoryFields(): Collection
    {
        return $this->where(['status' => 1])->orderBy('position')->get();
    }

    public function queryBuilder()
    {
        return $this->with(['translations']);
    }

    /**
     * Get Category field list by search query
     */
    public function getCategoryFieldListBySearch(string $search, array $columns = ['*'], array $excludeTypes = []): array
    {
        $query = DB::table('category_fields')
            ->select($columns)
            ->leftJoin('category_field_translations as requested_category_field_translation', function ($join): void {
                $join->on('requested_category_field_translation.category_field_id', '=', 'category_fields.id')
                    ->where('requested_category_field_translation.locale', '=', core()->getRequestedLocaleCode());
            })
            ->where(function (Builder $query) use ($search): void {
                $query->where('category_fields.code', 'LIKE', '%'.$search.'%')
                    ->orWhere('requested_category_field_translation.name', 'LIKE', '%'.$search.'%');
            });

        if ($excludeTypes !== []) {
            $query->whereNotIn('category_fields.type', $excludeTypes);
        }

        return $query->get()->toArray();
    }
}
