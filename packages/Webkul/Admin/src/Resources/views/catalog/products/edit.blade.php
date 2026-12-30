<x-admin::layouts.with-history>
    <x-slot:entityName>
        product
    </x-slot>
    <x-slot:title>
        @lang('admin::app.catalog.products.edit.title')
    </x-slot>

    <x-slot:pageHeader>
        {!! view_render_event('unopim.admin.catalog.product.edit.actions.before', ['product' => $product]) !!}

        <x-admin::layouts.edit-page-header
            :title="$headerTitle ?? $product->sku"
            :back-url="route('admin.catalog.products.index')"
            :back-label="trans('admin::app.account.edit.back-btn')"
            :sticky="false"
        >
            <x-slot:leading>
                @include('admin::catalog.products.edit.header-image', [
                    'candidates' => $headerImage['candidates'],
                    'fallback'   => $headerImage['fallback'],
                    'level'      => $productLevel,
                ])
            </x-slot>

            @if ($headerTitleField)
                <x-slot:heading>
                    @include('admin::catalog.products.edit.header-title', [
                        'field' => $headerTitleField,
                        'title' => $headerTitle,
                        'sku'   => $product->sku,
                    ])
                </x-slot>

                <x-slot:subtitle>
                    <v-product-header-sku
                        sku="{{ $product->sku }}"
                        :initial-visible="{{ $headerTitle ? 'true' : 'false' }}"
                    >
                        @if ($headerTitle)
                            <p
                                class="text-sm text-gray-600 dark:text-gray-300"
                                data-product-header-sku
                                v-pre
                            >
                                {{ $product->sku }}
                            </p>
                        @endif
                    </v-product-header-sku>
                </x-slot>
            @endif

            <x-slot:beforeActions>
                {!! view_render_event('unopim.pdf.product.edit.actions.before', ['product' => $product]) !!}
            </x-slot>
        </x-admin::layouts.edit-page-header>
    </x-slot>

    {!! view_render_event('unopim.admin.catalog.product.edit.before', ['product' => $product]) !!}
    <x-admin::graphs.radial-progress />

    <x-admin::form
        id="product-edit-form"
        method="PUT"
        enctype="multipart/form-data"
        ajax
    >
        <input type="hidden" name="sku" value="{{ $product->sku }}">

        @php
            $channels = core()->getAllChannels();

            $currentChannel = core()->getRequestedChannel() ?? core()->getDefaultChannel();

            $currentLocale = core()->getRequestedLocale();

            $score = $scores[$currentLocale->id] ?? '';

            $currentLocale = $currentChannel->locales->contains($currentLocale) ? $currentLocale : $currentChannel->locales->first();
        @endphp

        <div
            class="js-sticky-scope-bar sticky top-[var(--product-scope-top,0px)] z-[997] -mx-4 -mt-4 flex gap-4 justify-between items-center border-b border-gray-200 px-4 py-1.5 bg-unopim-primary-page dark:border-gray-800 dark:bg-cherry-800 max-md:flex-wrap"
        >
            <div class="flex gap-x-1 items-center">
                <x-admin::dropdown>
                    <x-slot:toggle>
                        <button
                        type="button"
                            class="
                            flex gap-x-1 items-center px-1 py-1.5 border-2 border-transparent rounded-md font-semibold whitespace-nowrap cursor-pointer marker:shadow appearance-none transition-all hover:!bg-primary-50 dark:hover:!bg-cherry-900 text-gray-600 dark:!text-slate-50"
                        >
                            <span class="icon-channel   text-2xl"></span>

                            <span v-pre>{{ ! empty($currentChannel->name) ? $currentChannel->name : '[' . $currentChannel->code . ']' }}</span>

                            <input type="hidden" name="channel" value="{{ $currentChannel->code }}"/>

                            <span class="icon-chevron-down   text-2xl"></span>
                        </button>
                    </x-slot>

                    <x-slot:content class="!p-0">
                        @foreach ($channels as $channel)
                            <a
                                href="?{{ Arr::query(['channel' => $channel->code, 'locale' => $currentLocale?->code]) }}"
                                class="flex gap-2.5 px-5 py-2 text-base cursor-pointer hover:bg-primary-50 dark:hover:bg-cherry-800 dark:text-white"
                                v-pre
                            >
                            {{ ! empty($channel->name) ? $channel->name : '[' . $channel->code . ']' }}
                            </a>
                        @endforeach
                    </x-slot>
                </x-admin::dropdown>

                <x-admin::dropdown>
                    <x-slot:toggle>
                        <button
                            type="button"
                            class="flex gap-x-1 items-center px-1 py-1.5 border-2 border-transparent rounded-md font-semibold whitespace-nowrap cursor-pointer marker:shadow appearance-none transition-all hover:!bg-primary-50 dark:hover:!bg-cherry-900 text-gray-600 dark:!text-slate-50 "
                        >
                            <span class="icon-language text-2xl"></span>

                            <span v-pre>{{ $currentLocale?->name }}</span>

                            <input type="hidden" name="locale" value="{{ $currentLocale?->code }}"/>

                            <span class="icon-chevron-down text-2xl"></span>
                        </button>
                    </x-slot>

                    <x-slot:content class="!p-0">
                        @foreach ($currentChannel->locales->sortBy('name') as $locale)
                            <a
                                href="?{{ Arr::query(['channel' => $currentChannel->code, 'locale' => $locale->code]) }}"
                                class="flex gap-2.5 px-5 py-2 text-base cursor-pointer hover:bg-primary-50 dark:hover:bg-cherry-800 dark:text-white {{ $locale->code == $currentLocale?->code ? 'bg-gray-100 dark:bg-cherry-800' : ''}}"
                                v-pre
                            >
                                {{ $locale->name }}
                            </a>
                        @endforeach
                    </x-slot>
                </x-admin::dropdown>

                @include('admin::catalog.products.edit.completeness-indicator')
            </div>

            <div class="flex gap-4 items-center ltr:ml-auto rtl:mr-auto">
                @include('admin::catalog.products.edit.more-actions.index', ['product' => $product, 'currentChannel' => $currentChannel, 'currentLocale' => $currentLocale])

                <x-admin::layouts.side-rail.toggle />
            </div>
        </div>

        {!! view_render_event('unopim.admin.catalog.product.edit.actions.after', ['product' => $product]) !!}

        {!! view_render_event('unopim.admin.catalog.product.edit.form.before', ['product' => $product]) !!}

        @php
            $variantHiddenCodes = $variantFieldLocks['hidden'] ?? [];
        @endphp
        <div class="js-product-panes flex gap-2.5 mt-3.5 max-xl:flex-wrap xl:h-[var(--product-pane-height,auto)]">
            <div class="left-column flex flex-col gap-2 flex-1 max-xl:flex-auto xl:max-h-full xl:overflow-y-auto" data-product-form-pane>
                @php
                    $renderedAttributeCodes = [];
                @endphp

                @foreach ($renderGroups as $group)
                    @php
                        $groupAttributeSet = ($groupAttributes[$group->id] ?? null)
                            ?: $product->getEditableAttributes($group);

                        if (! $groupAttributeSet instanceof \Illuminate\Support\Collection) {
                            $groupAttributeSet = $groupAttributeSet->get();
                        }

                        /**
                         * The same attribute may be assigned to several of the
                         * family's groups; every copy renders the same input name,
                         * so only the first occurrence may be editable.
                         */
                        $groupAttributeSet = $groupAttributeSet
                            ->reject(fn ($attribute) => in_array($attribute->code, $renderedAttributeCodes, true))
                            ->values();

                        $renderedAttributeCodes = array_merge(
                            $renderedAttributeCodes,
                            $groupAttributeSet->pluck('code')->all()
                        );
                    @endphp

                    @include('admin::catalog.products.edit.attribute-group-panel', [
                        'group'              => $group,
                        'customAttributes'   => $groupAttributeSet,
                        'variantHiddenCodes' => $variantHiddenCodes,
                    ])
                @endforeach

                @if ($nextGroupId ?? null)
                    @include('admin::catalog.products.edit.attribute-group-loader', [
                        'productId'   => $product->id,
                        'nextGroupId' => $nextGroupId,
                        'channelCode' => $currentChannel->code,
                        'localeCode'  => $currentLocale->code,
                    ])
                @endif
            </div>
            @include('admin::catalog.products.edit.section-store')
            <x-admin::layouts.side-rail
                class="xl:max-h-full"
                :sticky="true"
                :external-toggle="true"
                :navigation-title="trans('admin::app.catalog.products.edit.navigation')"
                :info-title="trans('admin::app.catalog.products.edit.product-info.title')"
            >
                <x-slot:navigation>
                    @if ($variantTree ?? null)
                        <v-variant-axis-nav></v-variant-axis-nav>
                    @endif

                    @include('admin::catalog.products.edit.categories', ['currentLocaleCode' => $currentLocale?->code, 'productCategories' => $product->resolvedValues()['categories'] ?? []])

                    @if ($variantTree ?? null)
                        {!! view_render_event('unopim.admin.catalog.product.edit.form.types.' . $product->type . '.before', ['product' => $product]) !!}

                        {!! view_render_event('unopim.admin.catalog.product.edit.form.types.' . $product->type . '.after', ['product' => $product]) !!}
                    @else
                        @includeIf('admin::catalog.products.edit.types.' . $product->type)
                    @endif

                    @include('admin::catalog.products.edit.links', [
                        'associationTypes'      => $associationTypes,
                        'upSellAssociations'    => $product->values['associations']['up_sells'] ?? [],
                        'crossSellAssociations' => $product->values['associations']['cross_sells'] ?? [],
                        'relatedAssociations'   => $product->values['associations']['related_products'] ?? [],
                    ])

                    @foreach ($product->getTypeInstance()->getAdditionalViews() as $view)
                        @includeIf($view)
                    @endforeach
                </x-slot>

                <x-slot:info>
                    @include('admin::catalog.products.edit.product-info')
                </x-slot>
            </x-admin::layouts.side-rail>
        </div>

        @if ($variantTree ?? null)
            @include('admin::catalog.products.edit.variant-inheritance-editor', ['variantTree' => $variantTree])
        @endif

        {!! view_render_event('unopim.admin.catalog.product.edit.form.after', ['product' => $product]) !!}
    </x-admin::form>

    {!! view_render_event('unopim.admin.catalog.product.edit.after', ['product' => $product]) !!}

    @pushOnce('scripts')
        <script>
            (function () {
                /**
                 * Below this height the form and side rail share the page scroll instead of
                 * scrolling as two panes, so a short window still shows a usable form.
                 */
                const minPaneHeight = 360;

                const update = () => {
                    const main = document.getElementById('main-content');

                    const header = document.querySelector('.js-sticky-header');

                    const bar = document.querySelector('.js-sticky-scope-bar');

                    if (! main || ! header || ! bar) {
                        return;
                    }

                    const scopeTop = header.offsetHeight + parseFloat(getComputedStyle(header).top || 0);

                    main.style.setProperty('--product-scope-top', `${scopeTop}px`);
                    const railGap = 14;

                    main.style.setProperty('--product-group-top', `${scopeTop + bar.getBoundingClientRect().height - 1}px`);
                    main.style.setProperty('--side-rail-top', `${scopeTop + bar.offsetHeight + railGap}px`);

                    const panes = document.querySelector('.js-product-panes');

                    if (! panes) {
                        return;
                    }

                    main.style.removeProperty('--product-pane-height');

                    const offset = panes.getBoundingClientRect().top - main.getBoundingClientRect().top + main.scrollTop;

                    const unsavedBar = document.body.classList.contains('unsaved-bar-open') ? document.querySelector('.unsaved-bar') : null;

                    const bottomGap = Math.max(parseFloat(getComputedStyle(main).paddingBottom || 0), unsavedBar ? unsavedBar.offsetHeight + 8 : 0);

                    const height = main.clientHeight - offset - bottomGap;

                    if (window.matchMedia('(min-width: 1280px)').matches && height >= minPaneHeight) {
                        main.style.setProperty('--product-pane-height', `${height}px`);
                        main.style.setProperty('--product-group-top', '0px');
                        main.style.setProperty('--side-rail-top', '0px');
                    }
                };

                window.__stickyProductHeaderObserver?.disconnect();

                window.__productPaneBodyObserver?.disconnect();

                const bodyObserver = typeof MutationObserver === 'undefined' ? null : new MutationObserver(() => requestAnimationFrame(update));

                bodyObserver?.observe(document.body, { attributes: true, attributeFilter: ['class'] });

                window.__productPaneBodyObserver = bodyObserver;

                const observer = typeof ResizeObserver === 'undefined' ? null : new ResizeObserver(update);

                window.__stickyProductHeaderObserver = observer;

                const observe = () => {
                    ['.js-sticky-header', '.js-sticky-scope-bar'].forEach((selector) => {
                        const element = document.querySelector(selector);

                        if (element) {
                            observer?.observe(element);
                        }
                    });

                    update();
                };

                window.addEventListener('resize', update, { passive: true });

                document.addEventListener('unopim:navigate:before', function cleanup() {
                    observer?.disconnect();

                    bodyObserver?.disconnect();

                    window.__productPaneBodyObserver = null;

                    window.removeEventListener('resize', update);

                    window.__stickyProductHeaderObserver = null;

                    document.removeEventListener('unopim:navigate:before', cleanup);
                });

                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', observe, { once: true });
                } else {
                    observe();
                }

                setTimeout(observe, 300);
            })();
        </script>
    @endPushOnce
</x-admin::layouts.with-history>
