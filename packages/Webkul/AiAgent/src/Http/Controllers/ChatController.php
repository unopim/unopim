<?php

namespace Webkul\AiAgent\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use Webkul\AiAgent\Chat\AgentRunner;
use Webkul\AiAgent\Chat\AiErrorResolver;
use Webkul\AiAgent\Chat\ChatContext;
use Webkul\AiAgent\Chat\ChatUploadStore;
use Webkul\AiAgent\Chat\ExtensionRegistry;
use Webkul\AiAgent\Http\Requests\ChatRequest;
use Webkul\AiAgent\Jobs\ChatReplyJob;
use Webkul\AiAgent\Models\ChatReply;
use Webkul\AiAgent\Repositories\ChatReplyRepository;
use Webkul\AiAgent\Services\TokenUsageRecorder;
use Webkul\MagicAI\Models\MagicAIPlatform;
use Webkul\MagicAI\Repository\MagicAIPlatformRepository;
use Webkul\MagicAI\Services\ManagedPlatform;
use Webkul\MagicAI\Support\ModelRecommender;

/**
 * Handles AI chat messages from the global floating widget.
 *
 * Uses the AgentRunner (laravel/ai-based tool calling) to let the AI
 * autonomously decide which PIM operations to perform. The controller
 * is intentionally thin — all intelligence is in the tools.
 */
class ChatController extends Controller
{
    public function __construct(
        protected AgentRunner $agentRunner,
        protected MagicAIPlatformRepository $platformRepository,
        protected ChatUploadStore $uploadStore,
    ) {}

    /**
     * Handle a chat message (text and/or images/files) — blocking JSON response.
     */
    public function send(ChatRequest $request): JsonResponse
    {
        abort_unless(bouncer()->hasPermission('ai-agent'), 403, trans('admin::app.common.unauthorized'));

        $chatContext = $this->buildChatContext($request);

        if ($chatContext instanceof JsonResponse) {
            return $chatContext;
        }

        // Release session lock before the blocking LLM call so other
        // admin requests (product edits, navigation) aren't blocked.
        if (session()->isStarted()) {
            session()->save();
        }

        try {
            $result = $this->agentRunner->run($chatContext);

            $this->recordTokenUsage(
                $chatContext,
                $result['data']['tokens_used'] ?? 0,
                $result['data']['cached_tokens'] ?? 0,
            );

            return new JsonResponse($result);
        } catch (Throwable $e) {
            $resolved = AiErrorResolver::resolve($e);
            $rejectsImages = AiErrorResolver::rejectsImageInput($e);

            if ($rejectsImages) {
                $this->uploadStore->forgetImages($chatContext->uploadedImagePaths);
            }

            if ($resolved['is_known']) {
                Log::warning('AI Agent chat provider error', [
                    'type'    => $e::class,
                    'message' => $e->getMessage(),
                ]);
            } else {
                Log::error('AI Agent chat error', ['exception' => $e]);
            }

            return new JsonResponse([
                'reply'          => $resolved['message'],
                'action'         => 'error',
                'discard_images' => $rejectsImages,
            ], $resolved['is_known'] ? $resolved['status'] : 422);
        }
    }

    /**
     * Handle a chat message with Server-Sent Events streaming.
     *
     * Returns real-time progress: tool-call indicators, text chunks, and final result.
     */
    public function stream(ChatRequest $request): StreamedResponse|JsonResponse
    {
        abort_unless(bouncer()->hasPermission('ai-agent'), 403, trans('admin::app.common.unauthorized'));

        $chatContext = $this->buildChatContext($request);

        if ($chatContext instanceof JsonResponse) {
            return $chatContext;
        }

        return $this->agentRunner->runStreaming($chatContext);
    }

