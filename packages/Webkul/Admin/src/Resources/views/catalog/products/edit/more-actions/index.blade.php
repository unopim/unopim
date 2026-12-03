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
                ref="toggle"
                class="flex gap-x-1 items-center px-2.5 py-1.5 border-2 border-transparent rounded-md font-semibold whitespace-nowrap cursor-pointer appearance-none transition-all hover:!bg-primary-50 dark:hover:!bg-cherry-900 text-gray-600 dark:!text-slate-50"
                :aria-expanded="isOpen ? 'true' : 'false'"
                @click="toggleDropdown"
                title="@lang('admin::app.catalog.products.edit.more-actions')"
            >
                @lang('admin::app.catalog.products.edit.more')

                <span class="icon-chevron-down text-2xl" aria-hidden="true"></span>
            </button>

            <teleport to="body">
                <div
                    v-if="isOpen"
                    ref="menu"
                    class="fixed w-36 bg-white dark:bg-cherry-900 shadow-lg z-[10001] text-gray-700 border-2 border-primary-100 dark:border-cherry-800 min-h[110px] rounded-md"
                    :style="menuStyle"
                >
                    <ul class="text-gray-700 rounded">
                        {!! view_render_event('unopim.admin.catalog.product.edit.more-actions.list.before', ['product' => $product]) !!}

                        @if ($hasTranslateAction)
                            @include('admin::catalog.products.edit.more-actions.translate-action')
                        @endif

                        @if ($hasDuplicateAction)
                            <li
                                class="w-full hover:bg-gray-100 dark:hover:bg-cherry-800 cursor-pointer px-3 py-2"
                                data-product-duplicate
                                @click="duplicateProduct"
                            >
                                <span class="icon-copy text-gray-700 dark:text-gray-300 w-full">
                                    @lang('admin::app.catalog.products.index.datagrid.copy')
                                </span>
                            </li>
                        @endif

                        @if ($hasDeleteAction)
                            <li
                                class="w-full hover:bg-gray-100 dark:hover:bg-cherry-800 cursor-pointer px-3 py-2"
                                data-product-delete
                                @click="deleteProduct"
                            >
                                <span class="icon-delete text-danger w-full">
                                    @lang('admin::app.catalog.products.index.datagrid.delete')
                                </span>
                            </li>
                        @endif

                        {!! view_render_event('unopim.admin.catalog.product.edit.more-actions.list.after', ['product' => $product]) !!}
                    </ul>
                </div>
            </teleport>
        </div>
    </script>
    <script type="module">
        app.component('v-custom-dropdown', {
            template: '#v-custom-dropdown-template',
            data() {
                return {
                    isOpen: false,

                    menuStyle: {},

                    urls: @json($moreActionUrls),
                };
            },
            methods: {
                /**
                 * The menu renders on the body so the sticky side rail beside the scope bar cannot cover it.
                 */
                toggleDropdown() {
                    this.isOpen = !this.isOpen;

                    if (this.isOpen) {
                        this.positionMenu();
                    }
                },

                positionMenu() {
                    const rect = this.$refs.toggle.getBoundingClientRect();

                    this.menuStyle = document.documentElement.dir === 'rtl'
                        ? { top: `${rect.bottom + 4}px`, left: `${rect.left}px` }
                        : { top: `${rect.bottom + 4}px`, right: `${window.innerWidth - rect.right}px` };
                },

                closeDropdown(event) {
                    if (! this.$el.contains(event.target) && ! this.$refs.menu?.contains(event.target)) {
                        this.isOpen = false;
                    }
                },

                repositionMenu() {
                    if (this.isOpen) {
                        this.positionMenu();
                    }
                },

                hideMenu() {
                    this.isOpen = false;
                },

                duplicateProduct() {
                    this.hideMenu();

                    this.$emitter.emit('open-confirm-modal', {
                        agree: () => {
                            this.$axios.post(this.urls.duplicate)
                                .then((response) => this.$navigate(response.data.redirect_url))
                                .catch((error) => this.$emitter.emit('add-flash', { type: 'error', message: error.response?.data?.message }));
                        },
                    });
                },

                deleteProduct() {
                    this.hideMenu();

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
                },
            },
            mounted() {
                document.addEventListener('click', this.closeDropdown);
                document.addEventListener('scroll', this.repositionMenu, { passive: true, capture: true });
                window.addEventListener('resize', this.repositionMenu, { passive: true });
            },
            beforeUnmount() {
                document.removeEventListener('click', this.closeDropdown);
                document.removeEventListener('scroll', this.repositionMenu, { capture: true });
                window.removeEventListener('resize', this.repositionMenu);
            },
        });
    </script>
@endPushOnce
@endif
