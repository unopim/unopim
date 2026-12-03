{{-- Agenting PIM — Non-blocking side panel (Copilot style) --}}

@php
    $magicAiEnabled  = (bool) core()->getConfigData('general.magic_ai.settings.enabled');
    $magicAiPlatform = core()->getConfigData('general.magic_ai.settings.ai_platform') ?? 'openai';
    $magicAiModels   = core()->getConfigData('general.magic_ai.settings.api_model') ?? '';
    $magicAiModel    = trim(explode(',', $magicAiModels)[0]) ?: ucfirst($magicAiPlatform);

    $platformRepo    = app(\Webkul\MagicAI\Repository\MagicAIPlatformRepository::class);
    $extensionRegistry = app(\Webkul\AiAgent\Chat\ExtensionRegistry::class);
    $resultRenderers = app(\Webkul\AiAgent\Chat\ResultRendererRegistry::class);
    $aiPlatforms = array_merge($extensionRegistry->options(), $platformRepo->getActivePlatformOptions());
    $defaultPlatform = collect($aiPlatforms)->firstWhere('is_default', true);
    $defaultPlatformId = $defaultPlatform['id'] ?? ($aiPlatforms[0]['id'] ?? null);

    // Default panel state for fresh sessions. Stored user preference in
    // sessionStorage still wins — see restoreState() below.
    $openByDefault = (bool) (core()->getConfigData('general.magic_ai.agentic_pim.open_by_default') ?? false);

    // Chat images render inline only from the public storage path on the app's
    // own host, or from a configured S3/CDN host. Anything else is a link.
    $appImageHost = parse_url((string) config('app.url'), PHP_URL_HOST) ?: null;
    $storageImagePath = app(\Webkul\AiAgent\Chat\ReplyGuard::class)->publicStoragePath();
    $allowedImageHosts = collect([
        parse_url((string) (config('filesystems.disks.s3.url') ?: ''), PHP_URL_HOST),
    ])->filter()->unique()->values();

    // Replies run on a queue worker (and survive navigation) only when the
    // queue driver runs jobs out of the request; otherwise the turn streams
    // over SSE as before.
    $asyncReplies = \Webkul\AiAgent\Jobs\ChatReplyJob::runsAsync(config('queue.default'));
    $replyPollLimitMs = (\Webkul\AiAgent\Jobs\ChatReplyJob::timeoutFor(config('queue.default')) + 30) * 1000;
@endphp

<v-agenting-pim></v-agenting-pim>

<script>
// Dock the layout before Vue paints to avoid a content-jump flash on refresh.
(function () {
    var openByDefault = @json($openByDefault);
    var open = openByDefault;
    try {
        var raw = sessionStorage.getItem('agenting_pim_state');
        if (raw) {
            var s = JSON.parse(raw);
            if (typeof s.isOpen === 'boolean') open = s.isOpen;
        }
    } catch (e) {}
    if (!open) return;
    document.body.classList.add('ap-panel-open', 'ap-no-anim');
    requestAnimationFrame(function () {
        requestAnimationFrame(function () { document.body.classList.remove('ap-no-anim'); });
    });
})();
</script>

@foreach($extensionRegistry->composers() as $composer)
    @include($composer['view'])
@endforeach

@foreach($resultRenderers->views() as $rendererView)
    @include($rendererView)
@endforeach