    /**
     * Start generating a reply on the queue and return its id immediately.
     *
     * ChatReplyJob writes the reply into its ai_agent_chat_replies row as it
     * streams, so it survives a full page reload: the widget polls
     * replyStatus() and resumes on the next page instead of holding an SSE
     * connection that navigation would close. A platform that is not stored
     * (an extension provider) cannot be rebuilt on a worker, so the widget is
     * told to stream instead (409).
     */
    public function sendAsync(ChatRequest $request): JsonResponse
    {
        $chatContext = $this->buildChatContext($request);

        if ($chatContext instanceof JsonResponse) {
            return $chatContext;
        }

        if (! $chatContext->platform->exists) {
            return new JsonResponse(['reply_id' => null], 409);
        }

        $reply = resolve(ChatReplyRepository::class)->create([
            'user_id'         => $chatContext->user?->id,
            'conversation_id' => $chatContext->conversationId,
            'status'          => ChatReply::STATUS_QUEUED,
        ]);

        ChatReplyJob::dispatch($reply->id, [
            'message'            => $chatContext->message,
            'history'            => $chatContext->history,
            'productId'          => $chatContext->productId,
            'productSku'         => $chatContext->productSku,
            'productName'        => $chatContext->productName,
            'locale'             => $chatContext->locale,
            'channel'            => $chatContext->channel,
            'platform_id'        => $chatContext->platform->id,
            'model'              => $chatContext->model,
            'uploadedImagePaths' => $chatContext->uploadedImagePaths,
            'uploadedFilePaths'  => $chatContext->uploadedFilePaths,
            'currentPage'        => $chatContext->currentPage,
            'admin_id'           => $chatContext->user?->id,
            'conversationId'     => $chatContext->conversationId,
            'requestId'          => $chatContext->requestId,
            'hasNewImages'       => $chatContext->hasNewImages,
            'extensions'         => $chatContext->extensions,
            'localeFromPage'     => $chatContext->localeFromPage,
        ]);

        return new JsonResponse(['reply_id' => $reply->id, 'status' => ChatReply::STATUS_QUEUED]);
    }

    /**
     * Poll one of the admin's async replies: status and the text so far.
     *
     * Another admin's reply id answers 404, the same as an unknown id.
     */
    public function replyStatus(string $id): JsonResponse
    {
        abort_unless(bouncer()->hasPermission('ai-agent'), 403, trans('admin::app.common.unauthorized'));

        $reply = resolve(ChatReplyRepository::class)->findForUser($id, (int) auth()->guard('admin')->id());

        if (! $reply) {
            return new JsonResponse([
                'status' => ChatReply::STATUS_ERROR,
                'error'  => trans('ai-agent::app.common.reply-not-found'),
                'done'   => true,
            ], 404);
        }

        return new JsonResponse([
            'status'       => $reply->status,
            'content'      => $reply->content ?? '',
            'agent_status' => $reply->agent_status,
            'actions'      => $reply->actions,
            'tokens_used'  => $reply->tokens_used,
            'error'        => $reply->error,
            'done'         => $reply->isFinished(),
        ]);
    }

    /**
     * Cancel one of the admin's replies that no worker has picked up yet.
     *
     * The widget calls this when a reply stays queued (no queue worker is
     * running) and then streams the turn instead. `cancelled` is false once a
     * worker claimed the reply; the widget then keeps polling.
     */
    public function cancelReply(string $id): JsonResponse
    {
        abort_unless(bouncer()->hasPermission('ai-agent'), 403, trans('admin::app.common.unauthorized'));

        return new JsonResponse([
            'cancelled' => resolve(ChatReplyRepository::class)->cancelQueued($id, (int) auth()->guard('admin')->id()),
        ]);
    }

