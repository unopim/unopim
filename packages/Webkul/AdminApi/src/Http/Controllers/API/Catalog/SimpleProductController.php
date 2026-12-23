<?php

namespace Webkul\AdminApi\Http\Controllers\API\Catalog;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Webkul\AdminApi\ApiDataSource\Catalog\SimpleProductDataSource;
use Webkul\AdminApi\Http\Requests\Catalog\PartialUpdateSimpleProductRequest;
use Webkul\AdminApi\Http\Requests\Catalog\StoreSimpleProductRequest;
use Webkul\AdminApi\Http\Requests\Catalog\UpdateSimpleProductRequest;
use Webkul\Product\Enums\ProductType;
use Webkul\Product\Models\Product;
use Webkul\Product\Services\VariantStructurePlanner;
use Webkul\Product\Type\AbstractType;

class SimpleProductController extends ProductController
{
    /**
     * Display a listing of the resource.
     */
    public function index(): JsonResponse
    {
        try {
            return app(SimpleProductDataSource::class)->toJson();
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
            return response()->json(app(SimpleProductDataSource::class)->getByCode($code));
        } catch (\Exception $e) {
            return $this->storeExceptionLog($e);
        }
    }

    /**
     * Delete the single product
     */
    public function delete(string $code): JsonResponse
    {
        try {
            $product = $this->findProductOr404($code);

            Event::dispatch('catalog.product.delete.before', $product->id);

            $product->delete();

            Event::dispatch('catalog.product.delete.after', $product->id);

            return response()->json([
                'success' => true,
                'message' => trans('admin::app.catalog.products.delete-success'),
                'sku'     => $product['sku'],
            ], JsonResponse::HTTP_OK);

        } catch (\Exception $e) {
            return $this->storeExceptionLog($e);
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreSimpleProductRequest $request): JsonResponse
    {
        $data = $request->only([
            'status',
            'parent',
            'family',
            'additional',
            'values',
            'variant',
            'associations',
        ]);

        $denied = empty($data['parent']) ? null : $this->deniedChildProductWrite();

        if ($denied) {
            return $denied;
        }

        try {
            $family = $this->findFamilyOr404($data['family']);
            $parent = empty($data['parent']) ? null : $this->findParentProductOr404($data['parent']);

            if ($parent && $parent->attribute_family_id !== $family->id) {
                return $this->validateErrorResponse([
                    'family' => [trans('product::app.validation.parent-family-mismatch')],
                ]);
            }

            $data['attribute_family_id'] = $family->id;
            unset($data['family']);

            $data['type'] = ProductType::Simple->value;
            $data['sku'] = $this->getSkuFromValues($data);

            try {
                $this->valuesValidator->validate(
                    data: $data[AbstractType::PRODUCT_VALUES_KEY],
                    attributeFamilyId: $family->id,
                    variantStructure: $parent ? app(VariantStructurePlanner::class)->structureFor($parent) : null,
                    variantAttributes: $parent ? ['variant.attributes' => $data['variant']['attributes'] ?? []] : []
                );
            } catch (ValidationException $e) {
                return $this->validateErrorResponse($e->validator->errors()->messages());
            }

            $this->validateRichAssociationsBeforeCreate($data);

            $this->persistProductAsOneUnit(fn (): Product => $this->persistNewSimpleProduct($data, $parent));

            return $this->successResponse(
                trans('admin::app.catalog.products.create-success'),
                Response::HTTP_CREATED
            );
        } catch (\Exception $e) {
            return $this->storeExceptionLog($e);
        }
    }

    /**
     * Create the simple product, or its variant under the requested parent, and save its values.
     *
     * @param  array<string, mixed>  $data
     */
    protected function persistNewSimpleProduct(array $data, ?Product $parent): Product
    {
        $product = null;

        if ($parent) {
            $data[AbstractType::PRODUCT_VALUES_KEY][AbstractType::COMMON_VALUES_KEY] = array_merge(
                $data[AbstractType::PRODUCT_VALUES_KEY][AbstractType::COMMON_VALUES_KEY],
                ($data['variant']['attributes'] ?? [])
            );

            $product = $this->createOrUpdateVariant($data, $parent);
            unset($data['variant']);
        }

        if (! $product) {
            Event::dispatch('catalog.product.create.before');
            $product = $this->productRepository->create($data);
            Event::dispatch('catalog.product.create.after', $product);
        }

        return $this->updateProduct($data, $product);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateSimpleProductRequest $request, string $sku): JsonResponse
    {
        $data = $request->only([
            'status',
            'parent',
            'additional',
            'values',
            'associations',
        ]);

        try {
            $product = $this->findProductOr404($sku);

            $id = $product->id;

            $data['sku'] = $this->getSkuFromValues($data);

            try {
                $this->valuesValidator->validate(
                    data: $data[AbstractType::PRODUCT_VALUES_KEY],
                    productId: $id,
                    attributeFamilyId: $product->parent?->attribute_family_id ?? $product->attribute_family_id,
                    variantStructure: app(VariantStructurePlanner::class)->structureFor($product)
                );
            } catch (ValidationException $e) {
                return $this->validateErrorResponse($e->validator->errors()->messages());
            }

            $this->persistProductAsOneUnit(function () use ($data, $product, $id): Product {
                Event::dispatch('catalog.product.update.before', $id);

                return $this->updateProduct($data, $product);
            });

            return $this->successResponse(
                trans('admin::app.catalog.products.update-success'),
                Response::HTTP_OK
            );
        } catch (\Exception $e) {
            return $this->storeExceptionLog($e);
        }
    }

    /**
     * Partial Update the specified resource in storage.
     */
    public function partialUpdate(PartialUpdateSimpleProductRequest $request, string $sku): JsonResponse
    {
        $data = $request->only([
            'status',
            'additional',
            'values',
            'associations',
        ]);

        try {
            $product = $this->findProductOr404($sku);

            if (! empty($data[AbstractType::PRODUCT_VALUES_KEY])) {
                $this->valuesValidator->validateOnlyExistingSectionData(
                    data: $data[AbstractType::PRODUCT_VALUES_KEY],
                    productId: $product->id,
                    attributeFamilyId: $product->parent?->attribute_family_id ?? $product->attribute_family_id,
                    variantStructure: app(VariantStructurePlanner::class)->structureFor($product)
                );
            }

            $this->persistProductAsOneUnit(function () use ($data, $product): Product {
                Event::dispatch('catalog.product.update.before', $product->id);

                return $this->patchProduct($product, $data);
            });

            return $this->successResponse(
                trans('admin::app.catalog.products.update-success'),
                Response::HTTP_OK,

            );
        } catch (ValidationException $e) {
            return $this->validateErrorResponse($e->validator->errors()->messages());
        } catch (\Exception $e) {
            return $this->storeExceptionLog($e);
        }
    }
}
