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
        <div class="relative inline-block text-left">
            <button
                type="button"
                class="flex gap-x-1 items-center px-2.5 py-1.5 border-2 border-transparent rounded-md font-semibold whitespace-nowrap cursor-pointer appearance-none transition-all hover:!bg-primary-50 dark:hover:!bg-cherry-900 text-gray-600 dark:!text-slate-50"
                ref="toggle"
                :aria-expanded="isOpen ? 'true' : 'false'"
                @click="toggleDropdown"
                title="@lang('admin::app.catalog.products.edit.more-actions')"
            >
                @lang('admin::app.catalog.products.edit.more')

                <span class="icon-chevron-down text-2xl" aria-hidden="true"></span>
            </button>

            <Teleport to="#app">
            <div
                v-if="isOpen"
                ref="menu"
                class="fixed w-36 bg-white dark:bg-cherry-900 shadow-lg z-[10010] text-gray-700 border-2 border-primary-100 dark:border-cherry-800 rounded-md"
                :style="menuStyle"
                data-product-more-menu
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
            </Teleport>
        </div>
    </script>
    <script type="module">
        app.component('v-custom-dropdown', {
            template: '#v-custom-dropdown-template',
            provide() {
                return {
                    closeMoreActions: () => this.hideMenu(),
                };
            },
            data() {
                return {
                    isOpen: false,

                    menuStyle: {},

                    urls: @json($moreActionUrls),
                };
            },

            methods: {
                toggleDropdown() {
                    this.isOpen = ! this.isOpen;

                    if (this.isOpen) {
                        this.$nextTick(this.positionMenu);
                    }
                },

                /**
                 * Pin the menu under the toggle. It is teleported to the body so it opens above the
                 * side rail without lifting the sticky scope bar over the rail's collapse toggle.
                 */
                positionMenu() {
                    const toggle = this.$refs.toggle;

                    const menu = this.$refs.menu;

                    if (! this.isOpen || ! toggle || ! menu) {
                        return;
                    }

                    const anchor = toggle.getBoundingClientRect();

                    const left = document.dir === 'rtl' ? anchor.left : anchor.right - menu.offsetWidth;

                    this.menuStyle = {
                        top: `${anchor.bottom + 4}px`,
                        left: `${Math.max(8, Math.min(left, window.innerWidth - menu.offsetWidth - 8))}px`,
                    };
                },

                closeDropdown(event) {
                    if (! this.$el.contains(event.target) && ! this.$refs.menu?.contains(event.target)) {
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

                window.addEventListener('resize', this.positionMenu);

                window.addEventListener('scroll', this.positionMenu, true);
            },

            beforeUnmount() {
                document.removeEventListener('click', this.closeDropdown);

                window.removeEventListener('resize', this.positionMenu);

                window.removeEventListener('scroll', this.positionMenu, true);
            },
        });
    </script>
@endPushOnce
@endif
