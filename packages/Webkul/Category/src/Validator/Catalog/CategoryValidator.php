<?php

namespace Webkul\Category\Validator\Catalog;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Webkul\Category\Repositories\CategoryFieldRepository;
use Webkul\Category\Repositories\CategoryRepository;
use Webkul\Category\Validator\FieldValidator;
use Webkul\Core\Repositories\ChannelRepository;
use Webkul\Core\Rules\Code;

class CategoryValidator extends FieldValidator
{
    /**
     * The category fields named in the request being validated, loaded once per validate() call.
     */
    protected ?Collection $requestedCategoryFields = null;

    /**
     * Create a new controller instance.
     */
    public function __construct(
        protected CategoryRepository $categoryRepository,
        protected CategoryFieldRepository $categoryFieldRepository,
        protected ChannelRepository $channelRepository
    ) {}

    /**
     * Validates the category data based on the provided request data and optional category ID.
     *
     * @param  array  $requestData  The request data containing category information.
     * @param  int|null  $id  The optional category ID. If provided, the method will perform additional checks.
     *
     * @example
     * [
     *    'code' => 'root',
     *    'parent' => NULL,
     *    'additional_data' => [
     *       'common' => [
     *         'vendor' => 'Akeneo',
     *       ],
     *       'locale_specific' => [
     *         'de_DE' => [
     *             'name' => 'Name (de_DE)',
     *             'description' => '<p>Description (de_DE)</p>',
     *         ],
     *         'en_US' => [
     *             'name' => 'Name (en_US)',
     *             'description' => '<p>Description (en_US)</p>',
     *         ],
     *         'fr_FR' => [
     *             'name' => 'Name (fr_FR)',
     *             'description' => '<p>Description (fr_FR)</p>',
     *         ],
     *       ],
     *     ],
     *  ]
     */
    public function validate(array $requestData, ?int $id = null): \Illuminate\Contracts\Validation\Validator|array
    {
        if ($id) {
            $isUpdateCategory = $this->isUpdateCategory($requestData, $id);
            if ($isUpdateCategory instanceof \Illuminate\Contracts\Validation\Validator) {
                return $isUpdateCategory;
            }
        }

        $this->requestedCategoryFields = is_array($requestData['additional_data'] ?? null)
            ? $this->getCategoryFields($this->getRequestFields($requestData))
            : null;

        try {
            $unknownFieldsValidate = $this->unknownFieldsValidate($requestData);
            if ($unknownFieldsValidate instanceof \Illuminate\Contracts\Validation\Validator && $unknownFieldsValidate->fails()) {
                return $unknownFieldsValidate;
            }

            $fieldScopeValidate = $this->fieldScopeValidate($requestData);
            if ($fieldScopeValidate instanceof \Illuminate\Contracts\Validation\Validator && $fieldScopeValidate->fails()) {
                return $fieldScopeValidate;
            }
        } finally {
            $this->requestedCategoryFields = null;
        }

        $inputFieldsValidate = $this->inputFieldValidate($requestData, $id);
        if ($inputFieldsValidate instanceof \Illuminate\Contracts\Validation\Validator && $inputFieldsValidate->fails()) {
            return $inputFieldsValidate;
        }

        return [];
    }

    /**
     * Validates whether the category can be updated based on the provided request data and category ID.
     *
     * @param  array  $requestData  The request data containing category information.
     * @param  int  $id  The category ID to be updated.
     * @return array|\Illuminate\Contracts\Validation\Validator
     */
    protected function isUpdateCategory(array $requestData, int $id)
    {
        if (! empty($requestData['parent_id']) && $this->isRelatedToChannel($id)) {
            $validator = Validator::make([], []);
            $validator->after(function ($validator): void {
                $validator->errors()->add('error', trans('admin::app.catalog.categories.can-not-update'));
            });

            return $validator;
        }

        return [];
    }

    /**
     * It checks for unknown fields and returns a validator instance if any unknown fields are found.
     *
     * @param  array  $requestData  The request data containing category information.
     * @return array|\Illuminate\Contracts\Validation\Validator
     */
    protected function unknownFieldsValidate(array $requestData)
    {
        if (! array_key_exists('additional_data', $requestData)) {
            return [];
        }

        $requestedFields = $this->getRequestFields($requestData);

        $existsFields = ($this->requestedCategoryFields ?? $this->getCategoryFields($requestedFields))->pluck('code')->toArray();

        $unknownFields = array_diff($requestedFields, $existsFields);

        if ($unknownFields !== []) {
            $validator = Validator::make([], []);
            $validator->after(function ($validator) use ($unknownFields): void {
                $validator->errors()->add('additional_data', trans('admin::app.catalog.categories.unknown-fields', ['fields' => implode(', ', $unknownFields)]));
            });

            return $validator;
        }

        return [];
    }

