<?php

namespace Webkul\AiAgent\Chat;

use Webkul\AiAgent\Services\ServedModelCatalog;
use Webkul\MagicAI\Enums\AiProvider;
use Webkul\MagicAI\Models\MagicAIPlatform;
use Webkul\MagicAI\Repository\MagicAIPlatformRepository;
use Webkul\MagicAI\Services\ManagedPlatform;
use Webkul\MagicAI\Support\ModelRecommender;

/**
 * Choose the platform and model the generate and edit image tools call.
 *
 * No model name is hardcoded: a model is used only while the provider still
 * lists it, and among those the newest image model wins, so retired models
 * drop out and new ones are picked up without a code or config change.
 */
class ImageModelResolver
{
    public function __construct(
        protected MagicAIPlatformRepository $platformRepository,
        protected ServedModelCatalog $servedModelCatalog,
        protected ManagedPlatform $managedPlatform,
    ) {}

    /**
     * Resolve the platform that serves image generation and editing.
     *
     * The admin can point image generation at a dedicated platform, which is
     * often not the text platform the conversation runs on. That setting wins
     * whenever it names an enabled, image-capable platform.
     */
    public function platform(ChatContext $context): MagicAIPlatform
    {
        $platformId = (int) core()->getConfigData('general.magic_ai.image_generation.ai_platform');

        if ($platformId === 0) {
            return $context->platform;
        }

        $platform = $this->platformRepository->find($platformId);

        if (! $platform instanceof MagicAIPlatform || ! $platform->status) {
            return $context->platform;
        }

        if (! AiProvider::tryFrom($platform->provider)?->supportsImages()) {
            return $context->platform;
        }

        return $platform->apiKeyError() ? $context->platform : $platform;
    }

    /**
     * Resolve the image model to call on the platform.
     *
     * In order: the configured image generation model, the chat model when it is
     * an image model of this platform, the newest image model the platform is
     * saved with, then the newest image model the provider serves, which a
     * managed platform never uses as it stays on its saved models. Only models
     * the provider still lists count; when it cannot be asked, the saved models do.
     *
     * @throws \RuntimeException
     */
    public function model(ChatContext $context, MagicAIPlatform $platform): string
    {
        $savedModels = array_values(array_filter(array_map(strval(...), $platform->model_list ?? [])));
        $servedModels = $this->servedModelCatalog->served($platform);

        $isAvailable = fn (string $model): bool => $model !== '' && ($servedModels === null
            ? in_array($model, $savedModels, true)
            : array_key_exists($model, $servedModels));

        $configuredModel = (string) core()->getConfigData('general.magic_ai.image_generation.ai_model');

        if (in_array($configuredModel, $savedModels, true) && $isAvailable($configuredModel)) {
            return $configuredModel;
        }

        $chatModel = $platform->is($context->platform) ? $context->model : '';

        $candidates = [
            ...ModelRecommender::imageModels([$chatModel]),
            ...ModelRecommender::imageModels($savedModels, $servedModels ?? []),
        ];

        if ($servedModels !== null && ! $this->managedPlatform->isManagedPlatform($platform)) {
            $candidates = [...$candidates, ...ModelRecommender::imageModels(array_keys($servedModels), $servedModels)];
        }

        return array_find($candidates, $isAvailable)
            ?? throw new \RuntimeException(trans('ai-agent::app.common.no-image-model', ['platform' => $platform->label]));
    }

    /**
     * Forget which models the platform's provider serves, so a model it has
     * just shut down is dropped on the next request.
     */
    public function forgetServedModels(MagicAIPlatform $platform): void
    {
        $this->servedModelCatalog->forget($platform);
    }
}
