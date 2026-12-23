<?php

namespace Webkul\DataTransfer\Helpers\Importers\AttributeOption;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Webkul\Attribute\Repositories\AttributeOptionRepository;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Attribute\Rules\ConfinedSwatchPath;
use Webkul\Core\Repositories\LocaleRepository;
use Webkul\Core\Rules\Code;
use Webkul\DataTransfer\Contracts\JobTrackBatch as JobTrackBatchContract;
use Webkul\DataTransfer\Helpers\Import;
use Webkul\DataTransfer\Helpers\Importers\AbstractImporter;
use Webkul\DataTransfer\Helpers\Importers\Attribute\Storage as AttributeStorage;
use Webkul\DataTransfer\Repositories\JobTrackBatchRepository;
use Webkul\Product\Exceptions\ProductOptionInUseException;

class Importer extends AbstractImporter
{
    public const ERROR_DUPLICATE_CODE = 'duplicate_code';

    public const ERROR_CODE_NOT_FOUND_FOR_DELETE = 'code_not_found_to_delete';

    public const ERROR_AMBIGUOUS_CODE_FOR_DELETE = 'ambiguous_code_to_delete';

    public const ERROR_NOT_FOUND_LOCALE = 'locale_not_exist';

    public const ERROR_INVALID_ATTRIBUTE = 'invalid_attribute';

    public const ERROR_USED_BY_PRODUCTS = 'option_used_by_products';

    /**
     * Permanent entity columns
     */
    protected array $validColumnNames = [
        'attribute_code',
        'code',
        'locale',
        'label',
        'sort_order',
        'swatch_value',
    ];

    /**
     * Current Batch Attribute Option codes
     */
    protected array $attributeOptionCodesInBatch = [];

    /**
     * Swatch type per attribute id, loaded once so the path rule never queries per row; an empty string means none is set.
     *
     * @var array<int, string>
     */
    protected array $swatchTypes = [];

    /**
     * Permanent entity columns
     */
    protected array $permanentAttributes = ['code', 'attribute_code', 'locale'];

    /**
     * Permanent entity column
     */
    protected string $masterAttributeCode = 'id';

    /**
     * Error message templates
     */
    protected array $messages = [
        self::ERROR_DUPLICATE_CODE            => 'data_transfer::app.importers.attribute-options.validation.errors.duplicate-code',
        self::ERROR_CODE_NOT_FOUND_FOR_DELETE => 'data_transfer::app.importers.attribute-options.validation.errors.code_not_found_to_delete',
        self::ERROR_AMBIGUOUS_CODE_FOR_DELETE => 'data_transfer::app.importers.attribute-options.validation.errors.ambiguous-code-to-delete',
        self::ERROR_NOT_FOUND_LOCALE          => 'data_transfer::app.importers.attribute-options.validation.errors.locale-not-exist',
        self::ERROR_INVALID_ATTRIBUTE         => 'data_transfer::app.importers.attribute-options.validation.errors.invalid-attribute',
        self::ERROR_USED_BY_PRODUCTS          => 'data_transfer::app.importers.attribute-options.validation.errors.used-by-products',
    ];

    protected array $locales = [];

    /**
     * Ids of the options listed for deletion that products still hold, keyed by id.
     *
     * @var array<int, true>
     */
    protected array $usedOptionIds = [];

    public function __construct(
        protected JobTrackBatchRepository $importBatchRepository,
        protected AttributeOptionRepository $attributeOptionRepository,
        protected Storage $attributeOptionStorage,
        protected LocaleRepository $localeRepository,
        protected AttributeStorage $attributeStorage
    ) {
        parent::__construct($importBatchRepository);

        $this->initLocales();
    }

    /**
     * Resolve the swatch type of an attribute once per import run.
     */
    protected function swatchTypeOf(int $attributeId): string
    {
        return $this->swatchTypes[$attributeId] ??= (string) resolve(AttributeRepository::class)->find($attributeId)?->swatch_type;
    }

    protected function initErrorMessages(): void
    {
        foreach ($this->messages as $errorCode => $message) {
            $this->errorHelper->addErrorMessage($errorCode, trans($message));
        }

        parent::initErrorMessages();
    }

    protected function initLocales(): void
    {
        $this->locales = $this->localeRepository->getActiveLocales()->pluck('code')->toArray();
    }

    public function validateData(): void
    {
        $this->attributeOptionStorage->init();
        $this->attributeStorage->init();
        $this->permanentAttributes = $this->import->action == Import::ACTION_DELETE
            ? ['code']
            : ['code', 'attribute_code', 'locale'];

        $this->usedOptionIds = $this->import->action == Import::ACTION_DELETE
            ? array_fill_keys($this->usedOptionIdsInSource(), true)
            : [];

        parent::validateData();
    }