    /**
     * Build ChatContext from request, or return error JsonResponse.
     */
    protected function buildChatContext(ChatRequest $request): ChatContext|JsonResponse
    {
        // Check if Agentic PIM is enabled
        $agenticEnabled = core()->getConfigData('general.magic_ai.agentic_pim.enabled');

        if (! $agenticEnabled) {
            return new JsonResponse([
                'reply'  => trans('ai-agent::app.common.chat-disabled'),
                'action' => 'error',
            ], 422);
        }

        // Check daily token budget
        $budgetError = $this->checkTokenBudget();

        if ($budgetError instanceof JsonResponse) {
            return $budgetError;
        }

        // Resolve AI platform
        $platform = $this->resolvePlatform(
            (int) $request->input('platform_id', 0),
        );

        if (! $platform instanceof MagicAIPlatform) {
            return new JsonResponse([
                'reply'  => trans('ai-agent::app.common.no-platform'),
                'action' => 'error',
            ], 422);
        }

        // Verify the platform's API key is decryptable before proceeding.
        // If the APP_KEY changed after the platform was saved, every access
        // to api_key throws DecryptException — catch it early with a clear message.
        $apiKeyError = $platform->apiKeyError();

        if ($apiKeyError) {
            return new JsonResponse([
                'reply'  => trans('ai-agent::app.common.error-api-key-corrupted', ['error' => $apiKeyError]),
                'action' => 'error',
            ], 422);
        }

        // When the widget doesn't pass an explicit model, pick a text-capable
        // one from the platform's list. The previous `model_list[0]` fallback
        // would select whichever model sorted first, so providers like OpenAI
        // that expose image-only entries (e.g. chatgpt-image-latest, dall-e-*)
        // could land on a model the text agent cannot call.
        $model = (string) resolve(ManagedPlatform::class)->resolveModel(
            $platform,
            (string) $request->input('model', '') ?: (ModelRecommender::pickTextModel($platform->model_list ?? []) ?? 'gpt-4o'),
        );

        $imagePaths = $this->uploadStore->images($request->file('images', []), $request->conversationId());
        $filePaths = $this->uploadStore->files($request->file('files', []), $request->conversationId());

        // Build context
        $context = $request->input('context', []);
        $message = $request->input('message', '');

        // Catalog scope: the page locale and channel each win when valid (active locale,
        // existing channel) and otherwise fall back independently to the framework's
        // resolution (request input > admin catalog scope > default channel). This does
        // not check that the channel supports the locale; tools that write scoped values
        // validate the pair themselves.
        $pageLocale = $this->activeLocaleCode($context['locale'] ?? null);
        $locale = $pageLocale ?? $this->resolveActiveLocaleCode(null);
        $channel = $this->resolveExistingChannelCode($context['channel'] ?? null);

        // If no message but files/images attached, provide a default instruction
        if (empty($message) && ($imagePaths !== [] || $filePaths !== [])) {
            $message = trans('ai-agent::app.common.process-attached-files');
        }

        return new ChatContext(
            message: $message,
            history: $request->input('history', []),
            productId: empty($context['product_id']) ? null : (int) $context['product_id'],
            productSku: $context['product_sku'] ?? null,
            productName: $context['product_name'] ?? null,
            locale: $locale,
            channel: $channel,
            platform: $platform,
            model: $model,
            uploadedImagePaths: $imagePaths,
            uploadedFilePaths: $filePaths,
            currentPage: $context['current_page'] ?? null,
            user: auth()->guard('admin')->user(),
            conversationId: $request->conversationId(),
            requestId: $request->validated('request_id'),
            hasNewImages: $request->hasFile('images'),
            extensions: $request->validated('extensions') ?? [],
            localeFromPage: $pageLocale !== null,
        );
    }

    /**
     * Resolve the locale the chat works in: the page's locale if it is active, else the catalog scope.
     */
    protected function resolveActiveLocaleCode(mixed $pageLocale): string
    {
        return $this->activeLocaleCode($pageLocale)
            ?? $this->activeLocaleCode(core()->getRequestedLocaleCode())
            ?? core()->getDefaultLocaleCodeFromDefaultChannel();
    }

    /**
     * Return the code when it is an active locale, otherwise null.
     */
    protected function activeLocaleCode(mixed $code): ?string
    {
        if (! \is_string($code)) {
            return null;
        }

        return \in_array($code, core()->getAllActiveLocales()->pluck('code')->all(), true) ? $code : null;
    }

    /**
     * Resolve the channel the chat works in: the page's channel if it exists, else the catalog scope.
     */
    protected function resolveExistingChannelCode(mixed $pageChannel): string
    {
        $channelCodes = core()->getAllChannels()->pluck('code')->all();

        foreach ([$pageChannel, core()->getRequestedChannelCode()] as $candidate) {
            if (\is_string($candidate) && \in_array($candidate, $channelCodes, true)) {
                return $candidate;
            }
        }

        return (string) core()->getDefaultChannelCode();
    }

    /**
     * Check if the daily token budget has been exceeded.
     */
    protected function checkTokenBudget(): ?JsonResponse
    {
        $perUserBudget = (int) (core()->getConfigData('general.magic_ai.agentic_pim.daily_token_budget_per_user') ?: 0);

        if ($perUserBudget > 0) {
            $todayUsage = (int) DB::table('ai_agent_token_usage')
                ->where('user_id', auth()->guard('admin')->id())
                ->where('usage_date', now()->toDateString())
                ->sum('tokens_used');

            if ($todayUsage >= $perUserBudget) {
                return new JsonResponse([
                    'reply'  => trans('ai-agent::app.common.token-budget-exhausted', ['used' => $todayUsage, 'budget' => $perUserBudget]),
                    'action' => 'error',
                ], 429);
            }

            return null;
        }

        $configValue = core()->getConfigData('general.magic_ai.agentic_pim.daily_token_budget');

        // Default to 0 (unlimited) if not explicitly configured
        // The config default_value is a form hint only — runtime may return null or empty
        $budget = (int) ($configValue ?: 0);

        if ($budget <= 0) {
            return null; // 0 or unset = unlimited
        }

        $todayUsage = (int) DB::table('ai_agent_token_usage')
            ->where('usage_date', now()->toDateString())
            ->sum('tokens_used');

        if ($todayUsage >= $budget) {
            return new JsonResponse([
                'reply'  => trans('ai-agent::app.common.token-budget-exhausted', ['used' => $todayUsage, 'budget' => $budget]),
                'action' => 'error',
            ], 429);
        }

        return null;
    }

