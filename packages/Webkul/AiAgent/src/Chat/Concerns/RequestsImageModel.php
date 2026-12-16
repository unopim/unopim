<?php

namespace Webkul\AiAgent\Chat\Concerns;

use Laravel\Ai\PendingResponses\PendingImageGeneration;
use Laravel\Ai\Responses\ImageResponse;
use Webkul\AiAgent\Chat\ChatContext;
use Webkul\AiAgent\Chat\ImageModelResolver;
use Webkul\MagicAI\Enums\AiProvider;
use Webkul\MagicAI\Models\MagicAIPlatform;
use Webkul\MagicAI\Services\ScopedProviderConfig;

trait RequestsImageModel
{
    /**
     * Aspect ratios for the sizes the image tools accept.
     */
    private const array IMAGE_ASPECT_RATIOS = [
        '1024x1024' => '1:1',
        '1024x1792' => '2:3',
        '1792x1024' => '3:2',
    ];

    /**
     * Ask the platform's image model for an image, forgetting its served models when the call itself fails.
     *
     * @throws \Throwable
     */
    public function requestImage(MagicAIPlatform $platform, AiProvider $aiProvider, PendingImageGeneration $image, string $size, string $imageModel): ImageResponse
    {
        try {
            return ScopedProviderConfig::run(
                $aiProvider->configKey(),
                $platform->providerOverrides(),
                fn (): ImageResponse => $image
                    ->size(self::IMAGE_ASPECT_RATIOS[$size] ?? '1:1')
                    ->quality('high')
                    ->generate(
                        provider: $aiProvider->toLab(),
                        model: $imageModel,
                    ),
            );
        } catch (\Throwable $e) {
            resolve(ImageModelResolver::class)->forgetServedModels($platform);

            throw $e;
        }
    }

    /**
     * Resolve the platform that serves image calls, the configured image platform when set.
     */
    public function resolveImagePlatform(ChatContext $context): MagicAIPlatform
    {
        return resolve(ImageModelResolver::class)->platform($context);
    }

    /**
     * Resolve the image model to call on the platform, the conversation's platform by default.
     *
     * @throws \RuntimeException
     */
    public function resolveImageModel(ChatContext $context, ?MagicAIPlatform $platform = null): string
    {
        return resolve(ImageModelResolver::class)->model($context, $platform ?? $context->platform);
    }
}
