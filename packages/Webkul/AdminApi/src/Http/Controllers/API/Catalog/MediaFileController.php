<?php

namespace Webkul\AdminApi\Http\Controllers\API\Catalog;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use Symfony\Component\HttpFoundation\Response;
use Webkul\AdminApi\Http\Controllers\API\ApiController;
use Webkul\AdminApi\Http\Requests\Catalog\CategoryMediaRequest;
use Webkul\AdminApi\Http\Requests\Catalog\ProductMediaRequest;
use Webkul\AdminApi\Http\Requests\Catalog\StoreCategoryMediaRequest;
use Webkul\AdminApi\Http\Requests\Catalog\StoreProductMediaRequest;
use Webkul\AdminApi\Http\Requests\Catalog\StoreSwatchMediaRequest;
use Webkul\AdminApi\Http\Requests\Catalog\SwatchMediaRequest;
use Webkul\Attribute\Contracts\Attribute;
use Webkul\Attribute\Contracts\AttributeOption;
use Webkul\Attribute\Repositories\AttributeOptionRepository;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Attribute\Rules\AttributeTypes;
use Webkul\Attribute\Rules\ConfinedSwatchPath;
use Webkul\Category\Repositories\CategoryFieldRepository;
use Webkul\Category\Repositories\CategoryRepository;
use Webkul\Category\Validator\Catalog\CategoryMediaValidator;
use Webkul\Core\Filesystem\FileStorer;
use Webkul\Core\Repositories\ChannelRepository;
use Webkul\Core\Repositories\LocaleRepository;
use Webkul\Product\Models\Product;
use Webkul\Product\Repositories\ProductRepository;
use Webkul\Product\Validator\API\UploadMediaValidator;