    /**
     * Check every option the delete file lists against the products in one pass.
     *
     * @return array<int, int>
     */
    protected function usedOptionIdsInSource(): array
    {
        $source = $this->getSource();

        $optionIds = [];

        for ($source->rewind(); $source->valid(); $source->next()) {
            $rowData = $source->current();

            $id = isset($rowData['code']) ? $this->getAttributeOptionIdForDelete($rowData) : null;

            if ($id) {
                $optionIds[] = $id;
            }
        }

        return $optionIds === [] ? [] : $this->attributeOptionRepository->usedByProducts($optionIds);
    }

    public function validateRow(array $rowData, int $rowNumber): bool
    {
        if (isset($this->validatedRows[$rowNumber])) {
            return ! $this->errorHelper->isRowInvalid($rowNumber);
        }

        $this->validatedRows[$rowNumber] = true;

        if ($this->import->action == Import::ACTION_DELETE) {
            $id = $this->getAttributeOptionIdForDelete($rowData);

            if ($id) {
                if (isset($this->usedOptionIds[$id])) {
                    $this->skipRow(
                        $rowNumber,
                        self::ERROR_USED_BY_PRODUCTS,
                        'code',
                        trans($this->messages[self::ERROR_USED_BY_PRODUCTS], ['code' => $rowData['code']])
                    );

                    return false;
                }

                return true;
            }

            if ($this->isAmbiguousCodeOnlyDelete($rowData)) {
                $this->skipRow(
                    $rowNumber,
                    self::ERROR_AMBIGUOUS_CODE_FOR_DELETE,
                    'code',
                    trans($this->messages[self::ERROR_AMBIGUOUS_CODE_FOR_DELETE], ['code' => $rowData['code']])
                );

                return false;
            }

            $this->skipRow($rowNumber, self::ERROR_CODE_NOT_FOUND_FOR_DELETE, $rowData['code']);

            return false;
        }

        if (empty($rowData['locale']) || ! in_array($rowData['locale'], $this->locales)) {
            $this->skipRow($rowNumber, self::ERROR_NOT_FOUND_LOCALE, 'locale', trans($this->messages[self::ERROR_NOT_FOUND_LOCALE]));

            return false;
        }

        if (empty($rowData['attribute_code']) || ! $this->attributeStorage->has($rowData['attribute_code'])) {
            $this->skipRow($rowNumber, self::ERROR_INVALID_ATTRIBUTE, 'attribute_code', trans($this->messages[self::ERROR_INVALID_ATTRIBUTE], ['code' => $rowData['attribute_code'] ?? '']));

            return false;
        }

        $attributeId = $this->attributeStorage->get($rowData['attribute_code']);
        $key = $this->optionKey($attributeId, $rowData['code']);
        $isUpdate = $this->attributeOptionStorage->has($rowData['code'], $attributeId) || isset($this->attributeOptionCodesInBatch[$key]);

        $codeRules = ['required', 'string', new Code];

        if (! $isUpdate) {
            $codeRules[] = Rule::unique('attribute_options', 'code')->where('attribute_id', $attributeId);
        }

        $validator = Validator::make($rowData, [
            'code'           => $codeRules,
            'attribute_code' => ['required', 'string'],
            'sort_order'     => ['nullable', 'integer'],
            'swatch_value'   => ['nullable', new ConfinedSwatchPath(null, ($rowData['swatch_value'] ?? '') === '' ? '' : $this->swatchTypeOf($attributeId))],
        ]);

        if ($validator->fails()) {
            $failedAttributes = $validator->failed();

            foreach ($validator->errors()->getMessages() as $attributeCode => $message) {
                $errorCode = array_key_first($failedAttributes[$attributeCode] ?? []);
                $this->skipRow($rowNumber, $errorCode, $attributeCode, current($message));
            }
        }

        $isValidRow = ! $this->errorHelper->isRowInvalid($rowNumber);

        if ($isValidRow) {
            $this->attributeOptionCodesInBatch[$key] = true;
        }

        return $isValidRow;
    }

    public function importBatch(JobTrackBatchContract $batch): bool
    {
        Event::dispatch('data_transfer.imports.batch.import.before', $batch);

        if ($batch->jobTrack->action == Import::ACTION_DELETE) {
            $this->deleteAttributeOptionData($batch);
        } else {
            $this->saveAttributeOptionData($batch);
        }

        $batch = $this->importBatchRepository->update([
            'state'   => Import::STATE_PROCESSED,
            'summary' => [
                'created' => $this->getCreatedItemsCount(),
                'updated' => $this->getUpdatedItemsCount(),
                'deleted' => $this->getDeletedItemsCount(),
            ],
        ], $batch->id);

        Event::dispatch('data_transfer.imports.batch.import.after', $batch);

        return true;
    }

