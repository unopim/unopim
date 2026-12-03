@php
    $hasTranslateAction = core()->getConfigData('general.magic_ai.translation.enabled') && bouncer()->hasPermission('ai-agent');
    $hasDuplicateAction = bouncer()->hasPermission('catalog.products.copy');
    $hasDeleteAction = bouncer()->hasPermission('catalog.products.delete');
    $hasMoreActions = $hasTranslateAction || $hasDuplicateAction || $hasDeleteAction;
    $moreActionUrls = [
        'duplicate' => route('admin.catalog.products.copy', ['id' => $product->id, 'channel' => $currentChannel->code, 'locale' => $currentLocale->code]),
        'delete'    => route('admin.catalog.products.delete', $product->id),
        'index'     => route('admin.catalog.products.index'),
    ];
@endphp

{!! view_render_event('unopim.admin.catalog.product.edit.more-actions.before', ['product' => $product]) !!}

@if ($hasMoreActions)
    <v-custom-dropdown></v-custom-dropdown>
@endif

{!! view_render_event('unopim.admin.catalog.product.edit.more-actions.after', ['product' => $product]) !!}

@if ($hasMoreActions)
@pushOnce('scripts')
    <script type="text/x-template" id="v-custom-dropdown-template">
        <div class="relative inline-block text-left ltr:mr-11 rtl:ml-11">
            <button
                type="button"
                class="flex gap-x-1 items-center px-2.5 py-1.5 border-2 border-transparent rounded-md font-semibold whitespace-nowrap cursor-pointer appearance-none transition-all hover:!bg-primary-50 dark:hover:!bg-cherry-900 text-gray-600 dark:!text-slate-50"
                :aria-expanded="isOpen ? 'true' : 'false'"
                @click="toggleDropdown"
                title="@lang('admin::app.catalog.products.edit.more-actions')"
            >
                @lang('admin::app.catalog.products.edit.more')

                <span class="icon-chevron-down text-2xl" aria-hidden="true"></span>
            </button>

            <div
                v-if="isOpen"
                class="absolute right-0.5 top-full mt-1 w-36 max-sm:left-1/2 bg-white dark:bg-cherry-900 shadow-lg z-[10001] text-gray-700 border-2 border-primary-100 dark:border-cherry-800 min-h[110px] rounded-md"
            >
                <ul class="text-gray-700 rounded">
                    {!! view_render_event('unopim.admin.catalog.product.edit.more-actions.list.before', ['product' => $product]) !!}

                    @if ($hasTranslateAction)
                        @include('admin::catalog.products.edit.more-actions.translate-action')
                    @endif

                    @if ($hasDuplicateAction)
                        <li class="w-full">
                            <button
                                type="button"
                                class="w-full px-3 py-2 text-left hover:bg-gray-100 focus-visible:bg-gray-100 dark:hover:bg-cherry-800 dark:focus-visible:bg-cherry-800"
                                data-product-duplicate
                                @click="duplicateProduct"
                            >
                                <span class="icon-copy text-gray-700 dark:text-gray-300 w-full">
                                    @lang('admin::app.catalog.products.index.datagrid.copy')
                                </span>
                            </button>
                        </li>
                    @endif

                    @if ($hasDeleteAction)
                        <li class="w-full">
                            <button
                                type="button"
                                class="w-full px-3 py-2 text-left hover:bg-gray-100 focus-visible:bg-gray-100 dark:hover:bg-cherry-800 dark:focus-visible:bg-cherry-800"
                                data-product-delete
                                @click="deleteProduct"
                            >
                                <span class="icon-delete text-danger w-full">
                                    @lang('admin::app.catalog.products.index.datagrid.delete')
                                </span>
                            </button>
                        </li>
                    @endif

                    {!! view_render_event('unopim.admin.catalog.product.edit.more-actions.list.after', ['product' => $product]) !!}
                </ul>
            </div>
        </div>
    </script>
    <script type="module">
        app.component('v-custom-dropdown', {
            template: '#v-custom-dropdown-template',
            data() {
                return {
                    isOpen: false,

                    urls: @json($moreActionUrls),
                };
            },

            watch: {
                /**
                 * The side rail is stacked above the scope bar so its toggle stays visible; lift the
                 * bar while the menu is open so the menu and the translate modal inside it are not
                 * drawn under the rail or the page header.
                 */
                isOpen(open) {
                    const bar = this.$el.closest('.js-sticky-scope-bar');

                    if (bar) {
                        bar.style.zIndex = open ? '10000' : '';
                    }
                },
            },

            methods: {
                toggleDropdown() {
                    this.isOpen = ! this.isOpen;
                },

                closeDropdown(event) {
                    if (! this.$el.contains(event.target)) {
                        this.isOpen = false;
                    }
                },

                hideMenu() {
                    this.isOpen = false;
                },

                confirmLeave(proceed) {
                    if (typeof window.unopimConfirmUnsavedLeave === 'function') {
                        window.unopimConfirmUnsavedLeave(proceed);

                        return;
                    }

                    proceed();
                },

                duplicateProduct() {
                    this.hideMenu();

                    this.confirmLeave(() => {
                        this.$emitter.emit('open-confirm-modal', {
                            agree: () => {
                                this.$axios.post(this.urls.duplicate)
                                    .then((response) => this.$navigate(response.data.redirect_url))
                                    .catch((error) => this.$emitter.emit('add-flash', { type: 'error', message: error.response?.data?.message }));
                            },
                        });
                    });
                },

                deleteProduct() {
                    this.hideMenu();

                    this.confirmLeave(() => {
                        this.$emitter.emit('open-delete-modal', {
                            agree: () => {
                                this.$axios.delete(this.urls.delete)
                                    .then((response) => {
                                        this.$emitter.emit('add-flash', { type: 'success', message: response.data.message });

                                        this.$navigate(this.urls.index);
                                    })
                                    .catch((error) => this.$emitter.emit('add-flash', { type: 'error', message: error.response?.data?.message }));
                            },
                        });
                    });
                },
            },

            mounted() {
                document.addEventListener('click', this.closeDropdown);
            },

            beforeUnmount() {
                document.removeEventListener('click', this.closeDropdown);

                const bar = this.$el.closest('.js-sticky-scope-bar');

                if (bar) {
                    bar.style.zIndex = '';
                }
            },
        });
    </script>
@endPushOnce
@endif