@pushOnce('scripts')
<script type="text/x-template" id="v-agenting-pim-template">
    <div class="ap-shell">
        {{-- Rendered outside #app: the panel is docked, so it must not sit inside
             the element the docked layout shrinks (see the layout CSS below). --}}
        <teleport to="body">
        {{-- ── Backdrop (small screens: covers page behind panel) ── --}}
        <transition name="ap-fade">
            <div
                v-if="isOpen"
                class="ap-backdrop"
                @click="close"
            ></div>
        </transition>

        {{-- ── Side Panel ──────────────────────────────────── --}}
        <transition :name="noTransition ? '' : 'ap-slide'">
            <div
                v-if="isOpen"
                id="agenting-pim-panel"
                class="ap-panel"
                @click="handleInternalLink"
                role="dialog"
                aria-modal="true"
                aria-label="@lang('ai-agent::app.widget.panel-title')"
            >
                {{-- Header --}}
                <div class="ap-header flex items-center justify-between px-4 py-2.5 flex-shrink-0">
                    <div class="flex items-center gap-2.5">
                        <div class="w-7 h-7 rounded-lg bg-white/20 flex items-center justify-center flex-shrink-0">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2L15.09 8.26L22 9.27L17 14.14L18.18 21.02L12 17.77L5.82 21.02L7 14.14L2 9.27L8.91 8.26L12 2Z"/></svg>
                        </div>
                        <div>
                            <p class="ap-header-title">@lang('ai-agent::app.widget.panel-title')</p>
                            <p class="ap-header-sub">@lang('ai-agent::app.widget.panel-subtitle')</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-1">
                        <a href="{{ route('ai-agent.settings') }}" class="ap-header-btn" title="@lang('ai-agent::app.widget.ai-settings')" aria-label="@lang('ai-agent::app.widget.ai-settings')">
                            <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 15a3 3 0 100-6 3 3 0 000 6z"/><path d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 010 2.83 2 2 0 01-2.83 0l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 01-4 0v-.09A1.65 1.65 0 009 19.4a1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 01-2.83-2.83l.06-.06A1.65 1.65 0 004.68 15a1.65 1.65 0 00-1.51-1H3a2 2 0 010-4h.09A1.65 1.65 0 004.6 9a1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 012.83-2.83l.06.06A1.65 1.65 0 009 4.68a1.65 1.65 0 001-1.51V3a2 2 0 014 0v.09a1.65 1.65 0 001 1.51 1.65 1.65 0 001.82-.33l.06-.06a2 2 0 012.83 2.83l-.06.06A1.65 1.65 0 0019.4 9a1.65 1.65 0 001.51 1H21a2 2 0 010 4h-.09a1.65 1.65 0 00-1.51 1z"/></svg>
                        </a>
                        <button v-if="activeTab === 'chat' && messages.length > 0" @click="newSession" class="ap-header-btn" :title="trans.newConversation" :aria-label="trans.newConversation">
                            <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>
                        </button>
                        <button @click="close" class="ap-header-btn" :title="trans.close" :aria-label="trans.close">
                            <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                </div>

                {{-- Product Context Banner --}}
                <div v-if="productContext" class="ap-context-banner">
                    <svg width="13" height="13" class="ap-context-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                    <span class="ap-context-text" v-text="trans.editing + ': ' + (productContext.sku || trans.product + ' #' + productContext.id)"></span>
                    <button @click="productContext = null" class="ap-context-close" :title="trans.close" :aria-label="trans.close">
                        <svg width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                {{-- Tab Bar --}}
                <div class="ap-tab-bar">
                    <button @click="activeTab = 'capabilities'" class="ap-tab-btn" :class="{ 'ap-tab-active': activeTab === 'capabilities' }">
                        <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
                        @lang('ai-agent::app.widget.capabilities')
                    </button>
                    <button @click="activeTab = 'chat'" class="ap-tab-btn" :class="{ 'ap-tab-active': activeTab === 'chat' }">
                        <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                        @lang('ai-agent::app.widget.chat')
                        <span v-if="messages.filter(m => m.role === 'assistant').length > 0"
                            style="min-width:16px;height:16px;background:rgb(var(--c-primary-100));color:rgb(var(--c-primary-600));border-radius:9999px;font-size:8px;font-weight:700;display:inline-flex;align-items:center;justify-content:center;padding:0 3px;"
                            v-text="messages.filter(m => m.role === 'assistant').length"></span>
                    </button>
                    <button @click="activeTab = 'sessions'" class="ap-tab-btn" :class="{ 'ap-tab-active': activeTab === 'sessions' }">
                        <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 8v4l3 3"/><circle cx="12" cy="12" r="10"/></svg>
                        @lang('ai-agent::app.widget.sessions')
                        <span v-if="sessions.length > 0"
                            style="min-width:16px;height:16px;background:rgb(var(--c-primary-100));color:rgb(var(--c-primary-600));border-radius:9999px;font-size:8px;font-weight:700;display:inline-flex;align-items:center;justify-content:center;padding:0 3px;"
                            v-text="sessions.length"></span>
                    </button>
                </div>

                {{-- Capabilities Tab --}}
                <div v-show="activeTab === 'capabilities'" style="flex:1;overflow-y:auto;padding:16px;">
                    {{-- Search bar --}}
                    <div style="position:relative;margin-bottom:12px;">
                        <svg class="ap-search-icon" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                        <input
                            v-model="capabilitySearch"
                            type="text"
                            :placeholder="trans.searchCapabilities"
                            :aria-label="trans.searchCapabilities"
                            class="ap-search-input"
                        />
                    </div>

                    {{-- Capability tiles --}}
                    <div v-if="filteredCapabilities.length" class="grid grid-cols-2 gap-2.5">
                        <button v-for="cap in filteredCapabilities" :key="cap.key" @click="activateCapability(cap)"
                            class="flex flex-col items-start gap-2 p-3 rounded-lg border border-gray-200 dark:border-cherry-700 hover:border-primary-300 dark:hover:border-primary-600 hover:bg-primary-50 dark:hover:bg-cherry-800 transition-all text-left group">
                            <div class="w-8 h-8 rounded-lg flex items-center justify-center" :style="{ background: cap.color + '15' }">
                                <span v-html="sanitizeSvg(cap.iconSvg)" :style="{ color: cap.color }"></span>
                            </div>
                            <div>
                                <p class="text-xs font-semibold text-gray-700 dark:text-gray-200 group-hover:text-primary-700 dark:group-hover:text-primary-400 leading-tight" v-text="cap.label"></p>
                                <p class="text-[10px] text-gray-400 dark:text-gray-500 mt-0.5 leading-snug" v-text="cap.description"></p>
                            </div>
                        </button>
                    </div>
                    <p v-else class="text-xs text-gray-400 text-center py-8" v-text="trans.noMatch"></p>
                </div>

                {{-- Sessions Tab --}}
                <div v-show="activeTab === 'sessions'" style="flex:1;overflow-y:auto;display:flex;flex-direction:column;">
                    {{-- New session button --}}
                    <div class="ap-session-new-wrap">
                        <button @click="createNewSession"
                            class="ap-session-new-btn">
                            <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>
                            <span v-text="trans.newSession"></span>
                        </button>
                    </div>

                    {{-- Session list --}}
                    <div v-if="sessions.length" style="flex:1;overflow-y:auto;padding:8px;">
                        <div v-for="(session, idx) in sessions" :key="session.id"
                            @click="switchToSession(session.id)"
                            @keydown.enter.prevent="switchToSession(session.id)"
                            @keydown.space.prevent="switchToSession(session.id)"
                            role="button"
                            tabindex="0"
                            class="ap-session-card"
                            :class="{ 'ap-session-card-active': session.id === activeSessionId }">
                            {{-- Session icon --}}
                            <div class="ap-session-icon"
                                :class="{ 'ap-session-icon-active': session.id === activeSessionId }">
                                <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                            </div>

                            {{-- Session info --}}
                            <div style="flex:1;min-width:0;">
                                <p class="ap-session-title" v-text="session.name"></p>
                                <p class="ap-session-meta">
                                    <span v-text="session.messageCount + ' ' + trans.messages"></span>
                                    &middot; <span v-text="session.lastActive"></span>
                                </p>
                            </div>

                            {{-- Active indicator --}}
                            <div v-if="session.id === activeSessionId"
                                style="width:8px;height:8px;border-radius:50%;background:rgb(var(--c-primary-600));flex-shrink:0;"></div>

                            {{-- Delete button --}}
                            <button v-else @click.stop="confirmDeleteSession(session.id)"
                                :title="trans.deleteSession"
                                :aria-label="trans.deleteSession"
                                class="ap-session-delete"
                                @mouseenter="$event.currentTarget.style.color='rgb(var(--c-danger))'"
                                @mouseleave="$event.currentTarget.style.color='#9ca3af'"
                            >
                                <svg width="12" height="12" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>
                            </button>
                        </div>
                    </div>

                    {{-- Empty state --}}
                    <div v-else style="flex:1;display:flex;align-items:center;justify-content:center;padding:32px;">
                        <div style="text-align:center;">
                            <svg class="ap-empty-icon" width="32" height="32" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path d="M12 8v4l3 3"/><circle cx="12" cy="12" r="10"/></svg>
                            <p class="ap-empty-text" v-text="trans.noSessions"></p>
                        </div>
                    </div>
                </div>

                {{-- Chat Tab --}}
                <div v-show="activeTab === 'chat'" style="flex:1;display:flex;flex-direction:column;min-height:0;overflow:hidden;">

                    {{-- Chat sub-header: capability badge + clear --}}
                    <div class="ap-chat-subheader">
                        <div style="display:flex;align-items:center;gap:6px;">
                            <span v-if="activeCapability"
                                style="font-size:10px;font-weight:600;padding:2px 8px;border-radius:9999px;"
                                :style="{ background: activeCapability.color + '18', color: activeCapability.color }"
                                v-text="activeCapability.label"></span>
                            <span v-else class="ap-chat-meta" v-text="trans.generalChat"></span>
                            <span v-if="messages.length > 0" class="ap-chat-meta">· <span v-text="messages.filter(m => m.role === 'user').length"></span> @lang('ai-agent::app.widget.messages')</span>
                        </div>
                        <button v-if="messages.length > 0" @click="clearChat"
                            class="ap-clear-chat-btn"
                            :title="trans.clearChat">
                            <svg width="10" height="10" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>
                            @lang('ai-agent::app.widget.clear-chat')
                        </button>
                    </div>

                    <div ref="messagesEl" @scroll.passive="onMessagesScroll" class="flex flex-1 flex-col gap-[18px] min-h-0 overflow-y-auto px-4 py-3.5">
                        {{-- Empty state --}}
                        <div v-if="messages.length === 0 && !isLoading" class="flex flex-col items-center justify-center h-full text-center py-8">
                            <svg class="w-10 h-10 text-primary-200 dark:text-primary-800 mb-3" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2L15.09 8.26L22 9.27L17 14.14L18.18 21.02L12 17.77L5.82 21.02L7 14.14L2 9.27L8.91 8.26L12 2Z"/></svg>
                            <p class="text-sm font-medium text-gray-500 dark:text-gray-400">
                                <template v-if="activeCapability"><span v-text="trans.readyFor"></span> <strong class="text-primary-600 dark:text-primary-400" v-text="activeCapability.label"></strong></template>
                                <template v-else><span v-text="trans.catalogHelp"></span></template>
                            </p>
                            <p v-if="activeCapability" class="text-[11px] text-gray-400 dark:text-gray-500 mt-1.5 max-w-[260px] leading-relaxed" v-text="activeCapability.hint"></p>
                            <p v-if="productContext" class="text-[11px] text-primary-500 dark:text-primary-400 mt-2"><span v-text="trans.context"></span>: <strong v-text="productContext.sku || trans.product + ' #' + productContext.id"></strong></p>
                            <div v-if="!activeCapability" class="ap-starters" role="list" :aria-label="trans.starterTitle">
                                <button v-for="prompt in starterPrompts" :key="prompt" type="button" role="listitem" class="ap-starter border-gray-200 dark:border-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-cherry-800" @click="useStarter(prompt)" v-text="prompt"></button>
                            </div>
                        </div>

                        <template v-for="(msg, idx) in messages" :key="idx">
                            {{-- User --}}
                            <div v-if="msg.role === 'user'" class="flex justify-end gap-2 items-end">
                                <div class="max-w-[85%] space-y-1.5">
                                    <div v-if="msg.files && msg.files.length" class="flex flex-wrap gap-1.5 justify-end">
                                        <template v-for="(f, fi) in msg.files" :key="fi">
                                            <img v-if="f.type === 'image'" :src="f.preview" class="w-20 h-20 rounded-lg object-cover border border-gray-200 dark:border-cherry-700"/>
                                            <div v-else class="flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg text-xs bg-primary-50 dark:bg-primary-900/20 border border-primary-200 dark:border-primary-800 text-primary-600 dark:text-primary-400">
                                                <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                                                <span class="max-w-[100px] truncate font-medium" v-text="f.name"></span>
                                            </div>
                                        </template>
                                    </div>
                                    <div v-if="msg.content" style="background:rgb(var(--c-primary-600));color:#fff;font-size:13px;padding:10px 14px;border-radius:14px 14px 4px 14px;white-space:pre-wrap;line-height:1.55;max-width:100%;word-break:break-word;" v-text="msg.content"></div>
                                </div>
                            </div>

                            {{-- Assistant --}}
                            <div v-else>
                                <div class="space-y-2.5">
                                    {{-- Response --}}
                                    <div style="padding:2px 0;">
                                        <div class="text-[13px] text-gray-700 dark:text-gray-300 leading-[1.75] ap-ai-response" v-html="renderMarkdown(renderContent(msg, idx))"></div>
                                    </div>

                                    {{-- Result details card --}}
                                    <component v-if="resultComponent(msg.presentation)" :is="resultComponent(msg.presentation)"
                                        :descriptor="msg.presentation" :visible="isOpen && activeTab === 'chat'" class="mt-4"></component>

                                    <div v-if="!resultComponent(msg.presentation) && msg.result && Object.keys(msg.result).length" class="rounded-xl border border-primary-200 dark:border-cherry-700 overflow-hidden">
                                        <div class="px-4 py-2 border-b border-primary-100 dark:border-cherry-700" style="background:linear-gradient(135deg,rgb(var(--c-primary-50)),rgb(var(--c-primary-100)));">
                                            <p class="text-[10px] font-bold text-primary-500 dark:text-primary-400 uppercase tracking-wider" v-text="trans.result"></p>
                                        </div>
                                        <div class="px-4 py-3 space-y-2 bg-white dark:bg-cherry-800">
                                            <template v-for="(val, key) in msg.result" :key="key">
                                                <div v-if="val !== null && val !== ''" class="text-xs leading-relaxed">
                                                    <span class="text-primary-400 dark:text-primary-500 capitalize font-semibold" v-text="String(key).replace(/_/g, ' ') + ': '"></span>
                                                    {{-- Boolean --}}
                                                    <span v-if="typeof val === 'boolean'" class="inline-flex items-center gap-1 font-semibold" :class="val ? 'text-emerald-600' : 'text-red-400'">
                                                        <span v-text="val ? '✓ ' + trans.yes : '✗ ' + trans.no"></span>
                                                    </span>
                                                    {{-- Array --}}
                                                    <template v-else-if="Array.isArray(val)">
                                                        <div v-if="val.length === 0" class="mt-0.5 text-gray-400 italic" v-text="trans.none"></div>
                                                        <div v-else class="mt-1 flex flex-wrap gap-1">
                                                            <span v-for="(item, i) in val" :key="i" class="inline-block px-2 py-0.5 rounded-md text-[11px] font-medium bg-primary-50 dark:bg-primary-900/20 text-primary-600 dark:text-primary-400 border border-primary-100 dark:border-primary-800" v-text="item"></span>
                                                        </div>
                                                    </template>
                                                    {{-- Number --}}
                                                    <span v-else-if="typeof val === 'number'" class="font-bold text-gray-800 dark:text-gray-200" v-text="val"></span>
                                                    {{-- String --}}
                                                    <span v-else class="text-gray-700 dark:text-gray-300 font-medium" v-text="val"></span>
                                                </div>
                                            </template>
                                        </div>
                                    </div>

                                    {{-- Action buttons --}}
                                    <div class="flex gap-2.5 flex-wrap mt-3 mb-1">
                                        <a v-if="msg.product_url" :href="msg.product_url" class="inline-flex items-center gap-1.5 text-xs font-semibold text-white px-4 py-2 rounded-lg transition-all hover:shadow-md" style="background:linear-gradient(135deg,rgb(var(--c-primary-600)),rgb(var(--c-primary-500)));">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                                            @lang('ai-agent::app.widget.view-product')
                                        </a>
                                        <button
                                            v-if="msg.download_url"
                                            @click="downloadFile(msg.download_url)"
                                            type="button"
                                            class="inline-flex items-center gap-1.5 text-xs font-semibold text-white px-4 py-2 rounded-lg transition-all hover:shadow-md"
                                            style="background:linear-gradient(135deg,rgb(var(--c-success)),rgb(var(--c-success)));border:none;cursor:pointer;"
                                        >
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                                            @lang('ai-agent::app.widget.download')
                                        </button>
                                    </div>

                                    <div v-if="msg.token_estimate" class="ap-estimate" role="note" :aria-label="trans.tokenEstimateTitle">
                                        <div class="ap-estimate-head">
                                            <span class="icon-information ap-estimate-icon" aria-hidden="true"></span>
                                            <p class="ap-estimate-title" v-text="trans.tokenEstimateTitle"></p>
                                        </div>
                                        <div class="ap-estimate-body">
                                            <p class="text-xs font-semibold text-gray-800 dark:text-gray-200" v-text="trans.tokenEstimateAction"></p>
                                            <p class="ap-estimate-scope text-gray-600 dark:text-gray-300" v-text="estimateScope(msg.token_estimate)"></p>
                                            <div class="ap-estimate-total">
                                                <span class="text-gray-600 dark:text-gray-300" v-text="trans.tokenEstimateUsage"></span>
                                                <span class="font-bold text-gray-800 dark:text-gray-200" v-text="trans.tokenEstimateTotal.replace(':tokens', formatCompact(msg.token_estimate.estimated_input_tokens + msg.token_estimate.max_output_tokens))"></span>
                                            </div>
                                            <details class="ap-estimate-details">
                                                <summary v-text="trans.tokenEstimateDetails"></summary>
                                                <ul class="text-gray-600 dark:text-gray-300">
                                                    <li v-text="trans.tokenEstimateBreakdown.replace(':input', formatCompact(msg.token_estimate.estimated_input_tokens)).replace(':output', formatCompact(msg.token_estimate.max_output_tokens))"></li>
                                                    <li v-text="(msg.token_estimate.sampled_estimate ? trans.tokenEstimateSampled : trans.tokenEstimateMeasured).replace(':sampled', formatTokenCount(msg.token_estimate.sampled)).replace(':count', formatTokenCount(msg.token_estimate.products))"></li>
                                                    <li v-text="trans.tokenEstimateNoCost"></li>
                                                </ul>
                                            </details>
                                            <div v-if="estimateNeedsDecision(msg, idx)" class="ap-confirm-row">
                                                <button type="button" @click="confirmAction('yes', idx)" :disabled="isLoading" class="ap-confirm-primary">
                                                    <span class="icon-done ap-estimate-glyph" aria-hidden="true"></span>
                                                    <span v-text="trans.tokenEstimateConfirm"></span>
                                                </button>
                                                <button type="button" @click="confirmAction('no', idx)" :disabled="isLoading" class="ap-confirm-secondary text-gray-600 dark:text-gray-300 border-gray-300 dark:border-gray-600 hover:bg-gray-50 dark:hover:bg-cherry-800">
                                                    <span v-text="trans.tokenEstimateCancel"></span>
                                                </button>
                                            </div>
                                            <p v-else-if="msg._confirmed" class="ap-estimate-decision" :class="estimateDecision(msg, idx) === 'cancelled' ? 'text-gray-500 dark:text-gray-400' : 'text-success'" role="status">
                                                <span v-if="estimateDecision(msg, idx) !== 'cancelled'" class="icon-done ap-estimate-glyph" aria-hidden="true"></span>
                                                <span v-text="estimateDecision(msg, idx) === 'cancelled' ? trans.tokenEstimateCancelled : trans.tokenEstimateConfirmed.replace(':count', formatTokenCount(msg.token_estimate.products))"></span>
                                            </p>
                                        </div>
                                    </div>

                                    <div v-if="msg.proposals && msg.proposals.length" class="ap-estimate ap-proposal" role="group" :aria-label="trans.proposalTitle">
                                        <div class="ap-estimate-head">
                                            <span class="icon-information ap-estimate-icon" aria-hidden="true"></span>
                                            <p class="ap-estimate-title" v-text="pendingProposals(msg).length ? trans.proposalTitle : trans.proposalReviewed"></p>
                                        </div>
                                        <div class="ap-estimate-body">
                                            <p v-if="pendingProposals(msg).length" class="ap-estimate-scope text-gray-600 dark:text-gray-300" v-text="trans.proposalHint"></p>
                                            <ul class="ap-proposal-list">
                                                <li v-for="proposal in msg.proposals" :key="proposal.id" class="ap-proposal-item border-gray-200 dark:border-gray-700">
                                                    <div class="ap-proposal-row">
                                                        <span class="ap-proposal-label">
                                                            <span class="text-xs font-semibold text-gray-800 dark:text-gray-200" v-text="proposal.label"></span>
                                                            <span v-if="proposalSubject(proposal)" class="ap-proposal-subject text-gray-500 dark:text-gray-400" v-text="proposalSubject(proposal)"></span>
                                                        </span>
                                                        <span v-if="proposal.status && proposal.status !== 'pending'" class="ap-proposal-status" :class="proposalStatusClass(proposal)" role="status" v-text="proposalStatusLabel(proposal)"></span>
                                                    </div>
                                                    <details v-if="proposalRows(proposal).length" class="ap-estimate-details">
                                                        <summary v-text="trans.proposalDetails"></summary>
                                                        <dl class="ap-proposal-args text-gray-600 dark:text-gray-300">
                                                            <template v-for="(row, rowIndex) in proposalRows(proposal)" :key="rowIndex">
                                                                <dt class="font-semibold" v-text="row.key"></dt>
                                                                <dd v-text="row.value"></dd>
                                                            </template>
                                                        </dl>
                                                    </details>
                                                    <p v-if="proposal.message" class="ap-proposal-message" :class="['applied', 'rejected'].includes(proposal.status) ? 'text-gray-600 dark:text-gray-300' : 'text-danger'" v-text="proposal.message"></p>
                                                    <div v-if="proposalPending(proposal)" class="ap-confirm-row">
                                                        <button type="button" @click="approveProposal(msg, proposal)" :disabled="proposal._busy" class="ap-confirm-primary" v-text="proposal._busy ? trans.proposalApplying : trans.proposalApprove"></button>
                                                        <button type="button" @click="decideProposal(msg, proposal, 'reject')" :disabled="proposal._busy" class="ap-confirm-secondary text-gray-600 dark:text-gray-300 border-gray-300 dark:border-gray-600 hover:bg-gray-50 dark:hover:bg-cherry-800">
                                                            <span v-text="trans.proposalReject"></span>
                                                        </button>
                                                    </div>
                                                </li>
                                            </ul>
                                            <div v-if="pendingProposals(msg).length > 1" class="ap-confirm-row">
                                                <button type="button" @click="approveAllProposals(msg)" :disabled="pendingProposals(msg).some(p => p._busy)" class="ap-confirm-primary" v-text="trans.proposalApproveAll.replace(':count', pendingProposals(msg).length)"></button>
                                            </div>
                                        </div>
                                    </div>

                                    <div v-if="needsConfirmation(msg, idx)" class="ap-confirm-row">
                                        <button @click="confirmAction('yes', idx)" :disabled="isLoading" class="inline-flex items-center gap-1.5 text-xs font-semibold text-white px-4 py-2 rounded-lg transition-all hover:shadow-md" style="background:linear-gradient(135deg,rgb(var(--c-primary-600)),rgb(var(--c-primary-500)));">
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                                            <span v-text="trans.yesProceed"></span>
                                        </button>
                                        <button @click="confirmAction('no', idx)" :disabled="isLoading" class="inline-flex items-center gap-1.5 text-xs font-semibold text-gray-600 dark:text-gray-300 px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 hover:bg-gray-50 dark:hover:bg-cherry-800 transition-all">
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                                            <span v-text="trans.no"></span>
                                        </button>
                                    </div>

                                    <div v-if="msg._confirmRetry" class="ap-retry-confirm" role="alert">
                                        <p class="text-xs text-gray-600 dark:text-gray-300" v-text="trans.retryWroteData"></p>
                                        <div class="ap-confirm-row">
                                            <button type="button" @click="retryFrom(idx)" :disabled="isLoading" class="ap-confirm-primary" v-text="trans.retryAnyway"></button>
                                            <button type="button" @click="cancelRetry(idx)" class="ap-confirm-secondary text-gray-600 dark:text-gray-300 border-gray-300 dark:border-gray-600 hover:bg-gray-50 dark:hover:bg-cherry-800" v-text="trans.cancel"></button>
                                        </div>
                                    </div>

                                    <div v-if="!msg.isStreaming && !msg.isRedirect && !msg.token_estimate" class="flex items-center gap-0.5 ap-msg-actions" style="margin-top:2px;">
                                        <button @click="requestRetry(idx)" :title="trans.retry" :aria-label="trans.retry" class="ap-action-btn">
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg>
                                        </button>
                                        <button @click="copyMessage(idx)" :title="msg._copied ? trans.copied : trans.copy" :aria-label="msg._copied ? trans.copied : trans.copy" class="ap-action-btn">
                                            <svg v-if="!msg._copied" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                                            <svg v-else width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="rgb(var(--c-success))" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                                        </button>
                                        <button @click="rateMessage(idx, 'helpful')" :title="trans.helpful" :aria-label="trans.helpful" class="ap-action-btn" :class="{ 'ap-action-active': msg._rating === 'helpful' }">
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 9V5a3 3 0 0 0-3-3l-4 9v11h11.28a2 2 0 0 0 2-1.7l1.38-9a2 2 0 0 0-2-2.3zM7 22H4a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2h3"/></svg>
                                        </button>
                                        <button @click="rateMessage(idx, 'not_helpful')" :title="trans.notHelpful" :aria-label="trans.notHelpful" class="ap-action-btn" :class="{ 'ap-action-active': msg._rating === 'not_helpful' }">
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 15v4a3 3 0 0 0 3 3l4-9V2H5.72a2 2 0 0 0-2 1.7l-1.38 9a2 2 0 0 0 2 2.3zm7-13h2.67A2.31 2.31 0 0 1 22 4v7a2.31 2.31 0 0 1-2.33 2H17"/></svg>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </template>

                    </div>

                    <div v-if="isLoading" class="ap-live-status" aria-live="polite" role="status">
                        <span class="ap-live-status-dot"></span>
                        <span v-text="streamingStatus || trans.processing"></span>
                    </div>

                    {{-- Pending files --}}
                    <div v-if="pendingFiles.length > 0" class="ap-pending-files">
                        <div v-for="(f, idx) in pendingFiles" :key="idx" class="ap-pending-chip" :title="f.name">
                            <button
                                @click="removeFile(idx)"
                                class="ap-pending-chip-remove"
                                :title="trans.removeAttachment"
                                :aria-label="trans.removeAttachment + ': ' + f.name"
                                type="button"
                            >
                                <svg width="10" height="10" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M6 18L18 6M6 6l12 12"/></svg>
                            </button>
                            <img
                                v-if="f.type === 'image'"
                                :src="f.preview"
                                class="ap-pending-chip-thumb"
                                alt=""
                            />
                            <svg
                                v-else
                                class="ap-pending-chip-icon"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2"
                                viewBox="0 0 24 24"
                            ><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                            <span class="ap-pending-chip-name" v-text="f.name"></span>
                        </div>
                    </div>

                    {{-- Input — always-visible bordered box --}}
                    @foreach($extensionRegistry->composers() as $composer)
                    <{{ $composer['component'] }} :value="extensionContext['{{ $composer['key'] }}'] || {}" :conversation-id="activeSessionId" :draft="inputText" :cursor="composerCursor" :disabled="isLoading" :ref="el => composerRefs['{{ $composer['key'] }}'] = el" @replace-draft="replaceComposerDraft" @change="extensionContext['{{ $composer['key'] }}'] = $event"></{{ $composer['component'] }}>
                    @endforeach

                    <div class="ap-input-wrap">

                        {{-- Outer bordered container --}}
                        <div class="ap-input-box">

                            {{-- Textarea --}}
                            <div class="ap-composer-editor">
                            <div v-if="composerHasReferences" ref="composerHighlight" class="ap-composer-highlight" aria-hidden="true"><template v-for="(part, i) in composerSegments" :key="i"><span :class="{'ap-composer-reference': part.reference}" v-text="part.text"></span></template></div>

                            <textarea
                                ref="textInput"
                                v-model="inputText"
                                rows="3"
                                class="ap-input-textarea"
                                :placeholder="inputPlaceholder"
                                :disabled="isLoading"
                                @input="composerInput"
                                @click="composerSelection" @keyup="composerSelection" @select="composerSelection"
                                @scroll="syncComposerScroll"
                                :class="{'ap-composer-referenced': composerHasReferences}"
                                @keydown="onComposerKey"
                            ></textarea>
                            </div>

                            {{-- Toolbar row: Attach + Platform/Model + Send --}}
                            <div class="ap-input-toolbar">

                                {{-- Left: attach + platform + model --}}
                                <div style="display:flex;align-items:center;gap:4px;flex:1;min-width:0;">
                                    <label
                                        :title="fileInputTitle"
                                        :aria-label="fileInputTitle"
                                        role="button"
                                        tabindex="0"
                                        @keydown.enter.prevent="$refs.fileInput.click()"
                                        @keydown.space.prevent="$refs.fileInput.click()"
                                        class="ap-input-chip">
                                        <svg v-if="activeCapability && activeCapability.acceptsSpreadsheet" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="12" y1="18" x2="12" y2="12"/><line x1="9" y1="15" x2="15" y2="15"/></svg>
                                        <svg v-else width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/></svg>
                                        <input type="file" ref="fileInput" class="hidden" :accept="fileAccept" multiple @change="onFileSelect"/>
                                    </label>

                                    <template v-if="platforms.length > 0">
                                        <select
                                            v-model="selectedPlatformId"
                                            @change="onPlatformChange"
                                            class="ap-input-select"
                                            :class="{'ap-platform-single-model': hideSingleModelSelector}"
                                            :title="trans.selectPlatform"
                                            :aria-label="trans.selectPlatform"
                                        >
                                            <option v-for="p in platforms" :key="p.id" :value="p.id" v-text="p.label"></option>
                                        </select>
                                        <select
                                            v-if="!hideSingleModelSelector"
                                            v-model="selectedModel"
                                            class="ap-input-select"
                                            :title="trans.selectModel"
                                            :aria-label="trans.selectModel"
                                        >
                                            <option v-for="m in availableModels" :key="m" :value="m" v-text="m"></option>
                                        </select>
                                    </template>
                                </div>

                                {{-- Right: Send button --}}
                                <button
                                    v-if="canStop"
                                    type="button"
                                    @click="stopGeneration"
                                    :disabled="stopRequested"
                                    class="ap-send-btn"
                                    :title="trans.stop"
                                    :aria-label="trans.stop"
                                >
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="white" aria-hidden="true"><rect x="5" y="5" width="14" height="14" rx="2"/></svg>
                                </button>
                                <button
                                    v-else
                                    @click="send"
                                    :disabled="isLoading || (!inputText.trim() && pendingFiles.length === 0)"
                                    class="ap-send-btn"
                                    :title="isLoading ? trans.sending : trans.send"
                                    :aria-label="isLoading ? trans.sending : trans.send"
                                >
                                    <svg v-if="!isLoading" width="14" height="14" fill="none" stroke="white" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2" fill="white" stroke="none"/></svg>
                                    <svg v-else class="animate-spin" width="14" height="14" fill="none" viewBox="0 0 24 24"><circle style="opacity:.3" cx="12" cy="12" r="10" stroke="white" stroke-width="4"/><path style="opacity:.8" fill="white" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"/></svg>
                                </button>
                            </div>
                        </div>

                        <p class="ap-input-footnote">@lang('ai-agent::app.widget.enter-to-send') &middot; @lang('ai-agent::app.widget.shift-enter-newline') &middot; @lang('ai-agent::app.widget.disclaimer')</p>
                    </div>
                </div>
            </div>
        </transition>

        {{-- ── Trigger Button ──────────────────────────────── --}}
        <button
            v-show="!isOpen"
            @click="toggle"
            class="ap-fab"
            :title="trans.openPanel"
            :aria-label="trans.openPanel"
            :aria-expanded="isOpen ? 'true' : 'false'"
            aria-controls="agenting-pim-panel"
        >
            <svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2L15.09 8.26L22 9.27L17 14.14L18.18 21.02L12 17.77L5.82 21.02L7 14.14L2 9.27L8.91 8.26L12 2Z"/></svg>
        </button>
        </teleport>
    </div>
</script>

<style>
.ap-composer-editor {
    position: relative;
}

.ap-composer-highlight {
    position: absolute;
    inset: 0;
    pointer-events: none;
    white-space: pre-wrap;
    overflow-wrap: break-word;
    overflow: hidden;
    font-family: inherit;
    font-size: 13px;
    line-height: 1.55;
    padding: 12px 14px 6px;
    color: inherit;
    border: 0;
}

.ap-composer-reference {
    color: rgb(var(--c-info));
}

.ap-composer-referenced {
    color: transparent !important;
    caret-color: rgb(var(--c-primary-600));
}

.ap-platform-single-model {
    max-width: calc(100% - 34px);
}

:root { --ap-panel-size: 420px; --ap-panel-width: 0px; }

/* Docked width: the panel pushes the app aside instead of covering it. Zero on
   tablet/mobile, where the panel becomes a full-screen overlay instead. */
body.ap-panel-open { --ap-panel-width: var(--ap-panel-size); }

#app {
    margin-right: var(--ap-panel-width);
    transition: margin-right 0.25s ease;
}

/* Restoring a docked panel on page load must not animate. */
body.ap-no-anim #app { transition: none; }