    /**
     * Record token usage for budget tracking.
     */
    protected function recordTokenUsage(ChatContext $context, int $tokensUsed, int $cachedTokens = 0): void
    {
        resolve(TokenUsageRecorder::class)->record($context->user?->id, $tokensUsed, $cachedTokens);
    }

    /**
     * Resolve the AI platform to use; a failing or inactive extension provider
     * falls back to the stored default instead of failing the chat.
     */
    protected function resolvePlatform(int $platformId): ?MagicAIPlatform
    {
        if ($platformId < 0) {
            try {
                $platform = app(ExtensionRegistry::class)->resolve($platformId);
            } catch (Throwable $e) {
                report($e);

                $platform = null;
            }

            if ($platform && $platform->status) {
                return $platform;
            }
        }

        if ($platformId > 0) {
            $platform = $this->platformRepository->find($platformId);

            if ($platform && $platform->status) {
                return $platform;
            }
        }

        // Try default platform
        $platform = $this->platformRepository->getActiveDefault();

        if ($platform) {
            return $platform;
        }

        // Fallback: first active platform
        $activeList = $this->platformRepository->getActiveList();

        return $activeList->first();
    }

    /**
     * Store user feedback (like/dislike) for a chat message.
     */
    public function rate(Request $request): JsonResponse
    {
        abort_unless(bouncer()->hasPermission('ai-agent'), 403, trans('admin::app.common.unauthorized'));

        $request->validate([
            'rating'  => ['required', 'in:helpful,not_helpful'],
            'message' => ['nullable', 'string', 'max:5000'],
        ]);

        $user = auth()->guard('admin')->user();
        $rating = $request->input('rating');
        $messageText = $request->input('message', '');
        $ratingLabel = $rating === 'helpful' ? 'positive' : 'negative';

        DB::table('ai_agent_memories')->insert([
            'scope'      => 'catalog',
            'key'        => "message_feedback:{$ratingLabel}",
            'user_id'    => $user?->id,
            'value'      => mb_substr((string) $messageText, 0, 500),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($rating === 'helpful' && ! empty($messageText)) {
            $existing = DB::table('ai_agent_memories')
                ->where('scope', 'catalog')
                ->where('key', 'content_style_preference')
                ->where('user_id', $user?->id)
                ->first();

            $hint = 'User found this response helpful: '.mb_substr((string) $messageText, 0, 200);

            if ($existing) {
                $styleHints = mb_substr($existing->value.'; '.$hint, -500);
                DB::table('ai_agent_memories')->where('id', $existing->id)->update([
                    'value'      => $styleHints,
                    'updated_at' => now(),
                ]);
            } else {
                DB::table('ai_agent_memories')->insert([
                    'scope'      => 'catalog',
                    'key'        => 'content_style_preference',
                    'user_id'    => $user?->id,
                    'value'      => $hint,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        return new JsonResponse(['success' => true]);
    }

    /**
     * Return the Magic AI configuration info for the chat widget header.
     */
    public function magicAiConfig(): JsonResponse
    {
        $platform = (string) (core()->getConfigData('general.magic_ai.settings.ai_platform') ?? 'openai');
        $models = (string) (core()->getConfigData('general.magic_ai.settings.api_model') ?? '');
        $enabled = (bool) core()->getConfigData('general.magic_ai.settings.enabled');
        $agenticEnabled = (bool) core()->getConfigData('general.magic_ai.agentic_pim.enabled');

        $modelList = array_values(array_filter(array_map(trim(...), explode(',', $models))));
        $model = ModelRecommender::pickTextModel($modelList) ?? '';

        return new JsonResponse([
            'enabled'         => $enabled,
            'agentic_enabled' => $agenticEnabled,
            'platform'        => $platform,
            'model'           => $model ?: ucfirst($platform),
            'label'           => $model !== '' && $model !== '0' ? $model.' ('.ucfirst($platform).')' : ucfirst($platform),
        ]);
    }
}