    protected function deleteAttributeOptionData(JobTrackBatchContract $batch): bool
    {
        $this->attributeStorage->init();
        $this->attributeOptionStorage->load(Arr::pluck($batch->data, 'code'));

        $idsToDelete = [];

        foreach ($batch->data as $rowData) {
            $id = $this->getAttributeOptionIdForDelete($rowData);

            if (! $id) {
                continue;
            }

            $idsToDelete[$id] = $rowData['code'];
        }

        $usedIds = $idsToDelete === [] ? [] : $this->attributeOptionRepository->usedByProducts(array_keys($idsToDelete));

        foreach (array_intersect_key($idsToDelete, array_flip($usedIds)) as $code) {
            $this->jobLogger?->warning(trans($this->messages[self::ERROR_USED_BY_PRODUCTS], ['code' => $code]));
        }

        $idsToDelete = array_diff_key($idsToDelete, array_flip($usedIds));
        $this->deletedItemsCount = 0;

        foreach ($idsToDelete as $id => $code) {
            try {
                $this->deletedItemsCount += (int) $this->attributeOptionRepository->delete($id);
            } catch (ModelNotFoundException) {
                continue;
            } catch (ProductOptionInUseException) {
                $this->jobLogger?->warning(trans($this->messages[self::ERROR_USED_BY_PRODUCTS], ['code' => $code]));
            }
        }

        return true;
    }

    /**
     * Preserve unambiguous legacy deletes; never fall back for an invalid attribute.
     */
    protected function getAttributeOptionIdForDelete(array $rowData): ?int
    {
        if (isset($rowData['attribute_code']) && $rowData['attribute_code'] !== '') {
            $attributeId = $this->attributeStorage->get($rowData['attribute_code']);

            return $attributeId ? $this->attributeOptionStorage->get($rowData['code'], $attributeId) : null;
        }

        return $this->attributeOptionStorage->get($rowData['code']);
    }

    /**
     * A code-only delete is ambiguous when more than one attribute owns the code.
     */
    protected function isAmbiguousCodeOnlyDelete(array $rowData): bool
    {
        return (! isset($rowData['attribute_code']) || $rowData['attribute_code'] === '')
            && $this->attributeOptionStorage->isAmbiguous($rowData['code']);
    }

    /**
     * Build the batch key that identifies an option within its attribute.
     */
    protected function optionKey(int $attributeId, string $code): string
    {
        return $attributeId.':'.$code;
    }

    protected function saveAttributeOptionData(JobTrackBatchContract $batch): bool
    {
        $this->attributeStorage->init();

        $codes = Arr::pluck($batch->data, 'code');
        $this->attributeOptionStorage->load($codes);

        $attributeOptions = [];

        foreach ($batch->data as $rowData) {
            $this->prepareAttributeOptions($rowData, $attributeOptions);
        }

        $this->saveAttributeOptions($attributeOptions);

        return true;
    }

    public function prepareAttributeOptions(array $rowData, array &$attributeOptions): void
    {
        $attributeId = $this->attributeStorage->get($rowData['attribute_code']);

        if (! $attributeId) {
            return;
        }

        $isAttributeOption = $this->isAttributeOptionExist($rowData['code'], $attributeId);
        $key = $this->optionKey($attributeId, $rowData['code']);

        $data = [
            'code'             => $rowData['code'],
            'attribute_id'     => $attributeId,
            $rowData['locale'] => ['label' => $rowData['label'] ?? null],
        ];

        if (isset($rowData['sort_order']) && $rowData['sort_order'] !== '') {
            $data['sort_order'] = (int) $rowData['sort_order'];
        }

        if (isset($rowData['swatch_value'])) {
            $data['swatch_value'] = $rowData['swatch_value'];
        }

        if ($isAttributeOption || isset($attributeOptions['insert'][$key])) {
            $type = $isAttributeOption ? 'update' : 'insert';

            if (isset($attributeOptions[$type][$key])) {
                $attributeOptions[$type][$key] = array_replace_recursive(
                    $attributeOptions[$type][$key],
                    $data
                );
            } else {
                $attributeOptions[$type][$key] = $data;
            }
        } else {
            $attributeOptions['insert'][$key] = $data;
        }
    }

    public function saveAttributeOptions(array $attributeOptions): void
    {
        if (! empty($attributeOptions['update'])) {
            $this->updatedItemsCount += count($attributeOptions['update']);

            foreach ($attributeOptions['update'] as $optionData) {
                $id = $this->attributeOptionStorage->get($optionData['code'], $optionData['attribute_id']);
                $this->attributeOptionRepository->update($optionData, $id);
            }
        }

        if (! empty($attributeOptions['insert'])) {
            $this->createdItemsCount += count($attributeOptions['insert']);

            foreach ($attributeOptions['insert'] as $optionData) {
                $newOption = $this->attributeOptionRepository->create($optionData);

                if ($newOption) {
                    $this->attributeOptionStorage->set($optionData['code'], $newOption->id, $optionData['attribute_id']);
                }
            }
        }
    }

    public function isAttributeOptionExist(string $code, ?int $attributeId = null): bool
    {
        return $this->attributeOptionStorage->has($code, $attributeId);
    }
}