/* `position: fixed` resolves against the viewport, so drawers, modals, flash
   messages and the save bar would ignore the docked width and paint over the
   panel. Paint containment makes #app their containing block, so they stay
   inside the shrunk area. #app never scrolls (body is `overflow-hidden`), so
   fixed children keep behaving as fixed. */
body.ap-panel-open #app { contain: paint; }

@media (max-width: 1024px) {
    body.ap-panel-open { --ap-panel-width: 0px; }

    body.ap-panel-open #app { contain: none; }
}

/* Panel base — desktop (>1024px): docked sidebar */
.ap-panel {
    position: fixed; top: 0; right: 0; height: 100vh;
    display: flex; flex-direction: column;
    background: #fff; border-left: 1px solid #e5e7eb;
    width: var(--ap-panel-size); max-width: 100vw; z-index: 10000;
}
.dark .ap-panel {
    background: #1f1b2d;
    border-left-color: #453c5f;
}

/* Backdrop — hidden on desktop */
.ap-backdrop { display: none; }

/* Panel header (gradient stays identical in both themes) */
.ap-header {
    background: linear-gradient(135deg, rgb(var(--c-primary-700)) 0%, rgb(var(--c-primary-600)) 50%, rgb(var(--c-primary-500)) 100%);
    color: #fff;
}
.ap-header-title { color: #fff; font-weight: 600; font-size: 13px; line-height: 1.25; margin: 0; }
.ap-header-sub { color: rgba(255, 255, 255, 0.55); font-size: 10px; line-height: 1.25; margin: 0; }
.ap-header-btn {
    color: rgba(255, 255, 255, 0.65); background: transparent; border: none; cursor: pointer;
    display: flex; align-items: center; padding: 5px; border-radius: 6px;
    text-decoration: none; transition: background 0.15s;
}
.ap-header-btn:hover, .ap-header-btn:focus-visible { background: rgba(255, 255, 255, 0.15); }

/* Floating trigger button */
.ap-fab {
    position: fixed; bottom: 24px; right: 24px; z-index: 10002;
    width: 52px; height: 52px; border-radius: 50%;
    background: linear-gradient(135deg, rgb(var(--c-primary-600)), rgb(var(--c-primary-500)));
    color: #fff; display: flex; align-items: center; justify-content: center;
    box-shadow: 0 4px 15px rgb(var(--c-primary-600) / 0.4);
    border: none; cursor: pointer; transition: transform 0.2s, box-shadow 0.2s;
}
.ap-fab:hover, .ap-fab:focus-visible {
    transform: scale(1.1);
    box-shadow: 0 6px 20px rgb(var(--c-primary-600) / 0.5);
}

/* Lift the FAB above the sticky unsaved-changes save bar (bottom-0, ~60px tall)
   so it never overlaps the Save button. Body class set by v-unsaved-changes. */
body.unsaved-bar-open .ap-fab { bottom: 84px; }
body.datagrid-bar-open .ap-fab { bottom: 88px; }

body.overlay-open .ap-fab { display: none; }

/* Tablet & mobile: full-screen overlay above navbar */
@media (max-width: 1024px) {
    .ap-panel {
        width: 100vw;
        border-left: none;
        z-index: 10002;
    }

    .ap-backdrop {
        display: block;
        position: fixed; inset: 0;
        background: rgba(0, 0, 0, 0.5);
        z-index: 10001;
    }
}

/* Backdrop fade */
.ap-fade-enter-active, .ap-fade-leave-active { transition: opacity 0.2s ease; }
.ap-fade-enter-from, .ap-fade-leave-to { opacity: 0; }

/* Panel slide */
.ap-slide-enter-active, .ap-slide-leave-active { transition: transform 0.25s cubic-bezier(0.4, 0, 0.2, 1); }
.ap-slide-enter-from, .ap-slide-leave-to { transform: translateX(100%); }

/* AI response text styling */
.ap-ai-response { word-break: break-word; }
.ap-ai-response .ap-ai-img { display: block; max-width: 100%; height: auto; margin: 6px 0; border-radius: 8px; border: 1px solid rgb(var(--c-primary-100)); }
.dark .ap-ai-response .ap-ai-img { border-color: rgb(var(--c-primary-500) / 0.25); }
.ap-ai-response .ap-ai-img-missing { font-size: 0.85em; font-style: italic; color: rgb(var(--c-primary-400)); }
.ap-ai-response strong { color: rgb(var(--c-primary-800)); font-weight: 700; }
.dark .ap-ai-response strong { color: rgb(var(--c-primary-300)); }
.ap-ai-response code { background: rgb(var(--c-primary-100)); color: rgb(var(--c-primary-700)); padding: 2px 6px; border-radius: 4px; font-size: 0.8em; font-weight: 500; }
.dark .ap-ai-response code { background: rgb(var(--c-primary-500) / 0.15); color: rgb(var(--c-primary-400)); }
.ap-ai-response a { color: rgb(var(--c-primary-600)); text-decoration: underline; text-underline-offset: 2px; }
.ap-ai-response a:hover { color: rgb(var(--c-primary-700)); text-decoration: none; }

/* Bullet and numbered list spacing */
.ap-ai-response p { margin-bottom: 2px; }
.ap-ai-response br + br { display: block; content: ''; margin-top: 6px; }

/* Message action buttons */
.ap-action-btn {
    display: inline-flex; align-items: center; justify-content: center;
    width: 28px; height: 28px; border-radius: 6px; border: none;
    background: transparent; color: #9ca3af; cursor: pointer;
    transition: background 0.15s, color 0.15s;
}
.ap-action-btn:hover { background: #f3f4f6; color: #6b7280; }
.dark .ap-action-btn:hover { background: rgba(255,255,255,0.08); color: #d1d5db; }
.ap-action-btn.ap-action-active { color: rgb(var(--c-primary-600)); }
.dark .ap-action-btn.ap-action-active { color: rgb(var(--c-primary-400)); }
.ap-msg-actions { opacity: 0.4; transition: opacity 0.2s; }
.ap-msg-actions:hover { opacity: 1; }

.ap-estimate { margin-top: 4px; border: 1px solid rgb(var(--c-info) / 0.35); border-radius: 12px; background: rgb(var(--c-info) / 0.06); overflow: hidden; }
.dark .ap-estimate { border-color: rgb(var(--c-info) / 0.4); background: rgb(var(--c-info) / 0.1); }
.ap-estimate-head { display: flex; align-items: center; gap: 8px; padding: 10px 14px 0; color: rgb(var(--c-info)); }
.ap-estimate-icon { flex-shrink: 0; font-size: 16px; }
.ap-estimate-glyph { font-size: 14px; }
html.dark .ap-estimate [class^="icon-"], html.dark .ap-estimate [class*=" icon-"] { color: inherit; }
.ap-estimate-title { font-size: 12px; font-weight: 700; color: rgb(var(--c-info)); }
.ap-estimate-body { padding: 6px 14px 12px 38px; display: flex; flex-direction: column; gap: 4px; }
.ap-estimate-scope { font-size: 11px; }
.ap-estimate-total { display: flex; justify-content: space-between; gap: 12px; margin-top: 6px; font-size: 12px; }
.ap-estimate-details { font-size: 11px; }
.ap-estimate-details summary { cursor: pointer; width: fit-content; color: rgb(var(--c-info)); font-weight: 600; }
.ap-estimate-details ul { margin: 4px 0 0; padding-left: 14px; list-style: disc; display: flex; flex-direction: column; gap: 2px; }
.ap-estimate-decision { display: inline-flex; align-items: center; gap: 6px; margin-top: 8px; font-size: 12px; font-weight: 600; }
.ap-confirm-row { display: flex; flex-wrap: wrap; gap: 8px; margin: 12px 0 8px; }
.ap-proposal-list { display: flex; flex-direction: column; gap: 8px; margin: 6px 0 0; padding: 0; list-style: none; }
.ap-proposal-item { display: flex; flex-direction: column; gap: 4px; padding-top: 8px; border-top-width: 1px; border-top-style: solid; }
.ap-proposal-item:first-child { padding-top: 0; border-top-width: 0; }
.ap-proposal-item .ap-confirm-row { margin: 4px 0 0; }
.ap-proposal-row { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
.ap-proposal-status { font-size: 11px; font-weight: 600; white-space: nowrap; }
.ap-proposal-label { display: flex; align-items: baseline; gap: 6px; min-width: 0; }
.ap-proposal-subject { font-size: 11px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.ap-proposal-args { display: grid; grid-template-columns: max-content 1fr; gap: 2px 8px; margin: 4px 0 0; font-size: 11px; }
.ap-proposal-args dd { margin: 0; white-space: pre-wrap; overflow-wrap: anywhere; max-height: 160px; overflow: auto; }
.ap-proposal-message { font-size: 11px; }
.ap-retry-confirm { margin-top: 6px; }
.ap-starters { display: flex; flex-direction: column; gap: 6px; width: 100%; max-width: 300px; margin-top: 16px; }
.ap-starter { padding: 8px 12px; border-width: 1px; border-style: solid; border-radius: 10px; font-size: 12px; line-height: 1.4; text-align: start; background: transparent; cursor: pointer; transition: background 0.15s; }
.ap-retry-confirm .ap-confirm-row { margin: 6px 0 0; }
.ap-estimate .ap-confirm-row { flex-wrap: nowrap; margin-bottom: 0; }
.ap-confirm-primary { display: inline-flex; align-items: center; white-space: nowrap; gap: 6px; padding: 8px 16px; border: none; border-radius: 8px; font-size: 12px; font-weight: 600; color: rgb(var(--c-primary-50)); background: rgb(var(--c-primary-600)); cursor: pointer; transition: background 0.15s; }
.ap-confirm-primary:hover { background: rgb(var(--c-primary-700)); }
.ap-confirm-primary:disabled, .ap-confirm-secondary:disabled { opacity: 0.6; cursor: not-allowed; }
.ap-confirm-secondary { display: inline-flex; align-items: center; white-space: nowrap; padding: 8px 16px; border-width: 1px; border-style: solid; border-radius: 8px; font-size: 12px; font-weight: 600; background: transparent; cursor: pointer; transition: background 0.15s; }

.ap-context-banner {
    display:flex; align-items:center; gap:8px; padding:6px 16px;
    background:rgb(var(--c-primary-50)); border-bottom:1px solid #e9d5ff; flex-shrink:0;
}
.dark .ap-context-banner { background:#2b223d; border-bottom-color:#5b4a80; }
.ap-context-icon { flex-shrink:0; color:rgb(var(--c-primary-600)); }
.dark .ap-context-icon { color:rgb(var(--c-primary-300)); }
.ap-context-text {
    font-size:11px; color:rgb(var(--c-primary-800)); font-weight:500; flex:1;
    overflow:hidden; text-overflow:ellipsis; white-space:nowrap;
}
.dark .ap-context-text { color:rgb(var(--c-primary-200)); }
.ap-context-close {
    color:rgb(var(--c-primary-500)); background:none; border:none; cursor:pointer; padding:0;
    display:flex; align-items:center;
}
.dark .ap-context-close { color:rgb(var(--c-primary-300)); }

.ap-tab-bar {
    display:flex; border-bottom:1px solid #e5e7eb; background:#f9fafb; flex-shrink:0;
}
.dark .ap-tab-bar { background:#241f35; border-bottom-color:#453c5f; }
.ap-tab-btn {
    flex:1; padding:8px 12px; font-size:11px; cursor:pointer; border:none;
    display:flex; align-items:center; justify-content:center; gap:4px;
    transition:all 0.15s; color:#6b7280; background:transparent;
}
.dark .ap-tab-btn { color:#b9b4cb; }
.ap-tab-btn.ap-tab-active {
    border-bottom:2px solid rgb(var(--c-primary-600)); color:rgb(var(--c-primary-600)); font-weight:600; background:#fff;
}
.dark .ap-tab-btn.ap-tab-active { background:#1f1b2d; color:rgb(var(--c-primary-300)); border-bottom-color:rgb(var(--c-primary-400)); }

.ap-search-icon { position:absolute; left:10px; top:50%; transform:translateY(-50%); color:#9ca3af; }
.dark .ap-search-icon { color:#9f97b8; }
.ap-search-input {
    width:100%; padding:7px 10px 7px 32px; font-size:12px;
    border:1px solid #e5e7eb; border-radius:8px; outline:none;
    background:#f9fafb; color:#374151; box-sizing:border-box;
}
.dark .ap-search-input { background:#241f35; border-color:#453c5f; color:#e5e7eb; }
.ap-search-input:focus { border-color:rgb(var(--c-primary-600)); }
.dark .ap-search-input:focus { border-color:rgb(var(--c-primary-400)); }

.ap-session-new-wrap { padding:12px 16px; border-bottom:1px solid #e5e7eb; flex-shrink:0; }
.dark .ap-session-new-wrap { border-bottom-color:#453c5f; }
.ap-session-new-btn {
    width:100%; display:flex; align-items:center; justify-content:center; gap:6px;
    padding:8px; font-size:12px; font-weight:600; color:rgb(var(--c-primary-600));
    background:rgb(var(--c-primary-50)); border:1.5px dashed rgb(var(--c-primary-300)); border-radius:8px;
    cursor:pointer; transition:all 0.15s;
}
.ap-session-new-btn:hover { background:rgb(var(--c-primary-100)); }
.dark .ap-session-new-btn { background:#2b223d; border-color:#6d5c94; color:rgb(var(--c-primary-300)); }
.dark .ap-session-new-btn:hover { background:#34284b; }

.ap-session-card {
    display:flex; align-items:center; gap:10px; padding:10px 12px; margin-bottom:6px;
    border-radius:8px; border:1px solid #e5e7eb; cursor:pointer; transition:all 0.15s;
    background:#fff;
}
.dark .ap-session-card { background:#1f1b2d; border-color:#453c5f; }
.ap-session-card:hover:not(.ap-session-card-active) { background:#fafafa; }
.dark .ap-session-card:hover:not(.ap-session-card-active) { background:#2a233c; }
.ap-session-card-active { background:rgb(var(--c-primary-50)); border-color:rgb(var(--c-primary-300)); }
.dark .ap-session-card-active { background:#2b223d; border-color:#8b7bb8; }
.ap-session-icon {
    width:32px; height:32px; border-radius:8px; display:flex; align-items:center;
    justify-content:center; flex-shrink:0;
    background:#f3f4f6; color:#9ca3af;
}
.dark .ap-session-icon { background:#3b3252; color:#b9b4cb; }
.ap-session-icon.ap-session-icon-active { background:rgb(var(--c-primary-600)); color:#fff; }
.ap-empty-icon { margin:0 auto 12px; color:#d1d5db; }
.dark .ap-empty-icon { color:#5b4a80; }
.ap-empty-text { font-size:12px; color:#9ca3af; }
.dark .ap-empty-text { color:#9f97b8; }
.ap-session-title {
    font-size:12px; font-weight:600; color:#374151; margin:0;
    overflow:hidden; text-overflow:ellipsis; white-space:nowrap;
}
.dark .ap-session-title { color:#f3f4f6; }
.ap-session-meta { font-size:10px; color:#9ca3af; margin:2px 0 0; }
.dark .ap-session-meta { color:#b9b4cb; }
.ap-session-delete {
    padding:4px; color:#9ca3af; background:none; border:none; cursor:pointer;
    border-radius:4px; display:flex; align-items:center;
}

.ap-chat-subheader {
    display:flex; align-items:center; justify-content:space-between; padding:6px 16px;
    background:#f9fafb; border-bottom:1px solid #e5e7eb; flex-shrink:0;
}
.dark .ap-chat-subheader { background:#241f35; border-bottom-color:#453c5f; }
.ap-chat-meta { font-size:10px; color:#9ca3af; font-weight:500; }
.dark .ap-chat-meta { color:#b9b4cb; }
.ap-clear-chat-btn {
    display:flex; align-items:center; gap:4px; font-size:10px; color:rgb(var(--c-danger));
    padding:3px 8px; border-radius:6px; border:1px solid #fecaca;
    background:#fff5f5; cursor:pointer; transition:all 0.15s;
}
.dark .ap-clear-chat-btn { background:#3b1f29; border-color:#7f4456; color:#fda4af; }
.ap-clear-chat-btn:hover { background:#ffe7e7; }
.dark .ap-clear-chat-btn:hover { background:#4a2733; }

.ap-live-status {
    display:flex; align-items:center; gap:8px; padding:7px 16px; flex-shrink:0;
    font-size:11px; font-weight:600; letter-spacing:.01em;
    color:rgb(var(--c-primary-600)); background:rgb(var(--c-primary-50));
    border-top:1px solid rgb(var(--c-primary-100));
}
.dark .ap-live-status {
    color:rgb(var(--c-primary-300)); background:rgb(var(--c-primary-900) / 0.35);
    border-top-color:rgb(var(--c-primary-800));
}
.ap-live-status-dot {
    width:6px; height:6px; border-radius:9999px; flex-shrink:0;
    background:rgb(var(--c-primary-500)); animation:ap-live-pulse 1s ease-in-out infinite;
}
@keyframes ap-live-pulse { 0%,100% { opacity:.3; transform:scale(.8); } 50% { opacity:1; transform:scale(1.2); } }

.ap-pending-files {
    display:flex; flex-wrap:wrap; gap:6px; padding:8px 16px;
    border-top:1px solid #e5e7eb; background:#f9fafb; flex-shrink:0;
}
.dark .ap-pending-files { background:#241f35; border-top-color:#453c5f; }

/* Copilot-style attachment chip: [x] [icon/thumb] filename */
.ap-pending-chip {
    display:inline-flex; align-items:center; gap:6px;
    max-width:220px; height:26px; padding:0 10px 0 4px;
    border:1px solid #d1d5db; border-radius:6px;
    background:#fff; color:#374151; font-size:12px;
    transition:border-color 0.15s, background 0.15s;
}
.ap-pending-chip:hover { border-color:#9ca3af; background:#f3f4f6; }
.dark .ap-pending-chip {
    border-color:#5b4a80; background:#1f1b2d; color:#e5e7eb;
}
.dark .ap-pending-chip:hover { border-color:#7c6ba3; background:#2a2440; }

.ap-pending-chip-remove {
    display:inline-flex; align-items:center; justify-content:center;
    width:16px; height:16px; padding:0; flex-shrink:0;
    background:transparent; border:none; border-radius:3px;
    color:#6b7280; cursor:pointer; transition:background 0.15s, color 0.15s;
}
.ap-pending-chip-remove:hover { background:#e5e7eb; color:#111827; }
.dark .ap-pending-chip-remove { color:#9ca3af; }
.dark .ap-pending-chip-remove:hover { background:#3b3252; color:#f3f4f6; }

.ap-pending-chip-thumb {
    width:16px; height:16px; flex-shrink:0;
    object-fit:cover; border-radius:3px;
    border:1px solid #e5e7eb;
}
.dark .ap-pending-chip-thumb { border-color:#453c5f; }

.ap-pending-chip-icon {
    width:14px; height:14px; flex-shrink:0;
    color:rgb(var(--c-primary-600));
}
.dark .ap-pending-chip-icon { color:rgb(var(--c-primary-400)); }

.ap-pending-chip-name {
    min-width:0; max-width:160px;
    overflow:hidden; text-overflow:ellipsis; white-space:nowrap;
    font-weight:500;
}

.ap-input-wrap {
    border-top:1px solid #e5e7eb; padding:12px; flex-shrink:0; background:#fff;
    position:relative; z-index:1;
}
.dark .ap-input-wrap { background:#1f1b2d; border-top-color:#453c5f; }
.ap-input-box {
    border:1.5px solid #d1d5db; border-radius:12px; background:#f9fafb; overflow:hidden;
    transition:border-color 0.15s;
}
.dark .ap-input-box { background:#241f35; border-color:#5b4a80; }
.ap-input-box:focus-within { border-color:rgb(var(--c-primary-600)); }
.dark .ap-input-box:focus-within { border-color:rgb(var(--c-primary-400)); }
.ap-input-textarea {
    width:100%; resize:none; font-size:13px; color:#374151; background:transparent;
    padding:12px 14px 6px; border:none; outline:none; min-height:76px;
    max-height:160px; line-height:1.55; display:block; box-sizing:border-box;
}
.dark .ap-input-textarea { color:#f3f4f6; }
.ap-input-textarea::placeholder { color:#9ca3af; }
.dark .ap-input-textarea::placeholder { color:#9f97b8; }
.ap-input-toolbar {
    display:flex; align-items:center; justify-content:space-between; padding:6px 8px;
    border-top:1px solid #f3f4f6; gap:4px;
}
.dark .ap-input-toolbar { border-top-color:#453c5f; }
.ap-input-chip {
    display:inline-flex; align-items:center; gap:4px; font-size:11px; color:#6b7280;
    padding:4px 8px; border-radius:6px; border:1px solid #e5e7eb; background:#fff;
    cursor:pointer; transition:background 0.15s; flex-shrink:0;
}
.ap-input-chip:hover { background:#f5f0ff; color:rgb(var(--c-primary-600)); border-color:rgb(var(--c-primary-300)); }
.dark .ap-input-chip { background:#1f1b2d; border-color:#5b4a80; color:#d1d5db; }
.dark .ap-input-chip:hover { background:#34284b; color:rgb(var(--c-primary-200)); border-color:#8b7bb8; }
.ap-input-select {
    font-size:10px; color:#6b7280; background:#fff; border:1px solid #e5e7eb;
    border-radius:6px; padding:3px 6px; cursor:pointer; outline:none;
    max-width:120px; min-width:0; flex-shrink:1;
}
.dark .ap-input-select { background:#1f1b2d; border-color:#5b4a80; color:#f3f4f6; }
.ap-input-select:focus { border-color:rgb(var(--c-primary-600)); }
.dark .ap-input-select:focus { border-color:rgb(var(--c-primary-400)); }
.ap-input-footnote { font-size:10px; color:#9ca3af; text-align:center; margin-top:6px; }
.dark .ap-input-footnote { color:#9f97b8; }
.ap-send-btn {
    display:inline-flex; align-items:center; justify-content:center; flex-shrink:0;
    width:32px; height:32px; border-radius:8px; border:none; cursor:pointer;
    background:linear-gradient(135deg,rgb(var(--c-primary-600)),rgb(var(--c-primary-500)));
    transition:opacity 0.2s, transform 0.1s;
}
.ap-send-btn:disabled { opacity:0.35; cursor:not-allowed; }
</style>

{{-- DOMPurify is bundled with the admin app (window.DOMPurify) — no external CDN. --}}
<script type="module">
const AGENTIC_PIM_RESULT_COMPONENTS = @json($resultRenderers->components());
const AGENTIC_PIM_RESULT_CONTEXT_CONSUMERS = @json($resultRenderers->contextConsumers());

// Mirrors Webkul\MagicAI\Support\ModelRecommender::pickTextModel().
// The chat widget must never auto-select an image-only model
// (chatgpt-image-latest, dall-e-*, sora-*, imagen-*, veo-*, …) because
// Prism::text() can't call them and the request fails with "model not
// found". Keep this list in sync with ModelRecommender::IMAGE_ONLY_PATTERNS.
const AGENTIC_PIM_IMAGE_ONLY_PATTERNS = [
    // OpenAI / Azure
    /dall-?e/i, /(^|[-_])gpt-image/i, /chatgpt-image/i, /(^|[-_])sora([-_]|$)/i,
    // Google (Gemini / Vertex)
    /imagen/i, /(^|[-_])veo([-_]|$)/i,
    // Stability / Black Forest Labs / Midjourney / Playground
    /stable-?diffusion/i, /(^|[-_])flux([-_]|$)/i, /midjourney/i, /playground-v/i,
    // Ideogram / Recraft / Kling / Luma / Pika / Runway / Hunyuan / CogVideo
    /(^|[-_])ideogram([-_]|$)/i, /(^|[-_])recraft([-_]|$)/i,
    /(^|[-_])kling([-_]|$)/i, /(^|[-_])luma([-_]|$)/i,
    /(^|[-_])pika([-_]|$)/i, /(^|[-_])runway([-_]|$)/i,
    /hunyuan-?video/i, /(^|[-_])cogvideo/i, /(^|[-_])wan-?\d/i, /animate-?diff/i,
    // Generic "image" / "video" families (catch-all)
    /(^|[-_])image([-_]|$)/i, /(^|[-_])image-?\d/i, /(^|[-_])video-?\d/i,
];
const pickTextModel = (models) => {
    if (!Array.isArray(models) || models.length === 0) return '';
    for (const m of models) {
        if (!AGENTIC_PIM_IMAGE_ONLY_PATTERNS.some(rx => rx.test(m))) return m;
    }
    return models[0];
};
const defaultModelFor = (platform) => platform?.default_model || pickTextModel(platform?.models || []);
const AGENTIC_PIM_REPLY_POLL = { intervalMs: 800, queueGraceMs: 6000, maxMs: @json($replyPollLimitMs) };
const chatRequestId = () => {
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;
    const hex = Array.from(bytes, b => b.toString(16).padStart(2, '0')).join('');
    return `${hex.slice(0,8)}-${hex.slice(8,12)}-${hex.slice(12,16)}-${hex.slice(16,20)}-${hex.slice(20)}`;
};

app.component('v-agenting-pim', {
    template: '#v-agenting-pim-template',

    data() {
        const svg = (d, opts = {}) => {
            const w = opts.w || 16, h = opts.h || 16;
            return `<svg width="${w}" height="${h}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${d}</svg>`;
        };
        const platforms = @json($aiPlatforms);
        const defaultPlatformId = {{ $defaultPlatformId ?? 'null' }};
        const initialPlatform = platforms.find(p => p.id === defaultPlatformId) || platforms[0] || null;
        const initialModels = initialPlatform ? (initialPlatform.models || []) : [];

        const trans = {
            newConversation: `@lang('ai-agent::app.widget.new-conversation')`,
            close: `@lang('ai-agent::app.widget.close')`,
            openPanel: `@lang('ai-agent::app.widget.open-panel')`,
            editing: `@lang('ai-agent::app.widget.editing')`,
            product: `@lang('ai-agent::app.widget.product')`,
            selectOperation: `@lang('ai-agent::app.widget.select-operation')`,
            searchCapabilities: `@lang('ai-agent::app.widget.search-capabilities')`,
            noMatch: `@lang('ai-agent::app.widget.no-match')`,
            generalChat: `@lang('ai-agent::app.widget.general-chat')`,
            clearChat: `@lang('ai-agent::app.widget.clear-chat')`,
            sessions: `@lang('ai-agent::app.widget.sessions')`,
            newSession: `@lang('ai-agent::app.widget.new-session')`,
            noSessions: `@lang('ai-agent::app.widget.no-sessions')`,
            sessionDefaultName: `@lang('ai-agent::app.widget.session-default-name')`,
            messages: `@lang('ai-agent::app.widget.messages')`,
            deleteSession: `@lang('ai-agent::app.widget.delete-session')`,
            renameSession: `@lang('ai-agent::app.widget.rename-session')`,
            readyFor: `@lang('ai-agent::app.widget.ready-for')`,
            catalogHelp: `@lang('ai-agent::app.widget.catalog-help')`,
            context: `@lang('ai-agent::app.widget.context')`,
            result: `@lang('ai-agent::app.widget.result')`,
            selectPlatform: `@lang('ai-agent::app.widget.select-platform')`,
            selectModel: `@lang('ai-agent::app.widget.select-model')`,
            attachCsvXlsx: `@lang('ai-agent::app.widget.attach-csv-xlsx')`,
            attachImage: `@lang('ai-agent::app.widget.attach-image')`,
            removeAttachment: `@lang('ai-agent::app.widget.remove-attachment')`,
            processing: `@lang('ai-agent::app.widget.processing')`,
            stopping: `@lang('ai-agent::app.widget.stopping')`,
            noResponse: `@lang('ai-agent::app.widget.no-response')`,
            errorGeneric: `@lang('ai-agent::app.widget.error-generic')`,
            askCatalog: `@lang('ai-agent::app.widget.ask-catalog')`,
            send: `@lang('ai-agent::app.widget.send')`,
            sending: `@lang('ai-agent::app.widget.sending')`,
            openingProduct: `@lang('ai-agent::app.widget.opening-product')`,
            retry: `@lang('ai-agent::app.widget.retry')`,
            stop: `@lang('ai-agent::app.widget.stop')`,
            stopped: `@lang('ai-agent::app.common.stopped')`,
            retryWroteData: `@lang('ai-agent::app.widget.retry-wrote-data')`,
            retryAnyway: `@lang('ai-agent::app.widget.retry-anyway')`,
            cancel: `@lang('ai-agent::app.widget.cancel')`,
            starterTitle: `@lang('ai-agent::app.widget.starters.title')`,
            starters: {
                catalog: [
                    `@lang('ai-agent::app.widget.starters.missing-descriptions')`,
                    `@lang('ai-agent::app.widget.starters.catalog-summary')`,
                    `@lang('ai-agent::app.widget.starters.no-images')`,
                    `@lang('ai-agent::app.widget.starters.quality-report')`,
                ],
                product: [
                    `@lang('ai-agent::app.widget.starters.improve-description')`,
                    `@lang('ai-agent::app.widget.starters.check-product')`,
                    `@lang('ai-agent::app.widget.starters.similar-products')`,
                    `@lang('ai-agent::app.widget.starters.suggest-categories')`,
                ],
            },
            copy: `@lang('ai-agent::app.widget.copy')`,
            copied: `@lang('ai-agent::app.widget.copied')`,
            helpful: `@lang('ai-agent::app.widget.helpful')`,
            notHelpful: `@lang('ai-agent::app.widget.not-helpful')`,
            yes: `@lang('ai-agent::app.widget.yes')`,
            no: `@lang('ai-agent::app.widget.no')`,
            none: `@lang('ai-agent::app.widget.none')`,
            yesProceed: `@lang('ai-agent::app.widget.yes-proceed')`,
            noCancel: `@lang('ai-agent::app.widget.no-cancel')`,
            proposalTitle: `@lang('ai-agent::app.widget.proposal.title')`,
            proposalHint: `@lang('ai-agent::app.widget.proposal.hint')`,
            proposalReviewed: `@lang('ai-agent::app.widget.proposal.reviewed')`,
            proposalDetails: `@lang('ai-agent::app.widget.proposal.details')`,
            proposalApprove: `@lang('ai-agent::app.widget.proposal.approve')`,
            proposalReject: `@lang('ai-agent::app.widget.proposal.reject')`,
            proposalApproveAll: `@lang('ai-agent::app.widget.proposal.approve-all')`,
            proposalApplying: `@lang('ai-agent::app.widget.proposal.applying')`,
            proposalApplied: `@lang('ai-agent::app.widget.proposal.applied')`,
            proposalRejected: `@lang('ai-agent::app.widget.proposal.rejected')`,
            proposalFailed: `@lang('ai-agent::app.widget.proposal.failed')`,
            proposalExpired: `@lang('ai-agent::app.widget.proposal.expired')`,
            tokenEstimateTitle: `@lang('ai-agent::app.widget.token-estimate.title')`,
            tokenEstimateAction: `@lang('ai-agent::app.widget.token-estimate.action')`,
            tokenEstimateProducts: `@lang('ai-agent::app.widget.token-estimate.products')`,
            tokenEstimateUsage: `@lang('ai-agent::app.widget.token-estimate.usage')`,
            tokenEstimateTotal: `@lang('ai-agent::app.widget.token-estimate.total')`,
            tokenEstimateDetails: `@lang('ai-agent::app.widget.token-estimate.details')`,
            tokenEstimateBreakdown: `@lang('ai-agent::app.widget.token-estimate.breakdown')`,
            tokenEstimateSampled: `@lang('ai-agent::app.widget.token-estimate.sampled')`,
            tokenEstimateMeasured: `@lang('ai-agent::app.widget.token-estimate.measured')`,
            tokenEstimateNoCost: `@lang('ai-agent::app.widget.token-estimate.no-cost')`,
            tokenEstimateConfirm: `@lang('ai-agent::app.widget.token-estimate.confirm')`,
            tokenEstimateCancel: `@lang('ai-agent::app.widget.token-estimate.cancel')`,
            tokenEstimateConfirmed: `@lang('ai-agent::app.widget.token-estimate.confirmed')`,
            tokenEstimateCancelled: `@lang('ai-agent::app.widget.token-estimate.cancelled')`,
            analyzingFiles: `@lang('ai-agent::app.widget.analyzing-files')`,
            thinking: `@lang('ai-agent::app.widget.thinking')`,
            refreshingPage: `@lang('ai-agent::app.widget.refreshing-page')`,
            imageUnavailable: `@lang('ai-agent::app.widget.image-unavailable')`,
            imageUnavailableAlt: `@lang('ai-agent::app.widget.image-unavailable-alt')`,
            runningTool: `@lang('ai-agent::app.widget.tool-status.running-tool')`,
            toolStatus: {
                search_products: `@lang('ai-agent::app.widget.tool-status.search-products')`,
                get_product_details: `@lang('ai-agent::app.widget.tool-status.get-product-details')`,
                create_product: `@lang('ai-agent::app.widget.tool-status.create-product')`,
                update_product: `@lang('ai-agent::app.widget.tool-status.update-product')`,
                delete_products: `@lang('ai-agent::app.widget.tool-status.delete-products')`,
                bulk_edit: `@lang('ai-agent::app.widget.tool-status.bulk-edit')`,
                export_products: `@lang('ai-agent::app.widget.tool-status.export-products')`,
                analyze_image: `@lang('ai-agent::app.widget.tool-status.analyze-image')`,
                attach_image: `@lang('ai-agent::app.widget.tool-status.attach-image')`,
                edit_image: `@lang('ai-agent::app.widget.tool-status.edit-image')`,
                generate_image: `@lang('ai-agent::app.widget.tool-status.generate-image')`,
                generate_content: `@lang('ai-agent::app.widget.tool-status.generate-content')`,
                list_categories: `@lang('ai-agent::app.widget.tool-status.list-categories')`,
                assign_categories: `@lang('ai-agent::app.widget.tool-status.assign-categories')`,
                create_category: `@lang('ai-agent::app.widget.tool-status.create-category')`,
                category_tree: `@lang('ai-agent::app.widget.tool-status.category-tree')`,
                list_attributes: `@lang('ai-agent::app.widget.tool-status.list-attributes')`,
                create_attribute: `@lang('ai-agent::app.widget.tool-status.create-attribute')`,
                find_similar_products: `@lang('ai-agent::app.widget.tool-status.find-similar-products')`,
                catalog_summary: `@lang('ai-agent::app.widget.tool-status.catalog-summary')`,
                data_quality_report: `@lang('ai-agent::app.widget.tool-status.data-quality-report')`,
                verify_product: `@lang('ai-agent::app.widget.tool-status.verify-product')`,
                remember_fact: `@lang('ai-agent::app.widget.tool-status.remember-fact')`,
                recall_memory: `@lang('ai-agent::app.widget.tool-status.recall-memory')`,
                plan_tasks: `@lang('ai-agent::app.widget.tool-status.plan-tasks')`,
                manage_users: `@lang('ai-agent::app.widget.tool-status.manage-users')`,
                manage_roles: `@lang('ai-agent::app.widget.tool-status.manage-roles')`,
                manage_channels: `@lang('ai-agent::app.widget.tool-status.manage-channels')`,
                manage_families: `@lang('ai-agent::app.widget.tool-status.manage-families')`,
                manage_attribute_options: `@lang('ai-agent::app.widget.tool-status.manage-attribute-options')`,
                rate_content: `@lang('ai-agent::app.widget.tool-status.rate-content')`,
            },
        };

        return {
            isOpen: (() => {
                try {
                    const s = JSON.parse(sessionStorage.getItem('agenting_pim_state') || 'null');
                    if (s && typeof s.isOpen === 'boolean') return s.isOpen;
                } catch (e) {}
                return @json($openByDefault);
            })(),
            activeTab: 'capabilities',
            activeCapability: null,
            messages: [],
            historyEnabled: @json((bool) config('ai-agent.history.enabled', false)),
            deletedMessageIds: {},
            inputText: '',
            composerCursor: 0,
            composerRefs: {},
            pendingFiles: [],
            isLoading: false,
            currentRequestId: null,
            streamAbort: null,
            stopRequested: false,
            streamingStatus: '',
            autoScroll: true,
            productContext: null,
            noTransition: false,
            capabilitySearch: '',
            extensionContext: {},
            // Session management
            sessions: [],
            activeSessionId: null,
            showSessions: false,
            platforms: platforms,
            defaultPlatformId: defaultPlatformId,
            selectedPlatformId: initialPlatform ? initialPlatform.id : null,
            selectedModel: defaultModelFor(initialPlatform),
            trans: trans,
            allowedImageHosts: @json($allowedImageHosts),
            appImageHost: @json($appImageHost),
            storageImagePath: @json($storageImagePath),
            asyncReplies: @json($asyncReplies),
            capabilities: [
                // Row 1: Product creation & updates
                { key: 'create_from_image', label: `@lang('ai-agent::app.widget.capabilities-list.create-from-image')`, description: `@lang('ai-agent::app.widget.capabilities-list.create-from-image-desc')`,
                  iconSvg: svg('<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/>'),
                  color: 'rgb(var(--c-primary-600))', hint: `@lang('ai-agent::app.widget.capabilities-list.create-from-image-hint')`, acceptsImages: true, acceptsSpreadsheet: false,
                  autoPrompt: `@lang('ai-agent::app.widget.capabilities-list.create-from-image-prompt')`, autoFileUpload: true },
                { key: 'update_products', label: `@lang('ai-agent::app.widget.capabilities-list.update-products')`, description: `@lang('ai-agent::app.widget.capabilities-list.update-products-desc')`,
                  iconSvg: svg('<path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>'),
                  color: 'rgb(var(--c-success))', hint: `@lang('ai-agent::app.widget.capabilities-list.update-products-hint')`, acceptsImages: false, acceptsSpreadsheet: false,
                  autoPrompt: `@lang('ai-agent::app.widget.capabilities-list.update-products-prompt')`, autoFileUpload: false },
                // Row 2: Search & explore
                { key: 'search_products', label: `@lang('ai-agent::app.widget.capabilities-list.search-products')`, description: `@lang('ai-agent::app.widget.capabilities-list.search-products-desc')`,
                  iconSvg: svg('<circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>'),
                  color: '#2563EB', hint: `@lang('ai-agent::app.widget.capabilities-list.search-products-hint')`, acceptsImages: false, acceptsSpreadsheet: false,
                  autoPrompt: `@lang('ai-agent::app.widget.capabilities-list.search-products-prompt')`, autoFileUpload: false },
                { key: 'find_similar', label: `@lang('ai-agent::app.widget.capabilities-list.find-similar')`, description: `@lang('ai-agent::app.widget.capabilities-list.find-similar-desc')`,
                  iconSvg: svg('<path d="M16 16v2a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="12" height="12" rx="2"/>'),
                  color: 'rgb(var(--c-primary-500))', hint: `@lang('ai-agent::app.widget.capabilities-list.find-similar-hint')`, acceptsImages: false, acceptsSpreadsheet: false,
                  autoPrompt: `@lang('ai-agent::app.widget.capabilities-list.find-similar-prompt')`, autoFileUpload: false },
                // Row 3: Content & AI generation
                { key: 'generate_content', label: `@lang('ai-agent::app.widget.capabilities-list.generate-content')`, description: `@lang('ai-agent::app.widget.capabilities-list.generate-content-desc')`,
                  iconSvg: svg('<path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"/>'),
                  color: '#F59E0B', hint: `@lang('ai-agent::app.widget.capabilities-list.generate-content-hint')`, acceptsImages: false, acceptsSpreadsheet: false,
                  autoPrompt: `@lang('ai-agent::app.widget.capabilities-list.generate-content-prompt')`, autoFileUpload: false },
                { key: 'generate_image', label: `@lang('ai-agent::app.widget.capabilities-list.generate-image')`, description: `@lang('ai-agent::app.widget.capabilities-list.generate-image-desc')`,
                  iconSvg: svg('<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M12 8v8"/><path d="M8 12h8"/>'),
                  color: '#EC4899', hint: `@lang('ai-agent::app.widget.capabilities-list.generate-image-hint')`, acceptsImages: false, acceptsSpreadsheet: false,
                  autoPrompt: `@lang('ai-agent::app.widget.capabilities-list.generate-image-prompt')`, autoFileUpload: false },
                // Row 4: Categories & attributes
                { key: 'assign_categories', label: `@lang('ai-agent::app.widget.capabilities-list.assign-categories')`, description: `@lang('ai-agent::app.widget.capabilities-list.assign-categories-desc')`,
                  iconSvg: svg('<path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>'),
                  color: '#6366F1', hint: `@lang('ai-agent::app.widget.capabilities-list.assign-categories-hint')`, acceptsImages: false, acceptsSpreadsheet: false,
                  autoPrompt: `@lang('ai-agent::app.widget.capabilities-list.assign-categories-prompt')`, autoFileUpload: false },
                { key: 'list_attributes', label: `@lang('ai-agent::app.widget.capabilities-list.list-attributes')`, description: `@lang('ai-agent::app.widget.capabilities-list.list-attributes-desc')`,
                  iconSvg: svg('<line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/>'),
                  color: '#14B8A6', hint: `@lang('ai-agent::app.widget.capabilities-list.list-attributes-hint')`, acceptsImages: false, acceptsSpreadsheet: false,
                  autoPrompt: `@lang('ai-agent::app.widget.capabilities-list.list-attributes-prompt')`, autoFileUpload: false },
                // Row 5: Image editing & export
                { key: 'edit_image', label: `@lang('ai-agent::app.widget.capabilities-list.edit-image')`, description: `@lang('ai-agent::app.widget.capabilities-list.edit-image-desc')`,
                  iconSvg: svg('<circle cx="12" cy="12" r="3"/><path d="M2 12C2 6.477 6.477 2 12 2s10 4.477 10 10-4.477 10-10 10S2 17.523 2 12z" stroke-dasharray="4 2"/>'),
                  color: '#D946EF', hint: `@lang('ai-agent::app.widget.capabilities-list.edit-image-hint')`, acceptsImages: false, acceptsSpreadsheet: false,
                  autoPrompt: `@lang('ai-agent::app.widget.capabilities-list.edit-image-prompt')`, autoFileUpload: false },
                { key: 'export_products', label: `@lang('ai-agent::app.widget.capabilities-list.export-products')`, description: `@lang('ai-agent::app.widget.capabilities-list.export-products-desc')`,
                  iconSvg: svg('<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>'),
                  color: '#0891B2', hint: `@lang('ai-agent::app.widget.capabilities-list.export-products-hint')`, acceptsImages: false, acceptsSpreadsheet: false,
                  autoPrompt: `@lang('ai-agent::app.widget.capabilities-list.export-products-prompt')`, autoFileUpload: false },
                // Row 6: Bulk & destructive operations
                { key: 'upload_csv', label: `@lang('ai-agent::app.widget.capabilities-list.bulk-import-csv')`, description: `@lang('ai-agent::app.widget.capabilities-list.bulk-import-csv-desc')`,
                  iconSvg: svg('<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="12" y1="18" x2="12" y2="12"/><line x1="9" y1="15" x2="15" y2="15"/>'),
                  color: '#D97706', hint: `@lang('ai-agent::app.widget.capabilities-list.bulk-import-csv-hint')`, acceptsImages: false, acceptsSpreadsheet: true,
                  autoPrompt: `@lang('ai-agent::app.widget.capabilities-list.bulk-import-csv-prompt')`, autoFileUpload: true },
                { key: 'delete_products', label: `@lang('ai-agent::app.widget.capabilities-list.delete-products')`, description: `@lang('ai-agent::app.widget.capabilities-list.delete-products-desc')`,
                  iconSvg: svg('<polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>'),
                  color: '#DC2626', hint: `@lang('ai-agent::app.widget.capabilities-list.delete-products-hint')`, acceptsImages: false, acceptsSpreadsheet: false,
                  autoPrompt: `@lang('ai-agent::app.widget.capabilities-list.delete-products-prompt')`, autoFileUpload: false },
                // Row 7: Category management
                { key: 'create_category', label: `@lang('ai-agent::app.widget.capabilities-list.create-category')`, description: `@lang('ai-agent::app.widget.capabilities-list.create-category-desc')`,
                  iconSvg: svg('<path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/><line x1="12" y1="11" x2="12" y2="17"/><line x1="9" y1="14" x2="15" y2="14"/>'),
                  color: '#6366F1', hint: `@lang('ai-agent::app.widget.capabilities-list.create-category-hint')`, acceptsImages: false, acceptsSpreadsheet: false,
                  autoPrompt: `@lang('ai-agent::app.widget.capabilities-list.create-category-prompt')`, autoFileUpload: false },
                { key: 'category_tree', label: `@lang('ai-agent::app.widget.capabilities-list.category-tree')`, description: `@lang('ai-agent::app.widget.capabilities-list.category-tree-desc')`,
                  iconSvg: svg('<path d="M6 3v12"/><circle cx="18" cy="6" r="3"/><circle cx="6" cy="18" r="3"/><path d="M18 9a9 9 0 0 1-9 9"/>'),
                  color: 'rgb(var(--c-primary-500))', hint: `@lang('ai-agent::app.widget.capabilities-list.category-tree-hint')`, acceptsImages: false, acceptsSpreadsheet: false,
                  autoPrompt: `@lang('ai-agent::app.widget.capabilities-list.category-tree-prompt')`, autoFileUpload: false },
                // Row 8: Attribute management
                { key: 'create_attribute', label: `@lang('ai-agent::app.widget.capabilities-list.create-attribute')`, description: `@lang('ai-agent::app.widget.capabilities-list.create-attribute-desc')`,
                  iconSvg: svg('<path d="M12 2L2 7l10 5 10-5-10-5z"/><path d="M2 17l10 5 10-5"/><path d="M2 12l10 5 10-5"/>'),
                  color: '#0D9488', hint: `@lang('ai-agent::app.widget.capabilities-list.create-attribute-hint')`, acceptsImages: false, acceptsSpreadsheet: false,
                  autoPrompt: `@lang('ai-agent::app.widget.capabilities-list.create-attribute-prompt')`, autoFileUpload: false },
                { key: 'manage_options', label: `@lang('ai-agent::app.widget.capabilities-list.manage-options')`, description: `@lang('ai-agent::app.widget.capabilities-list.manage-options-desc')`,
                  iconSvg: svg('<polyline points="9 11 12 14 22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>'),
                  color: '#14B8A6', hint: `@lang('ai-agent::app.widget.capabilities-list.manage-options-hint')`, acceptsImages: false, acceptsSpreadsheet: false,
                  autoPrompt: `@lang('ai-agent::app.widget.capabilities-list.manage-options-prompt')`, autoFileUpload: false },
                // Row 9: Families & bulk ops
                { key: 'manage_families', label: `@lang('ai-agent::app.widget.capabilities-list.manage-families')`, description: `@lang('ai-agent::app.widget.capabilities-list.manage-families-desc')`,
                  iconSvg: svg('<rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/>'),
                  color: 'rgb(var(--c-primary-600))', hint: `@lang('ai-agent::app.widget.capabilities-list.manage-families-hint')`, acceptsImages: false, acceptsSpreadsheet: false,
                  autoPrompt: `@lang('ai-agent::app.widget.capabilities-list.manage-families-prompt')`, autoFileUpload: false },
                { key: 'bulk_edit', label: `@lang('ai-agent::app.widget.capabilities-list.bulk-edit')`, description: `@lang('ai-agent::app.widget.capabilities-list.bulk-edit-desc')`,
                  iconSvg: svg('<path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/><line x1="4" y1="20" x2="20" y2="20"/>'),
                  color: '#EA580C', hint: `@lang('ai-agent::app.widget.capabilities-list.bulk-edit-hint')`, acceptsImages: false, acceptsSpreadsheet: false,
                  autoPrompt: `@lang('ai-agent::app.widget.capabilities-list.bulk-edit-prompt')`, autoFileUpload: false },
                // Row 10: System & admin
                { key: 'catalog_summary', label: `@lang('ai-agent::app.widget.capabilities-list.catalog-summary')`, description: `@lang('ai-agent::app.widget.capabilities-list.catalog-summary-desc')`,
                  iconSvg: svg('<path d="M21.21 15.89A10 10 0 1 1 8 2.83"/><path d="M22 12A10 10 0 0 0 12 2v10z"/>'),
                  color: 'rgb(var(--c-success))', hint: `@lang('ai-agent::app.widget.capabilities-list.catalog-summary-hint')`, acceptsImages: false, acceptsSpreadsheet: false,
                  autoPrompt: `@lang('ai-agent::app.widget.capabilities-list.catalog-summary-prompt')`, autoFileUpload: false },
                { key: 'manage_channels', label: `@lang('ai-agent::app.widget.capabilities-list.manage-channels')`, description: `@lang('ai-agent::app.widget.capabilities-list.manage-channels-desc')`,
                  iconSvg: svg('<path d="M2 20h.01"/><path d="M7 20v-4"/><path d="M12 20v-8"/><path d="M17 20V8"/><path d="M22 4v16"/>'),
                  color: '#2563EB', hint: `@lang('ai-agent::app.widget.capabilities-list.manage-channels-hint')`, acceptsImages: false, acceptsSpreadsheet: false,
                  autoPrompt: `@lang('ai-agent::app.widget.capabilities-list.manage-channels-prompt')`, autoFileUpload: false },
                // Row 11: Users & roles
                { key: 'manage_users', label: `@lang('ai-agent::app.widget.capabilities-list.manage-users')`, description: `@lang('ai-agent::app.widget.capabilities-list.manage-users-desc')`,
                  iconSvg: svg('<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>'),
                  color: '#64748B', hint: `@lang('ai-agent::app.widget.capabilities-list.manage-users-hint')`, acceptsImages: false, acceptsSpreadsheet: false,
                  autoPrompt: `@lang('ai-agent::app.widget.capabilities-list.manage-users-prompt')`, autoFileUpload: false },
                { key: 'manage_roles', label: `@lang('ai-agent::app.widget.capabilities-list.manage-roles')`, description: `@lang('ai-agent::app.widget.capabilities-list.manage-roles-desc')`,
                  iconSvg: svg('<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>'),
                  color: '#475569', hint: `@lang('ai-agent::app.widget.capabilities-list.manage-roles-hint')`, acceptsImages: false, acceptsSpreadsheet: false,
                  autoPrompt: `@lang('ai-agent::app.widget.capabilities-list.manage-roles-prompt')`, autoFileUpload: false },
                // Row 12: Free-form assistant
                { key: 'ask_anything', label: `@lang('ai-agent::app.widget.capabilities-list.ask-anything')`, description: `@lang('ai-agent::app.widget.capabilities-list.ask-anything-desc')`,
                  iconSvg: svg('<circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/>'),
                  color: '#64748B', hint: `@lang('ai-agent::app.widget.capabilities-list.ask-anything-hint')`, acceptsImages: true, acceptsSpreadsheet: true,
                  autoPrompt: `@lang('ai-agent::app.widget.capabilities-list.ask-anything-prompt')`, autoFileUpload: false },
            ],
        };
    },

    computed: {
        composerSegments() {
            const references = [...new Set(
                Object.values(this.extensionContext)
                    .flatMap(v => Array.isArray(v?.references) ? v.references : [])
                    .filter(x => typeof x === 'string' && Array.from(x).length <= 255)
            )].sort((a, b) => b.length - a.length);
            if (!references.length) return [{text: this.inputText, reference: false}];
            const escaped = references.map(x => x.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
            const pattern = new RegExp('(?<![\\p{L}\\p{N}_])(?:'+escaped.join('|')+')(?![\\p{L}\\p{N}_-])', 'gu');
            const parts = [];
            let offset = 0;
            for (const match of this.inputText.matchAll(pattern)) {
                parts.push({text: this.inputText.slice(offset, match.index), reference: false}, {text: match[0], reference: true});
                offset = match.index + match[0].length;
            }
            parts.push({text: this.inputText.slice(offset), reference: false});
            return parts;
        },
        composerHasReferences() { return this.composerSegments.some(x => x.reference); },

        filteredCapabilities() {
            if (!this.capabilitySearch.trim()) return this.capabilities;
            const q = this.capabilitySearch.toLowerCase();
            return this.capabilities.filter(c =>
                c.label.toLowerCase().includes(q) ||
                c.description.toLowerCase().includes(q) ||
                c.key.replace(/_/g, ' ').includes(q)
            );
        },
        availableModels() {
            const platform = this.platforms.find(p => p.id === this.selectedPlatformId);
            return platform ? (platform.models || []) : [];
        },
        hideSingleModelSelector() {
            const platform = this.platforms.find(p => p.id === this.selectedPlatformId);
            return platform?.hide_single_model === true && this.availableModels.length === 1;
        },
        fileAccept() {
            if (this.activeCapability?.acceptsSpreadsheet) return '.csv,.xlsx,.xls,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel';
            return 'image/jpeg,image/png,image/webp,image/gif';
        },
        fileInputTitle() { return this.activeCapability?.acceptsSpreadsheet ? this.trans.attachCsvXlsx : this.trans.attachImage; },
        canStop() {
            return this.isLoading && Boolean(this.currentRequestId);
        },

        starterPrompts() {
            return this.productContext ? this.trans.starters.product : this.trans.starters.catalog;
        },

        inputPlaceholder() {
            if (this.activeCapability) return this.activeCapability.hint;
            return this.trans.askCatalog;
        },
    },

    mounted() {
        const overrides = @json($extensionRegistry->capabilities());
        this.capabilities = this.capabilities.map(c => ({...c, ...(overrides[c.key] || {})}));
        this._composeListener = (event) => {
            this.isOpen = true; this.activeTab = 'chat';
            if (typeof event.detail?.text === 'string') this.inputText = event.detail.text;
            this.$nextTick(() => this.$refs.textInput?.focus());
        };
        window.addEventListener('ai-agent:compose', this._composeListener);
        this.$nextTick(() => this.observeMessages());
        this.loadSessions();
        this.detectProductContext();
        this.restoreState();
        if (!this.activeSessionId) {
            this.activeSessionId = this.generateSessionId();
        }
        this.resumePendingReply();
        this._imgErrorHandler = (event) => this.replaceBrokenImage(event.target);
        document.addEventListener('error', this._imgErrorHandler, true);

        // The isOpen watcher only fires on change, so the initial-open state
        // (either from sessionStorage or from the config-driven default) needs
        // to run its side effects explicitly: shift #app margin, scroll to
        // the latest message, and focus the input. Skip the slide transition
        // so the panel doesn't flash in on every page load.
        if (this.isOpen) {
            this.noTransition = true;
            this.$nextTick(() => {
                this.adjustLayout(true, true);
                this.scrollBottom();
                this.$refs.textInput?.focus();
                requestAnimationFrame(() => requestAnimationFrame(() => { this.noTransition = false; }));
            });
        }
    },

    watch: {
        isOpen(val) {
            this.adjustLayout(val);
            this.saveState();

            if (val && this.activeTab === 'chat') {
                this.$nextTick(() => this.observeMessages());
                this.scrollBottom(true);
                this.$nextTick(() => this.$refs.textInput?.focus());
            }
        },
        messages: { deep: true, handler() { this.saveState(); } },
        activeTab(val) {
            this.saveState();

            if (val === 'chat' && this.isOpen) {
                this.$nextTick(() => this.observeMessages());
                this.scrollBottom(true);
            }
        },
        activeCapability: { deep: true, handler() { this.saveState(); } },
    },

    beforeUnmount() { window.removeEventListener('ai-agent:compose', this._composeListener); },
    methods: {
        composerSelection() {
            this.composerCursor = this.$refs.textInput?.selectionStart ?? this.inputText.length;
        },
        composerInput() {
            this.composerSelection();
            this.autoResize();
        },
        syncComposerScroll() {
            const input = this.$refs.textInput, layer = this.$refs.composerHighlight;
            if (input && layer) {
                layer.scrollTop = input.scrollTop;
                layer.scrollLeft = input.scrollLeft;
            }
        },
        replaceComposerDraft(change) {
            if (this.isLoading || !change || typeof change.text !== 'string') return;
            const {start, end, text} = change;
            if (!Number.isInteger(start) || !Number.isInteger(end) || start < 0 || end < start || end > this.inputText.length || text.length > 10000) return;
            this.inputText = this.inputText.slice(0, start) + text + this.inputText.slice(end);
            this.composerCursor = start + text.length;
            this.$nextTick(() => {
                const input = this.$refs.textInput;
                input?.focus();
                input?.setSelectionRange(this.composerCursor, this.composerCursor);
                this.autoResize();
            });
        },
        onComposerKey(event) {
            if (event.isComposing) return;
            for (const composer of Object.values(this.composerRefs)) {
                if (composer?.handleKey?.(event)) return;
            }
            if (event.key === 'Enter' && !event.shiftKey && !event.ctrlKey && !event.altKey && !event.metaKey) {
                event.preventDefault();
                this.send();
            }
        },
        resultComponent(descriptor) {
            return descriptor && Object.prototype.hasOwnProperty.call(AGENTIC_PIM_RESULT_COMPONENTS, descriptor.type) ? AGENTIC_PIM_RESULT_COMPONENTS[descriptor.type] : null;
        },
        detectProductContext() {
            const match = window.location.pathname.match(/\/catalog\/products\/edit\/(\d+)/);
            if (match) {
                this.productContext = { id: parseInt(match[1], 10), sku: null, name: null };
                this.$nextTick(() => {
                    const skuInput = document.querySelector('input[name="sku"]');
                    if (skuInput && skuInput.value) this.productContext.sku = skuInput.value;
                    const heading = document.querySelector('h1.text-xl') || document.querySelector('[class*="text-xl"]');
                    if (heading && heading.textContent) this.productContext.name = heading.textContent.trim().substring(0, 80);
                });
            }
        },

        handleInternalLink(e) {
            const link = e.target.closest('a[data-internal-link]');
            if (! link || e.defaultPrevented) return;
            e.preventDefault();
            this.$navigate(link.getAttribute('href'));
        },

        adjustLayout(open, instant = false) {
            const body = document.body;
            if (! body) return;

            if (instant) body.classList.add('ap-no-anim');

            body.classList.toggle('ap-panel-open', open);

            if (instant) {
                requestAnimationFrame(() => requestAnimationFrame(() => body.classList.remove('ap-no-anim')));
            }
        },
        toggle() { this.isOpen = !this.isOpen; },
        close() { this.isOpen = false; },
        newSession() {
            // Save current session before creating new one
            if (this.messages.length > 0) {
                this.saveCurrentSession();
            }
            this.activeSessionId = this.generateSessionId();
            this.messages = [];
            this.inputText = '';
            this.pendingFiles = [];
            this.activeCapability = null;
            this.activeTab = 'capabilities';
            this.saveState();
        },
        clearChat() { this.messages = []; this.inputText = ''; this.pendingFiles = []; this.saveState(); this.$nextTick(() => this.$refs.textInput?.focus()); },

        // Session management
        generateSessionId() { return 'session_' + Date.now() + '_' + Math.random().toString(36).substr(2, 6); },

        createNewSession() {
            if (this.messages.length > 0) {
                // Save locally, and to saved history when enabled; the client id keeps repeat saves idempotent
                this.saveCurrentSession();
            }
            this.activeSessionId = this.generateSessionId();
            this.messages = [];
            this.inputText = '';
            this.pendingFiles = [];
            this.activeCapability = null;
            this.activeTab = 'chat';
            this.saveState();
            this.$nextTick(() => this.$refs.textInput?.focus());
        },

        saveCurrentSession(persistToDb = true) {
            if (!this.activeSessionId || (this.messages.length === 0 && !(this.deletedMessageIds[this.activeSessionId]?.length))) return;

            const firstUserMsg = this.messages.find(m => m.role === 'user');
            const name = firstUserMsg
                ? firstUserMsg.content.substring(0, 50) + (firstUserMsg.content.length > 50 ? '…' : '')
                : this.trans.sessionDefaultName;
            const recentMessages = this.messages.filter(m => !m.isRedirect);
            for (const message of recentMessages) message.message_id ||= chatRequestId();
            const sessionMessages = recentMessages.map(m => ({
                role: m.role,
                message_id: m.message_id || null,
                request_id: m.request_id || null,
                presentation: m.presentation || null,
                extensions: m.extensions || null,
                tool_calls: m.tool_calls || null,
                tokens_used: m.tokens_used || 0,
                content: m.content || '',
                action: m.action || null,
                result: m.result || null,
                token_estimate: m.token_estimate || null,
                proposals: m.proposals ? m.proposals.map(({_busy, ...proposal}) => proposal) : null,
                mutated: m.mutated || false,
                product_url: m.product_url || null,
                download_url: m.download_url || null,
                _confirmed: m._confirmed || false,
            }));

            const existingIdx = this.sessions.findIndex(s => s.id === this.activeSessionId);
            const sessionData = {
                id: this.activeSessionId,
                name: name,
                messageCount: this.messages.filter(m => m.role === 'user').length,
                lastActive: new Date().toLocaleDateString(),
                dbId: this.sessions[existingIdx]?.dbId || null,
                messages: sessionMessages.slice(-50),
                capability: this.activeCapability?.key || null,
            };

            if (existingIdx >= 0) {
                this.sessions[existingIdx] = sessionData;
            } else {
                this.sessions.unshift(sessionData);
            }

            if (this.sessions.length > 20) {
                this.sessions = this.sessions.slice(0, 20);
            }

            this.persistSessions();
            if (this.historyEnabled && persistToDb && !this.messages.some(m => m.isStreaming)) {
                const payload = {conversation_id: String(sessionData.id), title: name,
                    deleted_message_ids: [...(this.deletedMessageIds[sessionData.id] || [])],
                    messages: sessionMessages.map(m => ({role:m.role, content:m.content, message_id:m.message_id, request_id:m.request_id, presentation:m.presentation, tool_calls:m.tool_calls, tokens_used:m.tokens_used, result:m.result, token_estimate:m.token_estimate, proposals:m.proposals, mutated:m.mutated, product_url:m.product_url, download_url:m.download_url, _confirmed:m._confirmed, action:m.action}))};
                const serialized = JSON.stringify(payload);
                this._historyFingerprints ||= {};
                if (this._historyFingerprints[sessionData.id] === serialized) return;
                this._historyFingerprints[sessionData.id] = serialized;
                this._historySave = (this._historySave || Promise.resolve()).catch(() => {}).then(() =>
                    this.saveHistoryBatches(payload)
                ).then(res => {
                    const local = this.sessions.find(s => s.id === sessionData.id);
                    if (local) local.dbId = res.data.id;
                    const savedDeletions = new Set(payload.deleted_message_ids);
                    this.deletedMessageIds[sessionData.id] = (this.deletedMessageIds[sessionData.id] || []).filter(id => !savedDeletions.has(id));
                    this.persistSessions();
                }).catch(() => { delete this._historyFingerprints[sessionData.id]; });
            }
            return this._historySave;
        },

        async saveHistoryBatches(payload) {
            let response;
            for (let offset = 0; offset < Math.max(payload.messages.length, payload.deleted_message_ids.length, 1); offset += 100) {
                response = await this.$axios.post("{{ route('ai-agent.conversations.store') }}", {...payload, messages:payload.messages.slice(offset, offset + 100), deleted_message_ids:payload.deleted_message_ids.slice(offset, offset + 100)});
            }
            return response;
        },

        historyLink(value, product = false) {
            if (typeof value !== 'string' || value.length > 8192 || /[\x00-\x20\x7f\\]/.test(value)) return null;
            try {
                const decoded = decodeURIComponent(value);
                if (/^[\/]{2}|[\x00-\x1f\x7f\\]/.test(decoded)) return null;
                if (!value.startsWith('/') && !/^https?:\/\//.test(value)) return null;
                const link = new URL(value, window.location.origin);
                if (!['http:', 'https:'].includes(link.protocol) || link.username || link.password || (product && link.origin !== window.location.origin)) return null;
                return value;
            } catch { return null; }
        },

        mergeHistory(incoming, local = [], deletedIds = []) {
            const deleted = new Set(deletedIds);
            incoming = incoming.filter(message => !deleted.has(message.message_id));
            local = local.filter(message => !deleted.has(message.message_id));
            const remaining = new Set(local);
            const merged = incoming.map(remote => {
                const cached = local.find(m => m.message_id && m.message_id === remote.message_id)
                    || local.find(m => !m.message_id && remaining.has(m) && m.role === remote.role && m.content === remote.content) || {};
                remaining.delete(cached);
                const message = {...cached, ...remote};
                for (const field of ['result', 'token_estimate', 'proposals', 'mutated', 'product_url', 'download_url', 'action']) {
                    if (remote[field] == null && cached[field] != null) message[field] = cached[field];
                }
                message._confirmed = Boolean(remote._confirmed || cached._confirmed);
                if (typeof message.tool_calls === 'string') {
                    try { message.tool_calls = JSON.parse(message.tool_calls); } catch { message.tool_calls = null; }
                }
                message.product_url = this.historyLink(message.product_url, true);
                message.download_url = this.historyLink(message.download_url);
                return message;
            });
            return [...merged, ...[...remaining].map(message => ({...message, product_url:this.historyLink(message.product_url, true), download_url:this.historyLink(message.download_url)}))];
        },

        async switchToSession(sessionId) {
            const selection = this._historySelection = (this._historySelection || 0) + 1;
            if (this.messages.length > 0 && this.activeSessionId) {
                await this.saveCurrentSession();
            }

            // Try loading from local sessions first (fast)
            let session = this.sessions.find(s => s.id === sessionId);
            if (this.historyEnabled && (session?.dbId || typeof sessionId === 'number')) {
                try {
                    const res = await this.$axios.get("{{ url(config('app.admin_url') . '/ai-agent/conversations') }}/" + (session?.dbId || sessionId));
                    if (selection !== this._historySelection) return;
                    const data = res.data;
                    const localMessages = this.activeSessionId === sessionId ? this.messages : session?.messages || [];
                    session = {
                        id: data.conversation.client_id || data.conversation.id,
                        dbId: data.conversation.id,
                        name: data.conversation.title,
                        messages: this.mergeHistory(data.messages, localMessages, [...(data.deleted_message_ids || []), ...(this.deletedMessageIds[data.conversation.client_id || sessionId] || [])]),
                        capability: session?.capability || null,
                    };
                } catch (e) { return; }
            }

            if (!session) return;

            this.activeSessionId = session.id;
            this.messages = session.messages || [];
            this.activeCapability = session.capability
                ? this.capabilities.find(c => c.key === session.capability) || null
                : null;
            this.activeTab = 'chat';
            this.saveState();
            this.$nextTick(() => { this.scrollBottom(); this.$refs.textInput?.focus(); });
        },

        confirmDeleteSession(sessionId) {
            this.$emitter.emit('open-delete-modal', {
                agree: () => this.deleteSession(sessionId),
            });
        },

        async deleteSession(sessionId) {
            const dbId = this.sessions.find(s => s.id === sessionId)?.dbId || (typeof sessionId === 'number' ? sessionId : null);
            if (this.historyEnabled && dbId) {
                try {
                    await this.$axios.delete("{{ url(config('app.admin_url') . '/ai-agent/conversations') }}/" + dbId);
                } catch (e) {
                    this.$emitter.emit('add-flash', { type: 'error', message: this.trans.errorGeneric });

                    return;
                }
            }

            this.sessions = this.sessions.filter(s => s.id !== sessionId);
            this.persistSessions();
        },

        persistSessions() {
            try {
                localStorage.setItem('agenting_pim_sessions', JSON.stringify(this.sessions));
            } catch (e) {}
        },

        loadSessions() {
            try {
                const raw = localStorage.getItem('agenting_pim_sessions');
                if (raw) {
                    const parsed = JSON.parse(raw) || [];
                    // Deduplicate by session ID
                    const seen = new Set();
                    this.sessions = parsed.filter(s => {
                        if (seen.has(s.id)) return false;
                        seen.add(s.id);
                        return true;
                    });
                }
            } catch (e) { this.sessions = []; }
            if (!this.historyEnabled) return;
            this.$axios.get("{{ route('ai-agent.conversations.index') }}").then(async res => {
                for (const item of res.data.conversations || []) {
                    const id = item.client_id || item.id;
                    const existing = this.sessions.find(s => s.id === id);
                    if (existing) existing.dbId = item.id;
                    else this.sessions.push({id, dbId:item.id, name:item.title, messageCount:'',lastActive:new Date(item.updated_at).toLocaleDateString()});
                }
                const activeId = this.activeSessionId;
                const saved = this.sessions.find(s => s.id === activeId);
                if (saved?.dbId) {
                    const response = await this.$axios.get("{{ url(config('app.admin_url') . '/ai-agent/conversations') }}/" + saved.dbId);
                    if (this.activeSessionId !== activeId || this.messages.some(m => m.isStreaming)) return;
                    this.messages = this.mergeHistory(response.data.messages, this.messages, [...(response.data.deleted_message_ids || []), ...(this.deletedMessageIds[activeId] || [])]);
                }
            }).catch(() => {});
        },
        onPlatformChange() {
            this.selectedModel = defaultModelFor(this.platforms.find(p => p.id === this.selectedPlatformId));
            this.saveState();
        },
        activateCapability(cap) {
            if (this.messages.length > 0) {
                this.createNewSession();
            }

            this.activeCapability = cap;
            if (cap.extension_event) { window.dispatchEvent(new CustomEvent(cap.extension_event)); }
            this.activeTab = 'chat';

            // Auto-populate the prompt text if the capability has one
            if (cap.autoPrompt) {
                this.inputText = cap.autoPrompt;
            }

            this.$nextTick(() => {
                // Auto-trigger file picker for capabilities that require file upload
                if (cap.autoFileUpload && this.$refs.fileInput) {
                    this.$refs.fileInput.click();
                } else {
                    this.$refs.textInput?.focus();
                }
            });
        },

        onFileSelect(e) {
            const spreadsheetExts = /\.(csv|xlsx|xls)$/i;
            const spreadsheetMimes = ['text/csv', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.ms-excel'];
            Array.from(e.target.files).forEach(file => {
                if (file.type.startsWith('image/')) {
                    const reader = new FileReader();
                    reader.onload = ev => { this.pendingFiles.push({ file, type: 'image', preview: ev.target.result, name: file.name }); };
                    reader.readAsDataURL(file);
                } else if (spreadsheetMimes.includes(file.type) || spreadsheetExts.test(file.name)) {
                    this.pendingFiles.push({ file, type: 'spreadsheet', preview: null, name: file.name });
                }
            });
            e.target.value = '';
        },
        removeFile(idx) { this.pendingFiles.splice(idx, 1); },

        focusInput() {
            this.$nextTick(() => {
                const input = this.$refs.textInput;

                if (input && !this.isLoading) {
                    input.focus();
                    const length = input.value?.length || 0;
                    input.setSelectionRange(length, length);
                }
            });
        },

        shouldAutoRefreshAfterAction(data) {
            if (!this.activeCapability) {
                return false;
            }

            const path = window.location.pathname;
            const isProductEditPage = /\/catalog\/products\/edit\/\d+/.test(path);
            const isCategoryEditPage = /\/catalog\/categories\/edit\/\d+/.test(path);

            if (!isProductEditPage && !isCategoryEditPage) {
                return false;
            }

            const mutatingCapabilities = ['assign_categories', 'update_products', 'generate_variants', 'manage_associations'];

            if (!mutatingCapabilities.includes(this.activeCapability.key)) {
                return false;
            }

            if (!data.mutated) {
                return false;
            }

            if (data.product_url || data.download_url) {
                return false;
            }

            const result = data.result || {};

            if (typeof result.status === 'string' && result.status.toLowerCase().startsWith('error')) {
                return false;
            }

            if (typeof result.updated === 'number' && result.updated < 1) {
                return false;
            }

            return true;
        },

        consumeExtensionContext(data) {
            const type = data?.presentation?.type;
            const key = type && Object.prototype.hasOwnProperty.call(AGENTIC_PIM_RESULT_CONTEXT_CONSUMERS, type) ? AGENTIC_PIM_RESULT_CONTEXT_CONSUMERS[type] : null;
            if (key) delete this.extensionContext[key];
        },

        async send(retryRequestId = null) {
            const text = this.inputText.trim();
            const files = [...this.pendingFiles];
            const selectedContext = JSON.parse(JSON.stringify(this.extensionContext));
            if (!text && files.length === 0) return;
            // Build user message for display
            const userMsg = { message_id: chatRequestId(), request_id: typeof retryRequestId === 'string' ? retryRequestId : chatRequestId(), role: 'user', extensions: selectedContext, content: text || (files.length ? '📎 ' + files.map(f => f.name).join(', ') : ''), files: files.map(f => ({ type: f.type, preview: f.preview, name: f.name })), _sourceFiles: files };
            this.messages.push(userMsg);
            this.currentRequestId = userMsg.request_id;
            this.stopRequested = false;
            this.inputText = ''; this.resetTextarea(); this.scrollBottom(true); this.isLoading = true;
            this.streamingStatus = files.length > 0 ? this.trans.analyzingFiles : this.trans.thinking;

            try {
                const fd = new FormData();
                fd.append('message', text || (files.length > 0 ? "{{ trans('ai-agent::app.common.process-attached-files') }} " + files.map(f => f.name).join(', ') : ''));
                if (this.activeCapability) fd.append('action_type', this.activeCapability.key);
                if (this.selectedPlatformId) fd.append('platform_id', this.selectedPlatformId);
                if (this.selectedModel) fd.append('model', this.selectedModel);
                files.forEach((f, i) => { if (f.type === 'image') fd.append('images[' + i + ']', f.file); else fd.append('files[' + i + ']', f.file); });
                fd.append('conversation_id', this.activeSessionId);
                fd.append('request_id', userMsg.request_id);
                fd.append('extensions', JSON.stringify(selectedContext));
                fd.append('history', JSON.stringify(this.messages.slice(0, -1).map(m => ({ role: m.role, content: m.content || '' }))));
                fd.append('context[current_page]', window.location.pathname);
                if (this.productContext) {
                    fd.append('context[product_id]', this.productContext.id);
                    if (this.productContext.sku) fd.append('context[product_sku]', this.productContext.sku);
                    if (this.productContext.name) fd.append('context[product_name]', this.productContext.name);
                }
                if (this.asyncReplies && await this.sendQueued(fd, files)) return;
                await this.streamReply(fd, files);
            } catch (err) {
                if (this.stopRequested) {
                    this.messages.push({ role: 'assistant', message_id: chatRequestId(), content: this.trans.stopped });
                    return;
                }
                if (files.length > 0 && this.pendingFiles.length === 0) this.pendingFiles = files;
                if (err.response?.data?.discard_images) this.pendingFiles = this.pendingFiles.filter(f => f.type !== 'image');
                this.messages.push({ role: 'assistant', _failed: true, content: err.response?.data?.reply || err.response?.data?.message || this.trans.errorGeneric });
            } finally {
                this.isLoading = false;
                this.currentRequestId = null;
                this.streamAbort = null;
                this.streamingStatus = '';
                this.scrollBottom(true);
                this.focusInput();
            }
        },

        stopGeneration() {
            if (!this.canStop || this.stopRequested) return;
            this.stopRequested = true;
            this.streamingStatus = this.trans.stopping;
            this.$axios.post("{{ route('ai-agent.chat.cancel') }}", { request_id: this.currentRequestId }).catch(() => {});
            this.streamAbort?.abort();
        },

        stoppedContent(text) {
            return text ? text.trimEnd() + '\n\n' + this.trans.stopped : this.trans.stopped;
        },

        /**
         * Stream the turn over SSE, falling back to the blocking JSON endpoint.
         */
        async streamReply(fd, files) {
            // Try SSE streaming first, fallback to blocking JSON endpoint
            let data = null;
            this.streamAbort = new AbortController();
            try {
                const streamRes = await fetch("{{ route('ai-agent.chat.stream') }}", {
                    method: 'POST',
                    body: fd,
                    signal: this.streamAbort.signal,
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'text/event-stream',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                });

                const ct = streamRes.headers.get('content-type') || '';

                if (streamRes.ok && ct.includes('text/event-stream')) {
                    // SSE streaming works — process the stream
                    const completed = await this.processStream(streamRes, files);
                    this.consumeExtensionContext(completed);
                    return; // processStream handles everything
                } else if (streamRes.ok && ct.includes('application/json')) {
                    data = await streamRes.json();
                } else {
                    throw new Error('stream-fallback');
                }
            } catch (streamErr) {
                if (this.stopRequested) throw streamErr;
                // Streaming failed — fallback to blocking JSON endpoint
                this.streamingStatus = this.trans.processing;
                const res = await this.$axios.post("{{ route('ai-agent.chat.send') }}", fd, { headers: { 'Content-Type': 'multipart/form-data' } });
                data = res.data;
            }
            // Handle JSON response (from either stream JSON or blocking fallback)
            this.consumeExtensionContext(data);
            this.pendingFiles = [];
            this.messages.push({ message_id: chatRequestId(), presentation: data.presentation || null, role: 'assistant', content: data.reply || this.trans.noResponse, action: data.action || null, result: data.result || null, token_estimate: data.token_estimate || null, proposals: data.proposals || null, mutated: Boolean(data.mutated), product_url: data.product_url || null, download_url: data.download_url || null });

            // Auto-navigate to the created product page
            if (data.product_url && this.activeCapability?.key === 'create_from_image') {
                this.messages.push({ role: 'assistant', content: this.trans.openingProduct, isRedirect: true });
                this.saveState();
                setTimeout(() => { window.location.href = data.product_url; }, 1500);
            } else if (this.shouldAutoRefreshAfterAction(data)) {
                this.saveState();
                this.streamingStatus = this.trans.refreshingPage;
                setTimeout(() => { window.location.reload(); }, 1500);
            }
        },

        /**
         * Generate the reply on a queue worker and poll it, so the reply
         * survives navigation: the reply id is saved on the placeholder message
         * and mounted() resumes polling on the next page. A client error from
         * the enqueue request is thrown for send() to show. Returns false when
         * the turn should be streamed instead: the enqueue request failed on
         * the server or network, the platform cannot run on a worker (409), or
         * no worker picked the reply up in time. After PJAX navigation
         * unmounted this instance it returns true: the next page resumes a
         * reply that already has an id, and nothing is streamed for a widget
         * nobody sees. A placeholder still waiting for its id is removed, and
         * saveState() never stores an empty placeholder without an id, so the
         * next page shows no empty bubble.
         */
        async sendQueued(fd, files) {
            const msgIndex = this.messages.length;
            this.messages.push({ role: 'assistant', content: '', isStreaming: true, replyId: null });

            let response = null;
            try {
                response = await fetch("{{ route('ai-agent.chat.send-async') }}", {
                    method: 'POST',
                    body: fd,
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                });
            } catch (e) {}

            const payload = response ? await response.json().catch(() => ({})) : {};

            if (this._unmounted) {
                this.messages.splice(msgIndex, 1);
                this.saveState();

                return true;
            }

            if (! response?.ok || ! payload.reply_id) {
                this.messages.splice(msgIndex, 1);
                if (response && response.status >= 400 && response.status < 500 && response.status !== 409) {
                    throw { response: { status: response.status, data: payload } };
                }
                return false;
            }

            this.pendingFiles = [];
            this.messages[msgIndex].replyId = payload.reply_id;
            this.saveState();

            const data = await this.pollReply(payload.reply_id, msgIndex);

            if (this._unmounted) return true;

            if (data?.status === 'cancelled') {
                this.messages.splice(msgIndex, 1);
                this.pendingFiles = files;
                return false;
            }

            if (data?.status === 'error' && data.actions?.discard_images !== undefined) {
                this.pendingFiles = files.filter(f => ! data.actions.discard_images || f.type !== 'image');
            }

            return true;
        },

        /**
         * Poll an async reply until it finishes, writing its text into the
         * placeholder message, then finalize the message. Transient errors are
         * retried and a 404 ends polling. A reply still queued after the grace
         * period means no worker is running: it is cancelled and
         * {status: 'cancelled'} is returned without finalizing. Returns null
         * when the placeholder was replaced (for example a new session) or the
         * widget was unmounted by navigation; the instance then stops without
         * cancelling, finalizing or scheduling a redirect, so the next page's
         * widget owns the reply.
         */
        async pollReply(replyId, msgIndex) {
            const started = Date.now();
            let data = { status: 'error', done: true };

            while (Date.now() - started < AGENTIC_PIM_REPLY_POLL.maxMs) {
                await new Promise(resolve => setTimeout(resolve, AGENTIC_PIM_REPLY_POLL.intervalMs));

                if (this._unmounted || this.messages[msgIndex]?.replyId !== replyId) return null;

                if (this.stopRequested) {
                    data = { status: 'done', done: true, content: this.stoppedContent(this.messages[msgIndex].content), actions: { stopped: true } };
                    break;
                }

                const polled = await this.fetchReply(replyId);

                if (this._unmounted) return null;

                if (! polled) continue;

                if (polled.status === 'queued'
                    && Date.now() - started > AGENTIC_PIM_REPLY_POLL.queueGraceMs
                    && await this.cancelReply(replyId)) {
                    return { status: 'cancelled' };
                }

                this.showReplyProgress(this.messages[msgIndex], polled);

                if (polled.done) {
                    data = polled;
                    break;
                }
            }

            this.finalizeReply(msgIndex, data);

            return data;
        },

        /**
         * Fetch one poll of an async reply; null on a transient error.
         */
        async fetchReply(replyId) {
            try {
                return (await this.$axios.get(this.replyUrl(replyId))).data;
            } catch (e) {
                return e.response?.status === 404 ? { ...(e.response.data || {}), status: 'error', done: true } : null;
            }
        },

        /**
         * Ask the server to drop a reply no worker picked up; true when it was cancelled.
         */
        cancelReply(replyId) {
            return this.$axios.post(this.replyUrl(replyId, 'cancel')).then(res => res.data?.cancelled === true, () => false);
        },

        replyUrl(replyId, action = null) {
            const url = action === 'cancel'
                ? "{{ route('ai-agent.chat.reply.cancel', ['id' => '__ID__']) }}"
                : "{{ route('ai-agent.chat.reply', ['id' => '__ID__']) }}";

            return url.replace('__ID__', encodeURIComponent(replyId));
        },

        /**
         * Show the text and status of a reply that is still generating. The
         * job stores a tool call as "tool:<name>" and a status label as is.
         */
        showReplyProgress(msg, data) {
            if (data.content && msg) {
                msg.content = data.content;
                this.scrollBottom();
            }

            const status = data.agent_status || '';

            if (status) {
                this.streamingStatus = status.startsWith('tool:') ? this.toolStatusLabel(status.slice(5)) : status;
            }
        },

        /**
         * Turn the polled placeholder into the finished message and run the
         * same post-action navigation or refresh as a streamed reply.
         */
        finalizeReply(msgIndex, data) {
            if (data.status !== 'done') {
                this.messages[msgIndex] = { role: 'assistant', message_id: chatRequestId(), _failed: true, content: data.error || this.trans.errorGeneric, isStreaming: false };

                return;
            }

            const actions = data.actions || {};
            this.consumeExtensionContext(actions);
            this.messages[msgIndex] = {
                role: 'assistant',
                message_id: chatRequestId(),
                content: data.content || this.trans.noResponse,
                action: actions.action || 'agent_response',
                result: actions.result || null,
                token_estimate: actions.token_estimate || null,
                proposals: actions.proposals || null,
                mutated: Boolean(actions.mutated),
                presentation: actions.presentation || null,
                product_url: actions.product_url || null,
                download_url: actions.download_url || null,
                isStreaming: false,
            };

            if (actions.product_url && this.activeCapability?.key === 'create_from_image') {
                this.messages.push({ role: 'assistant', content: this.trans.openingProduct, isRedirect: true });
                this.saveState();
                setTimeout(() => { window.location.href = actions.product_url; }, 1500);
            } else if (this.shouldAutoRefreshAfterAction(actions)) {
                this.saveState();
                this.streamingStatus = this.trans.refreshingPage;
                setTimeout(() => { window.location.reload(); }, 1500);
            }
        },

        /**
         * Resume a reply that was still generating when the previous page was
         * left; it kept generating on the worker. One that no worker picked up
         * is cancelled and shown as failed, since the request cannot be
         * streamed again from here.
         */
        async resumePendingReply() {
            const msgIndex = this.messages.findIndex(m => m?.isStreaming && m.replyId);

            if (msgIndex === -1) return;

            this.isLoading = true;

            const data = await this.pollReply(this.messages[msgIndex].replyId, msgIndex);

            if (data?.status === 'cancelled') this.finalizeReply(msgIndex, { status: 'error' });

            this.isLoading = false;
            this.streamingStatus = '';
        },

        async processStream(response, files) {
            const reader = response.body.getReader();
            const decoder = new TextDecoder();
            let buffer = '';
            let streamedText = '';
            let resultData = {};
            let streamFailed = false;
            let discardImages = false;

            // Add a placeholder message for streaming
            const msgIndex = this.messages.length;
            this.messages.push({ role: 'assistant', content: '', isStreaming: true });
            let currentEvent = null;
            try {
                while (true) {
                    const { done, value } = await reader.read();
                    if (done) break;

                    buffer += decoder.decode(value, { stream: true });
                    const lines = buffer.split('\n');
                    buffer = lines.pop() || '';

                    for (const line of lines) {
                        if (line.startsWith('event: ')) {
                            currentEvent = line.substring(7).trim();
                        } else if (line.startsWith('data: ') && currentEvent) {
                            try {
                                const eventData = JSON.parse(line.substring(6));
                                switch (currentEvent) {
                                    case 'status':
                                        this.streamingStatus = eventData.message || this.trans.processing;
                                        break;
                                    case 'tool_call':
                                        this.streamingStatus = this.toolStatusLabel(eventData.tool, eventData.step);
                                        break;
                                    case 'text_delta':
                                        streamedText += eventData.chunk || '';
                                        this.messages[msgIndex].content = streamedText;
                                        this.scrollBottom();
                                        break;
                                    case 'tool_result':
                                    case 'complete':
                                        resultData = {...resultData, ...eventData};
                                        this.messages[msgIndex].presentation = resultData.presentation || null;
                                        this.messages[msgIndex].result = resultData.result || null;
                                        this.messages[msgIndex].token_estimate = resultData.token_estimate || null;
                                        this.messages[msgIndex].proposals = resultData.proposals || null;
                                        break;
                                    case 'cancelled':
                                        this.stopRequested = true;
                                        break;
                                    case 'error':
                                        streamFailed = true;
                                        discardImages = eventData.discard_images === true;
                                        streamedText = eventData.message || this.trans.errorGeneric;
                                        this.messages[msgIndex].content = streamedText;
                                        break;
                                }
                            } catch (e) { /* skip malformed JSON */ }
                            currentEvent = null;
                        }
                    }
                }
            } catch (e) {
                if (!this.stopRequested) {
                    streamFailed = true;
                    if (!streamedText) streamedText = this.trans.errorGeneric;
                }
            }

            if (this.stopRequested && !streamFailed) {
                resultData = { ...resultData, reply: this.stoppedContent(streamedText) };
            }

            // Finalize the message
            this.pendingFiles = streamFailed
                ? files.filter(f => !discardImages || f.type !== 'image')
                : [];
            this.messages[msgIndex] = {
                role: 'assistant',
                content: (!streamFailed && resultData.reply) || streamedText || this.trans.noResponse,
                action: resultData.action || 'agent_response',
                result: resultData.result || null,
                token_estimate: resultData.token_estimate || null,
                proposals: resultData.proposals || null,
                mutated: !streamFailed && Boolean(resultData.mutated),
                _failed: streamFailed,
                message_id: chatRequestId(),
                presentation: resultData.presentation || null,
                product_url: resultData.product_url || null,
                download_url: resultData.download_url || null,
                isStreaming: false,
            };
            // Auto-navigate/refresh handling
            if (!streamFailed && resultData.product_url && this.activeCapability?.key === 'create_from_image') {
                this.messages.push({ role: 'assistant', content: this.trans.openingProduct, isRedirect: true });
                this.saveState();
                setTimeout(() => { window.location.href = resultData.product_url; }, 1500);
            } else if (!streamFailed && this.shouldAutoRefreshAfterAction(resultData)) {
                this.saveState();
                this.streamingStatus = this.trans.refreshingPage;
                setTimeout(() => { window.location.reload(); }, 1500);
            }
            return resultData;
        },

        copyMessage(idx) {
            const text = this.messages[idx]?.content || '';
            const onSuccess = () => {
                this.messages[idx] = { ...this.messages[idx], _copied: true };
                setTimeout(() => {
                    if (this.messages[idx]) {
                        this.messages[idx] = { ...this.messages[idx], _copied: false };
                    }
                }, 2000);
            };

            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(onSuccess).catch(() => {});
            } else {
                const ta = document.createElement('textarea');
                ta.value = text;
                ta.style.cssText = 'position:fixed;left:-9999px;opacity:0';
                document.body.appendChild(ta);
                ta.select();
                document.execCommand('copy');
                document.body.removeChild(ta);
                onSuccess();
            }
        },

        useStarter(prompt) {
            this.inputText = prompt;
            this.focusInput();
        },

        wroteData(msg) {
            return Boolean(msg.mutated) || (msg.proposals || []).some(proposal => proposal.status === 'applied');
        },

        requestRetry(idx) {
            if (this.isLoading) return;
            if (this.wroteData(this.messages[idx])) {
                this.messages[idx] = { ...this.messages[idx], _confirmRetry: true };
                return;
            }
            this.retryFrom(idx);
        },

        cancelRetry(idx) {
            this.messages[idx] = { ...this.messages[idx], _confirmRetry: false };
        },

        async retryFiles(userMsg) {
            if (userMsg._sourceFiles?.length) return [...userMsg._sourceFiles];
            const files = [];
            for (const f of userMsg.files || []) {
                if (f.type !== 'image' || !String(f.preview || '').startsWith('data:image/')) continue;
                try {
                    const blob = await (await fetch(f.preview)).blob();
                    files.push({ file: new File([blob], f.name, { type: blob.type }), type: 'image', preview: f.preview, name: f.name });
                } catch { /* preview no longer readable */ }
            }
            return files;
        },

        async retryFrom(idx) {
            if (this.isLoading) return;
            const sessionId = this.activeSessionId;
            let userIdx = idx - 1;
            while (userIdx >= 0 && this.messages[userIdx].role !== 'user') { userIdx--; }
            if (userIdx < 0) return;
            const userMsg = this.messages[userIdx];
            const requestId = userMsg.request_id || chatRequestId();
            if (userMsg.extensions) {
                this.extensionContext = JSON.parse(JSON.stringify(userMsg.extensions));
            }
            const snapshot = this.messages.slice(userIdx).map(message => ({ ...message, _confirmRetry: false }));
            const previousDeleted = [...(this.deletedMessageIds[sessionId] || [])];
            const removed = snapshot.map(message => message.message_id).filter(Boolean);
            this.isLoading = true;
            const files = await this.retryFiles(userMsg);
            this.deletedMessageIds[sessionId] = [...new Set([...previousDeleted, ...removed])];
            this.messages.splice(userIdx);
            await this.saveCurrentSession();
            this.isLoading = false;
            if (this.activeSessionId !== sessionId) return;
            this.inputText = files.length && userMsg.content?.startsWith('📎 ') ? '' : (userMsg.content || '');
            this.pendingFiles = files;
            await this.send(requestId);
            const last = this.messages[this.messages.length - 1];
            if (this.activeSessionId !== sessionId || !last?._failed) return;
            this.messages.splice(userIdx, this.messages.length - userIdx, ...snapshot);
            this.deletedMessageIds[sessionId] = previousDeleted;
            this.pendingFiles = [];
            await this.saveCurrentSession();
            this.$emitter.emit('add-flash', { type: 'error', message: last.content || this.trans.errorGeneric });
        },

        rateMessage(idx, rating) {
            const current = this.messages[idx]?._rating;
            const newRating = current === rating ? null : rating;
            // Trigger Vue reactivity by replacing the object
            this.messages[idx] = { ...this.messages[idx], _rating: newRating };

            // Persist feedback to backend
            if (newRating) {
                const messageText = this.messages[idx]?.content || '';
                this.$axios.post("{{ route('ai-agent.chat.rate') }}", {
                    rating: newRating,
                    message: messageText.substring(0, 5000),
                }).catch(() => {});
            }
        },

        canConfirm(msg, idx) {
            if (msg.role !== 'assistant' || msg._confirmed || this.isLoading || msg.isStreaming || msg.isRedirect) return false;
            return idx === this.messages.length - 1;
        },

        asksConfirmation(msg) {
            return /shall i proceed|do you want me to|should i (go ahead|proceed|create|update|delete|continue)|confirm.*(yes|no)|proceed\?|want me to (create|update|apply|execute)/i.test(msg.content || '');
        },

        needsConfirmation(msg, idx) {
            return !msg.token_estimate && !(msg.proposals && msg.proposals.length) && this.canConfirm(msg, idx) && this.asksConfirmation(msg);
        },

        pendingProposals(msg) {
            return (msg.proposals || []).filter(proposal => this.proposalPending(proposal));
        },

        proposalPending(proposal) {
            return !proposal.status || proposal.status === 'pending';
        },

        proposalSubject(proposal) {
            const args = proposal.arguments || {};
            const subject = [args.sku, args.skus, args.code, args.name].find(value => typeof value === 'string' && value.trim());
            return subject ? (subject.length > 60 ? subject.slice(0, 57) + '…' : subject) : '';
        },

        proposalStatusLabel(proposal) {
            return {applied: this.trans.proposalApplied, rejected: this.trans.proposalRejected, expired: this.trans.proposalExpired}[proposal.status] || this.trans.proposalFailed;
        },

        proposalStatusClass(proposal) {
            return {applied: 'text-success', rejected: 'text-gray-500 dark:text-gray-400', expired: 'text-gray-500 dark:text-gray-400'}[proposal.status] || 'text-danger';
        },

        proposalRows(proposal) {
            const subject = this.proposalSubject(proposal);
            const text = value => typeof value === 'string' ? value : JSON.stringify(value);
            const rows = [];
            for (const [key, value] of Object.entries(proposal.arguments || {})) {
                if (value === subject || value === null || value === '') continue;
                let parsed = null;
                if (typeof value === 'string' && /^\s*[{\[]/.test(value)) {
                    try { parsed = JSON.parse(value); } catch { /* keep as text */ }
                }
                if (parsed && typeof parsed === 'object' && !Array.isArray(parsed)) {
                    Object.entries(parsed).forEach(([field, fieldValue]) => rows.push({ key: field, value: text(fieldValue) }));
                } else {
                    rows.push({ key, value: text(parsed ?? value) });
                }
            }
            return rows;
        },

        async decideProposal(msg, proposal, action) {
            if (proposal._busy || !this.proposalPending(proposal)) return null;
            proposal._busy = true;
            const url = (action === 'approve'
                ? "{{ route('ai-agent.proposals.approve', ['id' => '__ID__']) }}"
                : "{{ route('ai-agent.proposals.reject', ['id' => '__ID__']) }}").replace('__ID__', encodeURIComponent(proposal.id));
            let data = null;
            try {
                data = (await this.$axios.post(url)).data || {};
                proposal.status = data.status || (action === 'approve' ? 'applied' : 'rejected');
                proposal.message = data.error || '';
            } catch (error) {
                data = error?.response?.data || {};
                if (typeof data.status === 'string') proposal.status = data.status;
                proposal.message = data.message || this.trans.errorGeneric;
            } finally {
                proposal._busy = false;
            }
            await this.saveCurrentSession();
            return data;
        },

        async approveProposal(msg, proposal) {
            this.reloadAfterProposals([await this.decideProposal(msg, proposal, 'approve')]);
        },

        async approveAllProposals(msg) {
            const results = [];
            for (const proposal of this.pendingProposals(msg)) {
                results.push(await this.decideProposal(msg, proposal, 'approve'));
            }
            this.reloadAfterProposals(results);
        },

        reloadAfterProposals(results) {
            const onEditPage = /\/catalog\/(products|categories)\/edit\/\d+/.test(window.location.pathname);
            if (onEditPage && results.some(result => result && result.mutated)) {
                setTimeout(() => { window.location.reload(); }, 1500);
            }
        },

        estimateNeedsDecision(msg, idx) {
            return Boolean(msg.token_estimate) && this.canConfirm(msg, idx) && (msg.token_estimate.confirm === true || this.asksConfirmation(msg));
        },

        estimateDecision(msg, idx) {
            if (msg._decision) return msg._decision;
            const reply = this.messages[idx + 1];
            return reply?.role === 'user' && [this.trans.noCancel, 'No, cancel'].includes(reply.content) ? 'cancelled' : 'confirmed';
        },

        estimateScope(estimate) {
            return [this.trans.tokenEstimateProducts.replace(':count', this.formatTokenCount(estimate.products)), estimate.locale, estimate.channel]
                .filter(Boolean)
                .join(' · ');
        },

        formatTokenCount(value) {
            return Number(value || 0).toLocaleString();
        },

        formatCompact(value) {
            return new Intl.NumberFormat(undefined, { notation: 'compact', maximumFractionDigits: 1 }).format(Number(value || 0));
        },

        confirmAction(answer, idx) {
            this.messages[idx] = { ...this.messages[idx], _confirmed: true, _decision: answer === 'yes' ? 'confirmed' : 'cancelled' };
            this.inputText = answer === 'yes' ? this.trans.yesProceed : this.trans.noCancel;
            this.scrollBottom(true);
            this.$nextTick(() => this.send());
        },

        toolStatusLabel(tool, step) {
            const labels = this.trans.toolStatus || {};
            return labels[tool] || (this.trans.runningTool || 'Running :tool…').replace(':tool', tool.replace(/_/g, ' '));
        },

        async downloadFile(url) {
            if (!url) return;

            try {
                const response = await fetch(url, {
                    credentials: 'same-origin',
                });

                if (!response.ok) {
                    throw new Error(`Download failed with status ${response.status}`);
                }

                const blob = await response.blob();
                const objectUrl = window.URL.createObjectURL(blob);
                const link = document.createElement('a');
                const filename = this.getDownloadFilename(url, response);

                link.href = objectUrl;
                link.download = filename;
                document.body.appendChild(link);
                link.click();
                link.remove();

                window.URL.revokeObjectURL(objectUrl);
            } catch (error) {
                window.open(url, '_blank', 'noopener');
            }
        },

        getDownloadFilename(url, response) {
            const disposition = response.headers.get('content-disposition') || '';
            const utfMatch = disposition.match(/filename\*=UTF-8''([^;]+)/i);
            const plainMatch = disposition.match(/filename="?([^"]+)"?/i);

            if (utfMatch?.[1]) {
                return decodeURIComponent(utfMatch[1]);
            }

            if (plainMatch?.[1]) {
                return plainMatch[1];
            }

            const pathname = new URL(url, window.location.origin).pathname;
            const lastSegment = pathname.split('/').filter(Boolean).pop();

            return lastSegment || 'generated-image';
        },

        /**
         * Pin the transcript to the latest message.
         *
         * Skipped while the user is reading further up, unless forced by an
         * action the user just took (sending, confirming, switching session).
         */
        scrollBottom(force = false) {
            if (force) {
                this.autoScroll = true;
            }

            if (! this.autoScroll) {
                return;
            }

            this.$nextTick(() => {
                requestAnimationFrame(() => {
                    const el = this.$refs.messagesEl;

                    if (el) {
                        el.scrollTop = el.scrollHeight;
                    }
                });
            });
        },

        onMessagesScroll() {
            const el = this.$refs.messagesEl;

            if (! el) {
                return;
            }

            this.autoScroll = (el.scrollHeight - el.scrollTop - el.clientHeight) <= 80;
        },

        /**
         * Keep the transcript pinned while streamed text, tool-status rows,
         * markdown blocks and lazily loaded images change its height. Images
         * settle their height after the mutation that inserted them, so their
         * load event is listened to as well.
         */
        observeMessages() {
            const el = this.$refs.messagesEl;

            if (! el || this.messagesObserver) {
                return;
            }

            this.messagesObserver = new MutationObserver(() => this.scrollBottom());
            this.messagesObserver.observe(el, { childList: true, subtree: true, characterData: true });

            el.addEventListener('load', () => this.scrollBottom(), true);
        },
        autoResize() { const el = this.$refs.textInput; if (el) { el.style.height = 'auto'; el.style.height = Math.min(el.scrollHeight, 160) + 'px'; } },
        resetTextarea() { this.$nextTick(() => { const el = this.$refs.textInput; if (el) { el.style.height = 'auto'; el.style.height = '72px'; } }); },

        renderContent(msg, idx) {
            let text = msg.content || '';
            // Strip the confirmation prompt text when buttons are shown OR after user has confirmed
            if (this.needsConfirmation(msg, idx) || this.estimateNeedsDecision(msg, idx) || msg._confirmed) {
                text = text.replace(/\n*(?:shall i proceed|do you want me to proceed|should i (?:go ahead|proceed|create|update|delete|continue)|confirm.*(?:yes|no)|proceed)\s*[\?\.]?\s*\(?\s*(?:yes\s*[\/\\|]\s*no)?\s*\)?\s*$/i, '').trimEnd();
            }
            return text;
        },

        renderMarkdown(text) {
            if (!text) return '';
            const html = this.renderMarkdownTables(text)
                .replace(/^[*-] (.+)$/gm, '<p class="flex gap-1.5 my-0.5"><span class="text-primary-400 font-bold flex-shrink-0">&bull;</span><span>$1</span></p>')
                .replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>')
                .replace(/\*(.*?)\*/g, '<em>$1</em>')
                .replace(/`([^`]+)`/g, '<code class="bg-gray-100 dark:bg-cherry-800 px-1 py-0.5 rounded text-xs font-mono text-primary-700 dark:text-primary-400">$1</code>')
                .replace(/!\[([^\]]*)\]\(([^)\s]+)(?:\s+"[^"]*")?\)/g, (_, alt, url) => this.renderImage(alt, url))
                .replace(/\[([^\]]+)\]\(([^)]+)\)/g, (_, label, url) => {
                    const isInternal = url.includes('/admin/');
                    return isInternal
                        ? `<a href="${url}" data-internal-link class="text-primary-600 underline hover:no-underline">${label}</a>`
                        : `<a href="${url}" class="text-primary-600 underline hover:no-underline" target="_blank">${label}</a>`;
                })
                .replace(/^### (.+)$/gm, '<p class="font-semibold text-sm mt-2 mb-1">$1</p>')
                .replace(/^## (.+)$/gm, '<p class="font-bold text-sm mt-2 mb-1">$1</p>')
                .replace(/^# (.+)$/gm, '<p class="font-bold text-base mt-2 mb-1">$1</p>')
                .replace(/^(\d+)\. (.+)$/gm, '<p class="flex gap-1.5 my-0.5"><span class="text-primary-400 font-bold flex-shrink-0">$1.</span><span>$2</span></p>')
                .replace(/\n\n/g, '<br><br>')
                .replace(/\n/g, '<br>')
                .replace(/(<br>\s*)+(<table)/g, '$2')
                .replace(/(<\/table>)(\s*<br>)+/g, '$1');

            // Sanitize HTML to prevent XSS from AI-generated or injected content.
            if (typeof DOMPurify !== 'undefined') {
                DOMPurify.addHook('afterSanitizeAttributes', node => {
                    if (node.tagName === 'IMG' && ! this.isAllowedImageUrl(node.getAttribute('src') || '')) node.remove();
                });
                const clean = DOMPurify.sanitize(html, {
                    ALLOWED_TAGS: ['strong', 'em', 'code', 'a', 'p', 'br', 'span', 'ul', 'ol', 'li', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'img'],
                    ALLOWED_ATTR: ['href', 'target', 'class', 'style', 'src', 'alt', 'loading'],
                    ADD_ATTR: ['data-internal-link'],
                });
                DOMPurify.removeHook('afterSanitizeAttributes');

                return clean;
            }

            // Fail SAFE, not open: with no sanitizer available this string still
            // flows into v-html, so returning it raw is an XSS sink. Strip every
            // tag to plain (escaped) text instead — formatting is lost, safety isn't.
            return this.stripToText(html);
        },

        /**
         * Convert GitHub-style pipe tables into HTML before the line-based
         * rules run, since those turn every newline into a <br> and would
         * leave the table as literal pipes.
         */
        renderMarkdownTables(text) {
            const lines = text.split('\n');
            const output = [];

            for (let i = 0; i < lines.length; i++) {
                const isDivider = /^\s*\|?[\s:|-]*-[\s:|-]*\|?\s*$/.test(lines[i + 1] || '')
                    && (lines[i + 1] || '').includes('-');

                if (!this.isTableRow(lines[i]) || !isDivider || !this.isTableRow(lines[i + 1])) {
                    output.push(lines[i]);
                    continue;
                }

                const header = this.splitTableRow(lines[i]);
                const body = [];
                let cursor = i + 2;

                while (cursor < lines.length && this.isTableRow(lines[cursor])) {
                    body.push(this.splitTableRow(lines[cursor]));
                    cursor++;
                }

                const headCells = header.map(cell => `<th class="text-left font-semibold px-2 py-1 border-b border-gray-200 dark:border-cherry-800">${cell}</th>`).join('');
                const bodyRows = body.map(row => `<tr>${row.map(cell => `<td class="px-2 py-1 align-top border-b border-gray-100 dark:border-cherry-900">${cell}</td>`).join('')}</tr>`).join('');

                output.push(`<table class="w-full my-1.5 text-[12px] border-collapse"><thead><tr>${headCells}</tr></thead><tbody>${bodyRows}</tbody></table>`);

                i = cursor - 1;
            }

            return output.join('\n');
        },

        isTableRow(line) {
            return typeof line === 'string' && /^\s*\|.*\|\s*$/.test(line);
        },

        splitTableRow(line) {
            return line.trim().replace(/^\||\|$/g, '').split('|').map(cell => cell.trim());
        },

        /**
         * Render a markdown image. Only an allowed URL becomes an <img>; any
         * other URL degrades to a plain link, so the agent can never point an
         * <img> at a foreign host. Runs before the link rule (an image is "!"
         * plus a link). The sanitizer hook in renderMarkdown() also drops any
         * raw <img> with a foreign src.
         */
        renderImage(alt, url) {
            const attr = value => String(value).replace(/"/g, '&quot;');

            return this.isAllowedImageUrl(url)
                ? `<img src="${attr(url)}" alt="${attr(alt)}" loading="lazy" class="ap-ai-img" />`
                : `<a href="${attr(url)}" class="text-primary-600 underline hover:no-underline" target="_blank">${alt || url}</a>`;
        },

        /**
         * An image URL renders only when it is http(s) and either a file under
         * the public storage path on the app's own host, or on a configured
         * media host. Relative paths resolve against the current origin (dot
         * segments are normalised first). Other paths on the app host (admin
         * routes) are rejected so a prompt-injected image cannot fire an
         * authenticated request; data:, javascript: and foreign hosts are
         * rejected so <img> cannot be a tracking or SSRF sink.
         */
        isAllowedImageUrl(url) {
            let parsed;

            try {
                parsed = new URL(url, window.location.origin);
            } catch (e) {
                return false;
            }

            if (parsed.protocol !== 'https:' && parsed.protocol !== 'http:') return false;

            if (parsed.host === window.location.host || parsed.hostname === this.appImageHost) {
                return parsed.pathname.startsWith(this.storageImagePath) && parsed.pathname.length > this.storageImagePath.length;
            }

            return this.allowedImageHosts.includes(parsed.hostname);
        },

        /**
         * Swap a chat image that failed to load for a short caption. `error`
         * does not bubble, so mounted() listens in the capture phase on the
         * document (the widget is a multi-root fragment); only chat images
         * carry the ap-ai-img class.
         */
        replaceBrokenImage(target) {
            if (target?.tagName !== 'IMG' || ! target.classList?.contains('ap-ai-img') || target.dataset.failed) return;

            target.dataset.failed = '1';
            const note = document.createElement('span');
            const alt = target.getAttribute('alt');
            note.className = 'ap-ai-img-missing';
            note.textContent = alt ? this.trans.imageUnavailableAlt.replace(':alt', alt) : this.trans.imageUnavailable;
            target.replaceWith(note);
        },

        sanitizeSvg(svgHtml) {
            if (!svgHtml) return '';
            if (typeof DOMPurify !== 'undefined') {
                return DOMPurify.sanitize(svgHtml, {
                    ALLOWED_TAGS: ['svg', 'path', 'circle', 'rect', 'g', 'line', 'polyline', 'polygon', 'ellipse'],
                    ALLOWED_ATTR: ['d', 'fill', 'stroke', 'viewBox', 'width', 'height', 'xmlns', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'cx', 'cy', 'r', 'x', 'y', 'rx', 'ry', 'points', 'x1', 'y1', 'x2', 'y2'],
                });
            }

            // No sanitizer: never inject untrusted SVG (script/foreignObject vectors).
            return '';
        },

        // HTML-escape to inert text — used only as the no-DOMPurify fallback.
        // The return value flows back into v-html (innerHTML), so it must be an
        // ESCAPED string: assign as textContent (browser encodes < & etc), then
        // read innerHTML to get the encoded form. Never parse the input as HTML
        // (innerHTML-in decodes entities / completes unterminated tags → XSS).
        stripToText(html) {
            const el = document.createElement('div');
            el.textContent = String(html);
            return el.innerHTML;
        },

        saveState() {
            try {
                sessionStorage.setItem('agenting_pim_state', JSON.stringify({
                    isOpen: this.isOpen, activeTab: this.activeTab,
                    activeCapability: this.activeCapability ? this.activeCapability.key : null,
                    selectedPlatformId: this.selectedPlatformId,
                    selectedModel: this.selectedModel,
                    activeSessionId: this.activeSessionId,
                    deletedMessageIds: this.deletedMessageIds,
                    messages: this.messages.filter(m => !m.isRedirect && !(m.isStreaming && !m.replyId && !m.content)).map(m => ({ message_id: m.message_id || null, request_id: m.request_id || null, presentation: m.presentation || null, extensions: m.extensions || null, role: m.role, content: m.content, action: m.action || null, result: m.result || null, token_estimate: m.token_estimate || null, proposals: m.proposals ? m.proposals.map(({_busy, ...proposal}) => proposal) : null, mutated: m.mutated || false, product_url: m.product_url || null, download_url: m.download_url || null, _confirmed: m._confirmed || false, _decision: m._decision || null, isStreaming: !!(m.isStreaming && m.replyId), replyId: m.replyId || null })),
                }));

                // Auto-save current session to localStorage
                if (this.messages.length > 0 && this.activeSessionId) {
                    this.saveCurrentSession();
                }
            } catch (e) {}
        },

        restoreState() {
            try {
                const raw = sessionStorage.getItem('agenting_pim_state');
                if (!raw) return;
                const s = JSON.parse(raw);
                if (s.activeTab) this.activeTab = s.activeTab;
                if (s.activeCapability) this.activeCapability = this.capabilities.find(c => c.key === s.activeCapability) || null;
                // Restore platform only when it still matches the current server default; otherwise respect the newly-set default.
                if (s.selectedPlatformId && s.selectedPlatformId === this.defaultPlatformId && this.platforms.find(p => p.id === s.selectedPlatformId)) {
                    this.selectedPlatformId = s.selectedPlatformId;
                    if (s.selectedModel && this.availableModels.includes(s.selectedModel)) {
                        this.selectedModel = s.selectedModel;
                    } else {
                        this.selectedModel = defaultModelFor(this.platforms.find(p => p.id === this.selectedPlatformId));
                    }
                }
                if (s.activeSessionId) this.activeSessionId = s.activeSessionId;
                if (s.deletedMessageIds && typeof s.deletedMessageIds === 'object') this.deletedMessageIds = s.deletedMessageIds;
                if (Array.isArray(s.messages) && s.messages.length > 0) this.messages = s.messages.filter(m => !m.isRedirect);
                // isOpen restored synchronously in data() to avoid first-paint flicker.
            } catch (e) {}
        },
    },

    beforeUnmount() {
        this.messagesObserver?.disconnect();
        this.messagesObserver = null;

        this._unmounted = true;

        if (this._imgErrorHandler) document.removeEventListener('error', this._imgErrorHandler, true);

        const appEl = document.getElementById('app');
        if (appEl) appEl.style.marginRight = '';

        // NOTE: do NOT clear storage here. Admin navigation is PJAX
        // (navigation.js unmount/remount the Vue app on every page change), so
        // this hook fires on each navigation — wiping it would defeat the
        // sessionStorage panel-state persistence (panel would reopen from the
        // open_by_default default) and drop saved chat sessions across pages.
        // sessionStorage state clears naturally when the tab/session ends.
    },
});
</script>
@endPushOnce
