<?php

namespace Webkul\AdminApi\Http\Controllers\API\Catalog;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\Validator;
use Symfony\Component\HttpFoundation\Response;
use Webkul\AdminApi\ApiDataSource\Catalog\CategoryDataSource;
use Webkul\AdminApi\Http\Controllers\API\ApiController;
use Webkul\AdminApi\Http\Requests\Catalog\PartialUpdateCategoryRequest;
use Webkul\AdminApi\Http\Requests\Catalog\StoreCategoryRequest;
use Webkul\AdminApi\Http\Requests\Catalog\UpdateCategoryRequest;
use Webkul\Category\Contracts\Category;
use Webkul\Category\Repositories\CategoryFieldRepository;
use Webkul\Category\Repositories\CategoryRepository;
use Webkul\Category\Validator\Catalog\CategoryValidator;
use Webkul\Core\Repositories\ChannelRepository;

class CategoryController extends ApiController
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(
        protected CategoryRepository $categoryRepository,
        protected CategoryFieldRepository $categoryFieldRepository,
        protected CategoryValidator $categoryValidator,
        protected ChannelRepository $channelRepository,
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(): JsonResponse
    {
        try {
            return app(CategoryDataSource::class)->toJson();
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
            return response()->json(app(CategoryDataSource::class)->getByCode($code));
        } catch (\Exception $e) {
            return $this->storeExceptionLog($e);
        }
    }

    /**
     * Delete the single resource.
     */
    public function delete(string $code): JsonResponse
    {
        $category = $this->categoryRepository->findOneByField('code', $code);

        if (! $category) {
            return $this->modelNotFoundResponse(trans('admin::app.catalog.categories.not-found', ['code' => $code]));
        }

        if ($this->isRelatedToChannel($category->id)) {
            return response()->json([
                'success' => false,
                'message' => trans('admin::app.catalog.categories.delete-category-root'),
                'code'    => $code,
            ], JsonResponse::HTTP_BAD_REQUEST);
        }

        if ($this->categoryRepository->isUsedByProducts($category->id)) {
            return response()->json([
                'success' => false,
                'message' => trans('admin::app.catalog.categories.delete-category-in-use'),
                'code'    => $code,
            ], JsonResponse::HTTP_BAD_REQUEST);
        }

        try {
            $category->delete();

            return response()->json([
                'success' => true,
                'message' => trans('admin::app.catalog.categories.delete-success'),
                'code'    => $code,
            ], JsonResponse::HTTP_OK);
        } catch (\Exception $e) {

            return response()->json([
                'success' => false,
                'message' => trans('admin::app.catalog.categories.delete-failed'),
                'code'    => $code,
            ], JsonResponse::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    private function isRelatedToChannel(int $categoryId): bool
    {
        return (bool) $this->channelRepository->pluck('root_category_id')->contains($categoryId);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $requestData = request()->only([
            'code',
            'parent',
            'additional_data',
        ]);

        $parentId = $this->getParentByCode($requestData['parent'] ?? null)?->id;
        unset($requestData['parent']);
        $requestData['parent_id'] = $parentId;

        $validator = $this->categoryValidator->validate($requestData);

        if ($validator instanceof Validator && $validator->fails()) {
            return $this->validateErrorResponse($validator);
        }

        try {
            $this->sanitizeInput($requestData);
            Event::dispatch('catalog.category.create.before');
            $category = $this->categoryRepository->create($requestData);
            Event::dispatch('catalog.category.create.after', $category);

            return $this->successResponse(
                trans('admin::app.catalog.categories.create-success'),
                Response::HTTP_CREATED
            );
        } catch (\Exception $e) {
            return $this->storeExceptionLog($e);
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateCategoryRequest $request, string $code): JsonResponse
    {
        $category = $this->categoryRepository->findOneByField('code', $code);
        if (! $category) {
            return $this->modelNotFoundResponse(trans('admin::app.catalog.categories.not-found', ['code' => $code]));
        }

        $requestData = request()->only(['parent', 'additional_data']);

        if ($invalidParent = $this->resolveParentChange($requestData, $category)) {
            return $invalidParent;
        }

        $id = $category->id;

        $validator = $this->categoryValidator->validate($requestData, $id);

        if ($validator instanceof Validator && $validator->fails()) {
            return $this->validateErrorResponse($validator);
        }

        try {
            $this->sanitizeInput($requestData);
            Event::dispatch('catalog.category.update.before', $id);
            $category = $this->categoryRepository->update($requestData, $id);
            Event::dispatch('catalog.category.update.after', $category);

            return $this->successResponse(
                trans('admin::app.catalog.categories.update-success'),
                Response::HTTP_OK
            );
        } catch (\Exception $e) {
            return $this->storeExceptionLog($e);
        }
    }

    public function sanitizeInput(&$requestData): void
    {
        $fields = $this->categoryFieldRepository->findByField('status', true)
            ->where('enable_wysiwyg', '==', 1)
            ->where('type', '==', 'textarea');

        foreach ($fields as $field) {
            if ($field->value_per_locale) {
                foreach ($requestData['additional_data']['locale_specific'] ?? [] as $locale => $values) {
                    foreach ($values ?? [] as $code => $value) {
                        if (empty($value) || $field->code !== $code) {
                            continue;
                        }
                        $requestData['additional_data']['locale_specific'][$locale][$code] = $this->purifyText($value);
                    }
                }
            } else {
                foreach ($requestData['additional_data']['common'] ?? [] as $code => $value) {
                    if (empty($value) || $field->code !== $code) {
                        continue;
                    }
                    $requestData['additional_data']['common'][$code] = $this->purifyText($value);
                }
            }
        }
    }

    /**
     * Patch the resource.
     */
    public function partialUpdate(PartialUpdateCategoryRequest $request, string $code): JsonResponse
    {
        $category = $this->categoryRepository->findOneByField('code', $code);
        if (! $category) {
            return $this->modelNotFoundResponse(trans('admin::app.catalog.categories.not-found', ['code' => $code]));
        }

        $requestData = request()->only(['parent', 'additional_data']);

        if ($invalidParent = $this->resolveParentChange($requestData, $category)) {
            return $invalidParent;
        }

        $validator = $this->categoryValidator->validate($requestData, $category->id);
        if ($validator instanceof Validator && $validator->fails()) {
            return $this->validateErrorResponse($validator);
        }

        try {
            $this->sanitizeInput($requestData);

            Event::dispatch('catalog.category.update.before', $category->id);

            if (array_key_exists('parent_id', $requestData)) {
                $category->parent_id = $requestData['parent_id'];
            }

            if (isset($requestData['additional_data'])) {
                $existingAdditionalData = $category->additional_data;
                foreach ($requestData['additional_data'] as $key => $value) {
                    if (array_key_exists($key, $existingAdditionalData)) {
                        $existingAdditionalData[$key] = is_array($existingAdditionalData[$key]) && is_array($value)
                            ? array_merge($existingAdditionalData[$key], $value)
                            : $value;

                        continue;
                    }

                    $existingAdditionalData[$key] = $value;
                }
                $category->additional_data = json_encode($existingAdditionalData);
            }
            $this->categoryRepository->update($requestData, $category->id);

            Event::dispatch('catalog.category.update.after', $category);

            return $this->successResponse(
                trans('admin::app.catalog.categories.update-success'),
                Response::HTTP_OK
            );
        } catch (\Exception $e) {
            return $this->storeExceptionLog($e);
        }
    }

    /**
     * Turn the request's `parent` code into `parent_id`, leaving it out when the request sends no parent.
     *
     * Answers 422 when the category would become its own parent or a child of one of its descendants,
     * which the nested set cannot represent; the admin panel rejects the same move.
     */
    private function resolveParentChange(array &$requestData, Category $category): ?JsonResponse
    {
        if (array_key_exists('parent', $requestData)) {
            $parent = $this->getParentByCode($requestData['parent']);

            if ($parent && ($parent->id === $category->id || $parent->isDescendantOf($category))) {
                return $this->validateErrorResponse(['parent' => [trans('admin::app.catalog.categories.invalid-parent')]]);
            }

            $requestData['parent_id'] = $parent?->id;
        }

        unset($requestData['parent']);

        return null;
    }

    /**
     * Retrieves the category with the given code, or null when the code is empty or unknown.
     */
    private function getParentByCode(?string $code): ?Category
    {
        if ($code === null || $code === '') {
            return null;
        }

        return $this->categoryRepository->findOneByField('code', $code);
    }
}