class MediaFileController extends ApiController
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(
        protected CategoryRepository $categoryRepository,
        protected ProductRepository $productRepository,
        protected CategoryMediaValidator $categoryMediaValidator,
        protected UploadMediaValidator $mediaValidator,
        protected FileStorer $fileStorer,
        protected AttributeOptionRepository $attributeOptionRepository,
        protected AttributeRepository $attributeRepository,
    ) {}

    /**
     * Handles the storage of media files for products.
     */
    public function storeProductMedia(StoreProductMediaRequest $request): JsonResponse
    {
        $requestData = request()->all();
        try {
            $product = $this->findProductOr404($requestData['sku']);
            $productId = $product->id;
            $this->mediaValidator->validate(
                $requestData,
                $productId
            );
        } catch (ValidationException|ModelNotFoundException $e) {
            if ($e instanceof ModelNotFoundException) {
                return $this->storeExceptionLog($e);
            }

            return $this->validateErrorResponse($e->validator->errors()->messages());
        }

        $attributeValue = $requestData['file'];
        $attribute = $this->storedAttributeCode($requestData['attribute']);
        $storeOptions = [FileStorer::HASHED_FOLDER_NAME_KEY => true];

        try {
            $attributeValue = is_array($attributeValue) ? $attributeValue : [$attributeValue];
            $filePath = [];

            foreach ($attributeValue as $value) {
                if ($value instanceof UploadedFile) {
                    $filePath[] = $this->fileStorer->store(
                        path: $this->productMediaFolder($productId, $attribute),
                        file: $value,
                        options: $storeOptions,
                    );
                }
            }

            try {
                $this->assignMediaToProductAttribute($product, $attribute, $filePath);
            } catch (\Exception $e) {
                $this->deleteFiles($filePath, $this->productMediaFolder($productId, $attribute).'/');

                return $e instanceof ValidationException
                    ? $this->validateErrorResponse($e->validator->errors()->messages())
                    : $this->storeExceptionLog($e);
            }

            return $this->successResponse(
                trans('admin::app.catalog.products.upload-success'),
                Response::HTTP_OK,
                [
                    'attribute' => $attribute,
                    'sku'       => $requestData['sku'],
                    'filePath'  => implode(',', $filePath),
                ]
            );
        } catch (\Exception $e) {
            return $this->storeExceptionLog($e);
        }
    }

    /**
     * Handles the storage of media files for categories.
     */
    public function storeCategoryMedia(StoreCategoryMediaRequest $request): JsonResponse
    {
        $requestData = request()->all();

        $category = $this->categoryRepository->findOneByField('code', $requestData['code']);
        if (! $category) {
            return $this->modelNotFoundResponse(trans('admin::app.catalog.categories.not-found', ['code' => $requestData['code']]));
        }

        $categoryId = $category->id;

        $validator = $this->categoryMediaValidator->validate($requestData, $categoryId);

        if ($validator instanceof Validator && $validator->fails()) {
            return $this->validateErrorResponse($validator);
        }

        $fieldValue = $requestData['file'];
        $field = $this->storedCategoryFieldCode($requestData['category_field']);

        try {
            if ($fieldValue instanceof UploadedFile) {
                $filePath = $this->fileStorer->store(
                    path: 'category'.DIRECTORY_SEPARATOR.$categoryId.DIRECTORY_SEPARATOR.$field,
                    file: $fieldValue,
                    options: [FileStorer::HASHED_FOLDER_NAME_KEY => true],
                );

                return $this->successResponse(
                    trans('admin::app.catalog.categories.upload-success'),
                    Response::HTTP_OK,
                    [
                        'field'    => $field,
                        'code'     => $requestData['code'],
                        'filePath' => $filePath,
                    ]
                );
            }
        } catch (\Exception $e) {
            return $this->storeExceptionLog($e);
        }

        return $this->validateErrorResponse([
            'file' => trans('admin::app.catalog.categories.upload-failure'),
        ]);
    }

    /**
     * Handles the storage of media files for swatch attribute.
     */
    public function storeSwatchMedia(StoreSwatchMediaRequest $request): JsonResponse
    {
        $requestData = request()->all();

        $attribute = $this->attributeRepository->findOneByField('code', $requestData['attribute_code']);

        if (! $attribute) {
            return $this->modelNotFoundResponse(
                trans('admin::app.catalog.attributes.not-found', ['code' => $requestData['attribute_code']])
            );
        }

        $attributeOption = $this->attributeOptionRepository->findOneWhere([
            'code'         => $requestData['code'],
            'attribute_id' => $attribute->id,
        ]);

        if (! $attributeOption) {
            return $this->modelNotFoundResponse(
                trans('admin::app.catalog.products.edit.types.configurable.variant-attribute-option-not-found', ['attributes' => $requestData['code']])
            );
        }

        if ($attribute->swatch_type !== 'image') {
            return $this->validateErrorResponse([
                'file' => trans('admin::app.catalog.attributes.create.invalid-swatch-type', ['attribute' => $requestData['attribute_code'], 'type' => 'Upload', 'swatch_type' => 'Image']),
            ]);
        }

        try {
            $file = request()->file('file');

            if ($file instanceof UploadedFile) {
                $extension = $file->guessExtension() ?: strtolower($file->getClientOriginalExtension());

                $filePath = $this->fileStorer->storeAs(
                    path: 'attribute_option'.DIRECTORY_SEPARATOR.$attributeOption->id,
                    name: Str::random(40).'.'.$extension,
                    file: $file,
                );

                $updatedOption = $this->attributeOptionRepository->update([
                    'swatch_value' => $filePath,
                ], $attributeOption->id);

                return $this->successResponse(
                    trans('admin::app.catalog.attribute-options.update-success'),
                    Response::HTTP_OK,
                    [
                        'code'             => $requestData['code'],
                        'swatch_value'     => $updatedOption->swatch_value,
                        'swatch_value_url' => $updatedOption->swatch_value_url,
                    ]
                );
            }

            return $this->validateErrorResponse(['file' => [trans('admin::app.catalog.products.upload-failure')]]);
        } catch (\Exception $e) {
            return $this->storeExceptionLog($e);
        }
    }

    /**
     * Return the stored media path(s) for a product attribute at the resolved scope.
     */
    public function getProductMedia(ProductMediaRequest $request): JsonResponse
    {
        $product = $this->productRepository->findByField('sku', $request->input('sku'))->first();
        if (! $product) {
            return $this->modelNotFoundResponse(trans('admin::app.catalog.products.product-not-found', ['sku' => $request->input('sku')]));
        }

        [, $values, $path] = $this->resolveProductMediaSlot($product, (string) $request->input('attribute'));

        return response()->json([
            'data' => $this->splitPaths(Arr::get($values, $path)),
        ]);
    }

    /**
     * Delete a product attribute's media file(s) from storage and clear the value.
     *
     * Only file-like attributes own files on disk, and only inside this product's own upload folder;
     * any other stored string (e.g. a path typed into a text attribute) is cleared but never deleted.
     */
    public function deleteProductMedia(ProductMediaRequest $request): JsonResponse
    {
        $product = $this->productRepository->findByField('sku', $request->input('sku'))->first();
        if (! $product) {
            return $this->modelNotFoundResponse(trans('admin::app.catalog.products.product-not-found', ['sku' => $request->input('sku')]));
        }

        $attributeCode = (string) $request->input('attribute');

        [$attribute, $values, $path] = $this->resolveProductMediaSlot($product, $attributeCode);

        $stored = $this->splitPaths(Arr::get($values, $path));
        if ($stored === []) {
            return $this->modelNotFoundResponse(trans('admin::app.catalog.products.upload-failure'));
        }

        try {
            if (in_array($attribute?->type, [AttributeTypes::FILE_ATTRIBUTE_TYPE, AttributeTypes::IMAGE_ATTRIBUTE_TYPE, AttributeTypes::GALLERY_ATTRIBUTE_TYPE], true)) {
                $this->deleteFiles($stored, $this->productMediaFolder($product->id, $attribute->code).'/');
            }

            Arr::forget($values, $path);
            $product->values = $values;
            $product->save();

            return $this->successResponse(trans('admin::app.catalog.products.delete-success'));
        } catch (\Exception $e) {
            return $this->storeExceptionLog($e);
        }
    }

    /**
     * Return the stored media path for a category field.
     */
    public function getCategoryMedia(CategoryMediaRequest $request): JsonResponse
    {
        $category = $this->categoryRepository->findOneByField('code', $request->input('code'));
        if (! $category) {
            return $this->modelNotFoundResponse(trans('admin::app.catalog.categories.not-found', ['code' => $request->input('code')]));
        }

        $field = $this->storedCategoryFieldCode((string) $request->input('category_field'));
        $values = $category->additional_data ?? [];

        return response()->json([
            'data' => $this->splitPaths(Arr::get($values, "common.{$field}") ?? Arr::get($values, 'locale_specific.'.core()->getDefaultLocaleCodeFromDefaultChannel().".{$field}")),
        ]);
    }

    /**
     * Delete a category field's media file(s) from storage and clear the value.
     */
    public function deleteCategoryMedia(CategoryMediaRequest $request): JsonResponse
    {
        $category = $this->categoryRepository->findOneByField('code', $request->input('code'));
        if (! $category) {
            return $this->modelNotFoundResponse(trans('admin::app.catalog.categories.not-found', ['code' => $request->input('code')]));
        }

        $field = $this->storedCategoryFieldCode((string) $request->input('category_field'));
        $values = $category->additional_data ?? [];
        $locale = core()->getDefaultLocaleCodeFromDefaultChannel();
        $key = Arr::has($values, "common.{$field}") ? "common.{$field}" : "locale_specific.{$locale}.{$field}";

        $stored = $this->splitPaths(Arr::get($values, $key));
        if ($stored === []) {
            return $this->modelNotFoundResponse(trans('admin::app.catalog.categories.upload-failure'));
        }

        try {
            $this->deleteFiles($stored, 'category/'.$category->id.'/'.$field.'/');
            Arr::forget($values, $key);
            $category->additional_data = $values;
            $category->save();

            return $this->successResponse(trans('admin::app.catalog.categories.delete-success'));
        } catch (\Exception $e) {
            return $this->storeExceptionLog($e);
        }
    }

    /**
     * Return the swatch image path for an attribute option.
     */
    public function getSwatchMedia(SwatchMediaRequest $request): JsonResponse
    {
        $option = $this->findSwatchOption($request);
        if (! $option instanceof Model) {
            return $option;
        }

        return response()->json(['data' => $this->splitPaths($option->swatch_value)]);
    }

    /**
     * Delete an attribute option's swatch image from storage and clear the value.
     */
    public function deleteSwatchMedia(SwatchMediaRequest $request): JsonResponse
    {
        $option = $this->findSwatchOption($request);
        if (! $option instanceof Model) {
            return $option;
        }

        $stored = $this->splitPaths($option->swatch_value);
        if ($stored === []) {
            return $this->modelNotFoundResponse(trans('admin::app.catalog.attribute-options.swatch-not-found'));
        }

        try {
            $this->deleteFiles(array_filter($stored, fn (string $path): bool => $this->isOwnSwatchFile($path, $option->id)), ConfinedSwatchPath::DIRECTORY.'/');
            $this->attributeOptionRepository->update(['swatch_value' => null], $option->id);

            return $this->successResponse(trans('admin::app.catalog.attribute-options.delete-success'));
        } catch (\Exception $e) {
            return $this->storeExceptionLog($e);
        }
    }

    /**
     * Resolve the requested attribute option for a swatch, or a 404 response.
     */
    private function findSwatchOption(SwatchMediaRequest $request): AttributeOption|JsonResponse
    {
        $attribute = $this->attributeRepository->findOneByField('code', $request->input('attribute_code'));
        if (! $attribute) {
            return $this->modelNotFoundResponse(trans('admin::app.catalog.attributes.not-found', ['code' => $request->input('attribute_code')]));
        }

        $option = $this->attributeOptionRepository->findOneWhere([
            'code'         => $request->input('code'),
            'attribute_id' => $attribute->id,
        ]);
        if (! $option) {
            return $this->modelNotFoundResponse(
                trans('admin::app.catalog.products.edit.types.configurable.variant-attribute-option-not-found', ['attributes' => $request->input('code')])
            );
        }

        return $option;
    }

    /**
     * Dot-path into the product values JSON for an attribute at the request's scope.
     *
     * @return array{0: mixed, 1: array<string, mixed>, 2: string}
     */
    private function resolveProductMediaSlot(Product $product, string $attributeCode): array
    {
        $attribute = $this->attributeRepository->findOneByField('code', $attributeCode);

        return [$attribute, $product->values ?? [], $this->productMediaPath($attribute, $attributeCode)];
    }

    /**
     * Dot-path into the product values JSON for the attribute at the request's channel and locale.
     */
    private function productMediaPath(?Attribute $attribute, string $attributeCode): string
    {
        $attributeCode = $attribute?->code ?? $attributeCode;
        $channel = $this->storedChannelCode((string) (request()->input('channel') ?: core()->getDefaultChannelCode()));
        $locale = $this->storedLocaleCode((string) (request()->input('locale') ?: core()->getDefaultLocaleCodeFromDefaultChannel()));

        return match (true) {
            $attribute?->value_per_channel && $attribute?->value_per_locale => "channel_locale_specific.{$channel}.{$locale}.{$attributeCode}",
            (bool) $attribute?->value_per_channel                           => "channel_specific.{$channel}.{$attributeCode}",
            (bool) $attribute?->value_per_locale                            => "locale_specific.{$locale}.{$attributeCode}",
            default                                                         => "common.{$attributeCode}",
        };
    }

    /**
     * Split a stored media value, list or comma string, into trimmed paths.
     *
     * @return array<int, string>
     */
    private function splitPaths(mixed $value): array
    {
        if (empty($value)) {
            return [];
        }

        $paths = is_array($value) ? $value : explode(',', (string) $value);

        return array_values(array_filter(array_map(fn (mixed $path): string => trim((string) $path), $paths)));
    }

    /**
     * Whether a stored path points to a file inside the given folder, with no way to step out of it.
     */
    private function isInsideFolder(string $path, string $folder): bool
    {
        return str_starts_with($path, $folder)
            && ! str_contains($path, '..')
            && ! str_contains($path, '\\');
    }

    /**
     * Whether a swatch path is the option's own upload or a flat file the admin form stored, never another option's folder.
     */
    private function isOwnSwatchFile(string $path, int $optionId): bool
    {
        $relative = substr($path, strlen(ConfinedSwatchPath::DIRECTORY.'/'));

        return str_starts_with($path, ConfinedSwatchPath::DIRECTORY.'/')
            && (! str_contains($relative, '/') || str_starts_with($relative, $optionId.'/'));
    }

    /**
     * Delete the stored files that sit inside the record's own media folder, leaving any other path on disk.
     *
     * @param  array<int, string>  $paths
     */
    private function deleteFiles(array $paths, string $folder): void
    {
        foreach ($paths as $path) {
            if ($this->isInsideFolder($path, $folder) && Storage::exists($path)) {
                Storage::delete($path);
            }
        }
    }

    /**
     * Persist the uploaded file paths at the attribute's scope, appending to a gallery and replacing any other media.
     *
     * @param  array<int, string>  $filePaths
     *
     * @throws ValidationException when the gallery would exceed its file count or total size limit
     * @throws ModelNotFoundException when the product was deleted before the upload was saved
     */
    protected function assignMediaToProductAttribute(Product $product, string $attributeCode, array $filePaths): void
    {
        if ($filePaths === []) {
            return;
        }

        $attribute = $this->attributeRepository->findOneByField('code', $attributeCode);

        if (! $attribute) {
            return;
        }

        $path = $this->productMediaPath($attribute, $attributeCode);

        $storedSizes = $attribute->type === AttributeTypes::GALLERY_ATTRIBUTE_TYPE
            ? $this->mediaFileSizes($this->splitPaths(Arr::get($product->values ?? [], $path)))
            : [];

        $replacedPaths = [];

        DB::transaction(function () use ($product, $attribute, $path, $filePaths, $storedSizes, &$replacedPaths): void {
            $lockedProduct = $this->productRepository->getModel()::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();

            $values = $lockedProduct->values ?? [];

            if ($attribute->type === AttributeTypes::GALLERY_ATTRIBUTE_TYPE) {
                $gallery = array_values(array_unique([...$this->splitPaths(Arr::get($values, $path)), ...$filePaths]));

                $this->ensureGalleryWithinLimits($gallery, $storedSizes);

                Arr::set($values, $path, $gallery);
            } else {
                $replacedPaths = array_values(array_diff(
                    $this->splitPaths(Arr::get($values, $path)),
                    $filePaths,
                ));

                Arr::set($values, $path, implode(',', $filePaths));
            }

            $lockedProduct->values = $values;
            $lockedProduct->save();
        });

        if ($replacedPaths !== []) {
            $this->deleteFiles($replacedPaths, $this->productMediaFolder($product->id, $attribute->code).'/');
        }
    }

    /**
     * The attribute code as stored, so a request spelling it in another letter case reaches the same values and folder.
     */
    private function storedAttributeCode(string $attributeCode): string
    {
        return $this->attributeRepository->findOneByField('code', $attributeCode)?->code ?? $attributeCode;
    }

    /**
     * The category field code as stored, so a request spelling it in another letter case reaches the same values and folder.
     */
    private function storedCategoryFieldCode(string $fieldCode): string
    {
        return app(CategoryFieldRepository::class)->findOneByField('code', $fieldCode)?->code ?? $fieldCode;
    }

    /**
     * The channel code as stored, so a case-insensitive collation never splits the product values key.
     */
    private function storedChannelCode(string $channelCode): string
    {
        return app(ChannelRepository::class)->findOneByField('code', $channelCode)?->code ?? $channelCode;
    }

    /**
     * The locale code as stored, so a case-insensitive collation never splits the product values key.
     */
    private function storedLocaleCode(string $localeCode): string
    {
        return app(LocaleRepository::class)->findOneByField('code', $localeCode)?->code ?? $localeCode;
    }

    /**
     * Return the folder a product attribute's media files are stored in.
     */
    private function productMediaFolder(int $productId, string $attributeCode): string
    {
        return 'product/'.$productId.'/'.$attributeCode;
    }

    /**
     * Size each stored file, counting a missing one as empty.
     *
     * @param  array<int, string>  $paths
     * @return array<string, int>
     */
    private function mediaFileSizes(array $paths): array
    {
        return collect($paths)
            ->mapWithKeys(fn (string $path): array => [$path => Storage::exists($path) ? Storage::size($path) : 0])
            ->all();
    }

    /**
     * Refuse a gallery holding more files or bytes than the product form accepts.
     *
     * @param  array<int, string>  $paths
     * @param  array<string, int>  $knownSizes
     *
     * @throws ValidationException
     */
    private function ensureGalleryWithinLimits(array $paths, array $knownSizes = []): void
    {
        $maxFiles = (int) config('media.gallery.max_files', 50);

        if (count($paths) > $maxFiles) {
            throw ValidationException::withMessages([
                'file' => trans('validation.max.array', ['attribute' => 'file', 'max' => $maxFiles]),
            ]);
        }

        $maxTotalKilobytes = (int) config('media.gallery.max_total_size_kilobytes', 51200);
        $sizes = $knownSizes + $this->mediaFileSizes(array_diff($paths, array_keys($knownSizes)));
        $totalBytes = array_sum(array_map(fn (string $path): int => $sizes[$path], $paths));

        if ($maxTotalKilobytes > 0 && $totalBytes > $maxTotalKilobytes * 1024) {
            throw ValidationException::withMessages([
                'file' => trans('validation.max.file', ['attribute' => 'file', 'max' => $maxTotalKilobytes]),
            ]);
        }
    }

    /**
     * Finds a product by its SKU and throws a ModelNotFoundException if not found.
     *
     * @param  string  $sku  The SKU of the product to be found.
     * @return Product The found product.
     *
     * @throws ModelNotFoundException If the product is not found.
     */
    protected function findProductOr404(string $sku)
    {
        $product = $this->productRepository->findByField('sku', $sku)->first();
        if (! $product) {
            throw new ModelNotFoundException(
                trans('admin::app.catalog.products.product-not-found', ['sku' => $sku])
            );
        }

        return $product;
    }
}
