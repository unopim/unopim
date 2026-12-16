<?php

namespace Webkul\AiAgent\Http\Controllers;

use Illuminate\Contracts\View\Factory;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Webkul\AiAgent\Chat\ChatCancellation;
use Webkul\AiAgent\DTOs\CredentialConfig;
use Webkul\AiAgent\Exceptions\GenerationCancelledException;
use Webkul\AiAgent\Http\Client\AiApiClient;
use Webkul\AiAgent\Http\Requests\CancelGenerateRequest;
use Webkul\AiAgent\Http\Requests\GenerateForm;
use Webkul\AiAgent\Repositories\CredentialRepository;
use Webkul\AiAgent\Services\ImageToProductService;
use Webkul\MagicAI\Models\MagicAIPlatform;
use Webkul\MagicAI\Repository\MagicAIPlatformRepository;
use Webkul\MagicAI\Support\ModelRecommender;

class GenerateController extends Controller
{
    public function __construct(
        protected CredentialRepository $credentialRepository,
        protected ImageToProductService $imageToProductService,
        protected ChatCancellation $chatCancellation,
        protected MagicAIPlatformRepository $platformRepository,
    ) {}

    /**
     * Show the Generate page.
     *
     * @return View
     */
    public function index(): Factory|\Illuminate\Contracts\View\View
    {
        $credentials = $this->credentialRepository->getActiveList();

        return view('ai-agent::generate.index', [
            'credentials' => $credentials,
            'platforms'   => $this->platformRepository->getActivePlatformOptions(),
        ]);
    }

    /**
     * Process uploaded images and generate a product.
     */
    public function process(GenerateForm $request): JsonResponse
    {
        $validated = $request->validated();
        $images = $validated['images'];
        $firstImage = $images[0];

        try {
            $ctx = $this->imageToProductService->execute(
                image: $firstImage,
                apiClient: $this->platformClient(isset($validated['platform_id']) ? (int) $validated['platform_id'] : null),
                credentialId: (int) ($validated['credential_id'] ?? 0),
                options: [
                    'locale'      => app()->getLocale(),
                    'instruction' => $validated['instruction'] ?? '',
                    'user_id'     => (int) auth()->guard('admin')->id(),
                    'request_id'  => $validated['request_id'] ?? null,
                ],
            );

            // Process additional images (attach to the same product context)
            // For v1 we use only the first image for analysis but all could
            // be stored as gallery images in a future iteration.

            $overallConfidence = $ctx->overallConfidence();

            return new JsonResponse([
                'message' => trans('ai-agent::app.generate.success'),
                'data'    => [
                    'detected_product' => $ctx->detectedProduct,
                    'category'         => $ctx->category,
                    'attributes'       => $ctx->attributes,
                    'enrichment'       => $ctx->enrichment,
                    'confidence'       => $overallConfidence,
                    'product_id'       => $ctx->productId,
                    'image_path'       => $ctx->imagePath,
                ],
            ]);
        } catch (GenerationCancelledException) {
            return new JsonResponse([
                'cancelled' => true,
                'message'   => trans('ai-agent::app.generate.cancelled'),
            ], 409);
        } catch (\Throwable $e) {
            return new JsonResponse([
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Build an API client for the chosen Magic AI platform, or null to use the agent credential.
     *
     * @throws \RuntimeException
     */
    protected function platformClient(?int $platformId): ?AiApiClient
    {
        if ($platformId === null) {
            return null;
        }

        $platform = $this->platformRepository->find($platformId);

        $model = $platform instanceof MagicAIPlatform ? ModelRecommender::pickTextModel($platform->model_list) : null;

        throw_if($model === null, \RuntimeException::class, trans('ai-agent::app.generate.validation.platform-unavailable'));

        return resolve(AiApiClient::class)->configure(CredentialConfig::fromPlatform($platform, $model));
    }

    /**
     * Stop the admin's running image to product request before it creates a product.
     */
    public function cancel(CancelGenerateRequest $request): JsonResponse
    {
        $this->chatCancellation->request((int) auth()->guard('admin')->id(), $request->validated('request_id'));

        return new JsonResponse(['cancelled' => true]);
    }
}
