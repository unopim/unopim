<?php

namespace Webkul\AiAgent\Pipelines\Stages;

use Webkul\AiAgent\Contracts\PipelineStageContract;
use Webkul\AiAgent\DTOs\AgentPayload;
use Webkul\AiAgent\DTOs\CredentialConfig;
use Webkul\AiAgent\Exceptions\PipelineException;
use Webkul\AiAgent\Exceptions\TokenBudgetExceededException;
use Webkul\AiAgent\Http\Client\AiApiClient;
use Webkul\AiAgent\Repositories\CredentialRepository;
use Webkul\AiAgent\Services\TokenBudget;
use Webkul\AiAgent\Services\TokenUsageRecorder;

/**
 * Calls the AI provider API via the cURL client and attaches
 * the response to the payload metadata.
 */
class CallAiProviderStage implements PipelineStageContract
{
    public function __construct(
        protected AiApiClient $apiClient,
        protected CredentialRepository $credentialRepository,
        protected TokenUsageRecorder $usageRecorder,
        protected TokenBudget $tokenBudget = new TokenBudget,
    ) {}

    /**
     * {@inheritdoc}
     *
     * @throws PipelineException when the daily token budget is used up
     */
    public function handle(AgentPayload $payload, \Closure $next): AgentPayload
    {
        $userId = $payload->metadata['userId'] ?? auth()->guard('admin')->id();
        $userId = $userId !== null ? (int) $userId : null;

        try {
            $this->tokenBudget->ensureAvailable($userId);
        } catch (TokenBudgetExceededException $e) {
            throw new PipelineException($e->getMessage(), self::class, $e);
        }

        $credential = $this->credentialRepository->findOrFail($payload->credentialId);
        $config = CredentialConfig::fromModel($credential);

        $this->apiClient->configure($config);

        $response = $this->apiClient->chat(
            messages: $payload->messages,
            maxTokens: $payload->metadata['maxTokens'] ?? 4096,
            temperature: $payload->metadata['temperature'] ?? 0.7,
        );

        $this->usageRecorder->record(
            userId: $userId,
            tokensUsed: (int) ($response['tokensUsed'] ?? 0),
            cachedTokens: (int) ($response['cachedTokens'] ?? 0),
        );

        $enriched = $payload->withMetadata([
            'aiResponse'   => $response['content'] ?? '',
            'tokensUsed'   => $response['tokensUsed'] ?? 0,
            'cachedTokens' => $response['cachedTokens'] ?? 0,
            'rawResponse'  => $response,
        ]);

        return $next($enriched);
    }
}