    /**
     * Reject fields sent under the wrong scope.
     *
     * A locale specific field under "common" or a common field under "locale_specific" skips the scope-keyed validation rules and HTML purification, and is never read back by the admin.
     */
    protected function fieldScopeValidate(array $requestData): array|\Illuminate\Contracts\Validation\Validator
    {
        if (! is_array($requestData['additional_data'] ?? null)) {
            return [];
        }

        $commonCodes = $this->getCommonRequestFields($requestData);
        $localeCodes = $this->getLocaleSpecificRequestFields($requestData);

        if ($commonCodes === [] && $localeCodes === []) {
            return [];
        }

        $perLocale = ($this->requestedCategoryFields ?? $this->getCategoryFields($this->getRequestFields($requestData)))
            ->pluck('value_per_locale', 'code');

        $misplacedLocaleFields = array_filter($commonCodes, fn (int|string $code): bool => (bool) $perLocale->get($code));
        $misplacedCommonFields = array_filter($localeCodes, fn (int|string $code): bool => $perLocale->has($code) && ! $perLocale->get($code));

        if ($misplacedLocaleFields === [] && $misplacedCommonFields === []) {
            return [];
        }

        $validator = Validator::make([], []);
        $validator->after(function (\Illuminate\Validation\Validator $validator) use ($misplacedLocaleFields, $misplacedCommonFields): void {
            if ($misplacedLocaleFields !== []) {
                $validator->errors()->add('additional_data', trans('admin::app.catalog.categories.locale-specific-fields', ['fields' => implode(', ', $misplacedLocaleFields)]));
            }

            if ($misplacedCommonFields !== []) {
                $validator->errors()->add('additional_data', trans('admin::app.catalog.categories.common-fields', ['fields' => implode(', ', $misplacedCommonFields)]));
            }
        });

        return $validator;
    }

    /**
     * Validates the input fields of the category based on the provided request data and category ID.
     *
     * @param  array  $requestData  The request data containing category information.
     * @param  int|null  $id  The category ID to be validated. If null, it indicates a new category.
     * @return array|\Illuminate\Contracts\Validation\Validator
     */
    protected function inputFieldValidate(array $requestData, ?int $id)
    {
        if (! array_key_exists('additional_data', $requestData)) {
            return [];
        }

        $existsFields = $this->getCategoryFields();

        $rules = $this->inputFieldsRules($existsFields, $requestData, $id);

        if (! $id) {
            $rules['code'] = ['required', 'unique:categories,code', new Code];
        }

        return Validator::make($requestData, $rules);
    }

    /**
     * Retrieves the fields present in the request data for categories.
     *
     * @param  array  $requestData  The request data containing category information.
     * @return array An array containing the fields present in the request data.
     */
    protected function getRequestFields(array $requestData): array
    {
        return array_merge($this->getLocaleSpecificRequestFields($requestData), $this->getCommonRequestFields($requestData));
    }

    /**
     * Get the field codes sent under "common".
     */
    protected function getCommonRequestFields(array $requestData): array
    {
        $common = $requestData['additional_data']['common'] ?? null;

        return is_array($common) ? array_keys($common) : [];
    }

    /**
     * Get the field codes sent under "locale_specific", across every locale.
     */
    protected function getLocaleSpecificRequestFields(array $requestData): array
    {
        $codes = [];

        foreach ((array) ($requestData['additional_data']['locale_specific'] ?? []) as $details) {
            $codes = array_merge($codes, is_array($details) ? array_keys($details) : []);
        }

        return array_values(array_unique($codes));
    }

    /**
     * Retrieves category fields based on the provided requested fields.
     * If no requested fields are provided, it fetches all active category fields.
     *
     * @param  array  $requestedFields  An optional array containing the codes of requested category fields.
     * @return Collection A collection of category fields.
     */
    protected function getCategoryFields($requestedFields = [])
    {
        return empty($requestedFields) ? $this->categoryFieldRepository->orderBy('position')->findByField('status', true) : $this->categoryFieldRepository->orderBy('position')->findWhereIn('code', $requestedFields);
    }

    /**
     * Check whether the current category is related to a channel or not.
     * If the category is assigned as root to any channel it can not have parent category.
     *
     * This method will fetch all root category ids from the channel. If `id` is present,
     * then it is not deletable and can not have a parent category.
     */
    protected function isRelatedToChannel(int $categoryId): bool
    {
        return (bool) $this->channelRepository->pluck('root_category_id')->contains($categoryId);
    }
}
