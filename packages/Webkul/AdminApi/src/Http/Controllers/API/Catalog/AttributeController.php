<?php

namespace Webkul\AdminApi\Http\Controllers\API\Catalog;

use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;
use Webkul\AdminApi\ApiDataSource\Catalog\AttributeDataSource;
use Webkul\AdminApi\Http\Controllers\API\ApiController;
use Webkul\AdminApi\Http\Requests\Catalog\StoreAttributeRequest;
use Webkul\AdminApi\Http\Requests\Catalog\UpdateAttributeRequest;
use Webkul\Attribute\Repositories\AttributeOptionRepository;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Attribute\Rules\ConfinedSwatchPath;
use Webkul\Attribute\Rules\ValidSwatchValue;
use Webkul\Attribute\Support\AttributeDeletionGuard;
use Webkul\Core\Rules\Code;
use Webkul\Core\Rules\WithoutUploadedFiles;
use Webkul\Product\Exceptions\ProductOptionInUseException;

class AttributeController extends ApiController
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(
        protected AttributeRepository $attributeRepository,
        protected AttributeOptionRepository $attributeOptionRepository,
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(): JsonResponse
    {
        try {
            return app(AttributeDataSource::class)->toJson();
        } catch (\Exception $e) {
            return $this->storeExceptionLog($e);
        }
    }

    /**
     * Display a single result of the resource.
     */
    public function get(string $code): JsonResponse
    {
        try {
            return response()->json(app(AttributeDataSource::class)->getByCode($code));
        } catch (\Exception $e) {
            return $this->storeExceptionLog($e);
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreAttributeRequest $request): JsonResponse
    {
        $requestData = $request->all();

        if (array_is_list($requestData) && count($requestData) > 0) {
            return $this->validateErrorResponse([
                'payload' => [trans('admin::app.catalog.attributes.create.single-object-only')],
            ]);
        }

        $requestData = $this->setLabels($requestData);

        try {
            Event::dispatch('catalog.attribute.create.before');
            $attribute = $this->attributeRepository->create($requestData);
            Event::dispatch('catalog.attribute.create.after', $attribute);

            return $this->successResponse(
                trans('admin::app.catalog.attributes.create-success'),
                Response::HTTP_CREATED
            );
        } catch (\Exception $e) {
            return $this->storeExceptionLog($e);
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateAttributeRequest $request, string $code): JsonResponse
    {
        $attribute = $this->attributeRepository->findOneByField('code', $code);
        if (! $attribute) {
            return $this->modelNotFoundResponse(trans('admin::app.catalog.attributes.not-found', ['code' => $code]));
        }

        $immutable = array_intersect(['type', 'code', 'swatch_type', 'value_per_locale', 'value_per_channel', 'is_unique'], array_keys($request->all()));
        if (! empty($immutable)) {
            return $this->validateErrorResponse([
                'immutable' => [trans('admin::app.catalog.attributes.immutable-fields', ['fields' => implode(', ', $immutable)])],
            ]);
        }

        $requestData = $request->except(['type', 'code', 'swatch_type', 'value_per_locale', 'value_per_channel', 'is_unique']);

        $requestData = $this->setLabels($requestData);

        $denied = $this->deniedChildWrites($requestData['options'] ?? null, 'api.catalog.attributes', 'options')
            ?? $this->invalidOptionEntries(
                $requestData['options'] ?? null,
                fn (array $option): ValidatorContract => $this->optionValidate($option, $attribute->id, $attribute->swatch_type),
                ['swatch_value' => $this->swatchRules($attribute->id, $attribute->swatch_type)],
            );

        if ($denied) {
            return $denied;
        }
        $id = $attribute->id;

        try {
            Event::dispatch('catalog.attribute.update.before', $id);
            $attribute = $this->attributeRepository->update($requestData, $id);
            Event::dispatch('catalog.attribute.update.after', $attribute);

            return $this->successResponse(
                trans('admin::app.catalog.attributes.update-success'),
                Response::HTTP_OK
            );
        } catch (\Exception $e) {
            if ($e instanceof ProductOptionInUseException) {
                return $this->optionInUseResponse();
            }

            return $this->storeExceptionLog($e);
        }
    }

    /**
     * Partially update the specified resource.
     */
    public function partialUpdate(UpdateAttributeRequest $request, string $code): JsonResponse
    {
        return $this->update($request, $code);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function delete(string $code): JsonResponse
    {
        $attribute = $this->attributeRepository->findOneByField('code', $code);
        if (! $attribute) {
            return $this->modelNotFoundResponse(trans('admin::app.catalog.attributes.not-found', ['code' => $code]));
        }

        if (
            ! $attribute->canBeDeleted()
            || DB::table('product_super_attributes')->where('attribute_id', $attribute->id)->count() > 0
        ) {
            return $this->validateErrorResponse(
                ['code' => [trans('admin::app.catalog.attributes.index.datagrid.delete-failed')]],
                trans('admin::app.catalog.attributes.index.datagrid.delete-failed')
            );
        }

        $objection = AttributeDeletionGuard::reason($attribute);

        if ($objection !== null) {
            return $this->validateErrorResponse(['code' => [$objection]], $objection);
        }

        try {
            Event::dispatch('catalog.attribute.delete.before', $attribute->id);
            $this->attributeRepository->delete($attribute->id);
            Event::dispatch('catalog.attribute.delete.after', $attribute->id);

            return $this->successResponse(trans('admin::app.catalog.attributes.delete-success'));
        } catch (\Exception $e) {
            return $this->storeExceptionLog($e);
        }
    }

    /**
     * Display a single result of the resource.
     */
    public function getOptions(string $code): JsonResponse
    {
        try {
            return response()->json(app(AttributeDataSource::class)->getOptionsByAttributeCode($code));
        } catch (\Exception $e) {
            return $this->storeExceptionLog($e);
        }
    }

    /**
     * Store a newly attribute option in storage.
     */
    public function storeOption(string $attributeCode): JsonResponse
    {
        $attribute = $this->attributeRepository->findOneByField('code', $attributeCode);
        if (! $attribute) {
            return $this->modelNotFoundResponse(trans('admin::app.catalog.attributes.not-found', ['code' => $attributeCode]));
        }

        $requestData = $this->normalizeOptionsPayload(request()->all());

        if ($errorResponse = $this->validateOptionsPayload($requestData)) {
            return $errorResponse;
        }

        try {
            $errors = [];
            foreach ($requestData as $optionInputs) {
                $optionInputs = $this->setLabels($optionInputs, 'label');
                $validator = $this->optionValidate($optionInputs, $attribute->id, $attribute->swatch_type);
                if ($validator->fails()) {
                    $errors[] = $validator->errors();

                    continue;
                }

                $this->attributeOptionRepository->create(array_merge(Arr::except($optionInputs, ['attribute_id']), [
                    'attribute_id' => $attribute->id,
                ]));
            }

            if (! empty($errors)) {
                return $this->validateErrorResponse($errors);
            }

            return $this->successResponse(
                trans('admin::app.catalog.attribute-options.create-success'),
                Response::HTTP_CREATED
            );
        } catch (\Exception $e) {
            return $this->storeExceptionLog($e);
        }
    }

    /**
     * Updates an attribute option in the storage.
     */
    public function updateOption(string $attributeCode): JsonResponse
    {
        $attribute = $this->attributeRepository->findOneByField('code', $attributeCode);
        if (! $attribute) {
            return $this->modelNotFoundResponse(trans('admin::app.catalog.attributes.not-found', ['code' => $attributeCode]));
        }

        $requestData = $this->normalizeOptionsPayload(request()->all());

        if ($errorResponse = $this->validateOptionsPayload($requestData)) {
            return $errorResponse;
        }

        try {
            $errors = [];
            foreach ($requestData as $optionInputs) {
                $optionInputs = $this->setLabels($optionInputs, 'label');

                if (! isset($optionInputs['code'])) {
                    $errors[] = Validator::make($optionInputs, ['code' => 'required'])->errors();

                    continue;
                }

                $attributeOption = $this->attributeOptionRepository
                    ->findOneWhere(['code' => $optionInputs['code'], 'attribute_id' => $attribute->id]);
                if (! $attributeOption) {
                    if (! $this->apiKeyAllows('api.catalog.attributes.create')) {
                        $errors[$optionInputs['code']] = [trans('admin::app.common.unauthorized')];

                        continue;
                    }

                    $validator = $this->optionValidate($optionInputs, $attribute->id, $attribute->swatch_type);
                    if ($validator->fails()) {
                        $errors[] = $validator->errors();

                        continue;
                    }

                    $this->attributeOptionRepository->create(array_merge(Arr::except($optionInputs, ['attribute_id']), [
                        'attribute_id' => $attribute->id,
                    ]));
                } else {
                    $validator = Validator::make($optionInputs, ['swatch_value' => $this->swatchRules($attribute->id, $attribute->swatch_type)]);
                    if ($validator->fails()) {
                        $errors[] = $validator->errors();

                        continue;
                    }

                    $this->attributeOptionRepository->update(array_merge(Arr::except($optionInputs, ['attribute_id']), [
                        'attribute_id' => $attribute->id,
                    ]), $attributeOption->id);
                }
            }

            if (! empty($errors)) {
                return $this->validateErrorResponse($errors);
            }

            return $this->successResponse(
                trans('admin::app.catalog.attribute-options.update-success'),
                Response::HTTP_OK
            );
        } catch (\Exception $e) {
            if ($e instanceof ProductOptionInUseException) {
                return $this->optionInUseResponse();
            }

            return $this->storeExceptionLog($e);
        }
    }

    /**
     * Delete a single option of the attribute, identified by its code.
     */
    public function deleteOption(string $attributeCode, string $optionCode): JsonResponse
    {
        $attribute = $this->attributeRepository->findOneByField('code', $attributeCode);
        if (! $attribute) {
            return $this->modelNotFoundResponse(trans('admin::app.catalog.attributes.not-found', ['code' => $attributeCode]));
        }

        $option = $this->attributeOptionRepository->findOneWhere([
            'code'         => $optionCode,
            'attribute_id' => $attribute->id,
        ]);
        if (! $option) {
            return $this->modelNotFoundResponse(
                trans('admin::app.catalog.products.edit.types.configurable.variant-attribute-option-not-found', ['attributes' => $optionCode])
            );
        }

        try {
            $this->attributeOptionRepository->delete($option->id);

            return $this->successResponse(trans('admin::app.catalog.attribute-options.delete-success'));
        } catch (\Exception $e) {
            if ($e instanceof ProductOptionInUseException) {
                return $this->optionInUseResponse();
            }

            return $this->storeExceptionLog($e);
        }
    }

    private function optionInUseResponse(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => trans('admin::app.catalog.attribute-options.in-use'),
        ], JsonResponse::HTTP_CONFLICT);
    }

    /**
     * The rules every route that writes an option's `swatch_value` shares: no uploaded file, since swatch
     * media goes through the media endpoint, and no path outside the swatch directory.
     *
     * @return array<int, mixed>
     */
    private function swatchRules(?int $attributeId = null, ?string $swatchType = null): array
    {
        return array_filter([
            new WithoutUploadedFiles,
            new ConfinedSwatchPath($attributeId, $swatchType),
            $attributeId !== null ? new ValidSwatchValue($attributeId) : null,
        ]);
    }

    /**
     * Validates attribute option data.
     *
     * @param  array<string, mixed>  $requestData
     */
    private function optionValidate(array $requestData, int $attributeId, ?string $swatchType = null): ValidatorContract
    {
        $rules = [
            'code' => ['required',
                Rule::unique('attribute_options')->where(function (Builder $query) use ($requestData, $attributeId): Builder {
                    return $query->where('code', $requestData['code'])->where('attribute_id', $attributeId);
                }),
                new Code,
            ],
            'swatch_value' => $this->swatchRules($attributeId, $swatchType),
        ];

        return Validator::make($requestData, $rules);
    }
}
