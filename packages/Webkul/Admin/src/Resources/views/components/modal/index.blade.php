@props([
    'isActive'      => false,
    'noClass'       => false,
    'preventSubmit' => false,
])

<v-modal
    is-active="{{ $isActive }}"
    @if ($noClass)
        :no-class="true"
    @endif
    @if ($preventSubmit)
        :prevent-submit="true"
    @endif
    {{ $attributes }}
>
    @isset($toggle)
        <template v-slot:toggle>
            {{ $toggle }}
        </template>
    @endisset

    @isset($header)
        <template v-slot:header="{ toggle, isOpen }">
            <div {{ $header->attributes->merge(['class' => 'flex justify-between items-center gap-2.5 px-4 py-3 border-b dark:border-gray-800']) }}>
                {{ $header }}

                <span
                    title="@lang('admin::app.common.close')"
                    aria-label="@lang('admin::app.common.close')"
                    class="icon-cancel text-3xl  cursor-pointer hover:bg-primary-50 dark:hover:bg-cherry-800 hover:rounded-md"
                    @click="toggle"
                >
                </span>
            </div>
        </template>
    @endisset

    @isset($content)
        <template v-slot:content="{ toggle, isOpen }">
            <div {{ $content->attributes->merge(['class' => 'px-4 py-2.5 border-b dark:border-gray-800']) }}>
                {{ $content }}
            </div>
        </template>
    @endisset

    @isset($footer)
        <template v-slot:footer>
            <div {{ $footer->attributes->merge(['class' => 'flex justify-end px-4 py-2.5']) }}>
                {{ $footer }}
            </div>
        </template>
    @endisset
</v-modal>

@pushOnce('scripts')
    <script type="text/x-template" id="v-modal-template">
        <div>
            <div @click="toggle">
                <slot name="toggle">
                </slot>
            </div>

            <transition
                tag="div"
                name="modal-overlay"
                enter-class="ease-out duration-300"
                enter-from-class="opacity-0"
                enter-to-class="opacity-100"
                leave-class="ease-in duration-200"
                leave-from-class="opacity-100"
                leave-to-class="opacity-0"
            >
                <div
                    class="fixed inset-0 bg-gray-500 bg-opacity-50 transition-opacity z-[10001]"
                    v-show="isOpen"
                ></div>
            </transition>

            <transition
                tag="div"
                name="modal-content"
                enter-class="ease-out duration-300"
                enter-from-class="opacity-0 translate-y-4 md:translate-y-0 md:scale-95"
                enter-to-class="opacity-100 translate-y-0 md:scale-100"
                leave-class="ease-in duration-200"
                leave-from-class="opacity-100 translate-y-0 md:scale-100"
                leave-to-class="opacity-0 translate-y-4 md:translate-y-0 md:scale-95"
            >
                <div
                    class="fixed inset-0 z-[10002] transform transition overflow-y-auto"
                    data-unsaved-ignore
                    v-if="isOpen"
                >
                    <div :class="noClass ? '' : 'flex min-h-full items-end justify-center p-4 sm:items-center sm:p-0'">
                        <div
                            ref="modalContent"
                            :class="noClass
                                ? 'w-full h-full'
                                : ['w-full max-h-[96%] z-[999] absolute ltr:left-1/2 rtl:right-1/2 top-1/2 rounded-lg bg-white dark:bg-gray-900 box-shadow max-md:w-[90%] ltr:-translate-x-1/2 rtl:translate-x-1/2 -translate-y-1/2', modalSize, { 'overflow-y-auto': isOverflowing, 'overflow-hidden': clip }]"
                        >
                            <!-- Header Slot -->
                            <slot
                                name="header"
                                :toggle="toggle"
                                :isOpen="isOpen"
                            >
                            </slot>

                            <!-- Content Slot -->
                            <slot
                                name="content"
                                :toggle="toggle"
                                :isOpen="isOpen"
                            ></slot>
                            
                            <!-- Footer Slot -->
                            <slot name="footer"></slot>
                        </div>
                    </div>
                </div>
            </transition>
        </div>
    </script>

    <script type="module">
        app.component('v-modal', {
            template: '#v-modal-template',

            props: ['isActive', 'type', 'clip', 'noClass', 'preventSubmit'],

            data() {
                return {
                    isOpen: this.isActive,
                    isOverflowing: false,
                    modalType: this.type,
                    resizeObserver: null,
                    mutationObserver: null,
                    sizeMap: {
                        small: "max-w-[400px]",
                        medium: "max-w-[568px]",
                        large: "max-w-[900px]",
                        full: "max-w-[calc(100vw-100px)]"
                    }
                };
            },

            computed: {
                modalSize() {
                    return this.sizeMap[this.modalType] || this.sizeMap.medium;
                }
            },

            mounted() {
                this.$emitter.on('modal-size-change', (size) => {
                    this.modalType = size;

                    this.$nextTick(() => {
                        this.checkOverflow();
                    });
                });

                this._onWindowResize = () => {
                    if (this.isOpen) {
                        this.checkOverflow();
                    }
                };

                window.addEventListener('resize', this._onWindowResize);
                window.addEventListener('orientationchange', this._onWindowResize);
                window.addEventListener('keydown', this.handleKeydown);
            },

            beforeUnmount() {
                if (this.isOpen) {
                    window.unlockBodyScroll();
                }

                this.cleanupObservers();

                if (this._onWindowResize) {
                    window.removeEventListener('resize', this._onWindowResize);
                    window.removeEventListener('orientationchange', this._onWindowResize);
                }

                window.removeEventListener('keydown', this.handleKeydown);
            },

            methods: {
                toggle() {
                    this.isOpen = ! this.isOpen;

                    if (this.isOpen) {
                        window.lockBodyScroll();
                    } else {
                        window.unlockBodyScroll();
                    }

                    this.$emit('toggle', { isActive: this.isOpen });

                    if (this.isOpen) {
                        this.$nextTick(() => {
                            this.checkOverflow();
                            this.observeContentChanges();
                        });
                    } else {
                        this.cleanupObservers();
                    }
                },

                open() {
                    if (! this.isOpen) {
                        window.lockBodyScroll();
                    }

                    this.isOpen = true;

                    this.$emit('open', { isActive: this.isOpen });

                    this.$nextTick(() => {
                        this.checkOverflow();
                        this.observeContentChanges();
                    });
                },

                close() {
                    if (this.isOpen) {
                        window.unlockBodyScroll();
                    }

                    this.isOpen = false;

                    this.cleanupObservers();

                    this.$emit('close', { isActive: this.isOpen });
                },

                checkOverflow() {
                    const el = this.$refs.modalContent;

                    if (el) {
                        this.isOverflowing = el.scrollHeight > window.innerHeight * 0.96;
                    }
                },

                observeContentChanges() {
                    const el = this.$refs.modalContent;

                    if (! el) {
                        return;
                    }

                    this.cleanupObservers();

                    if (window.ResizeObserver) {
                        this.resizeObserver = new ResizeObserver(() => {
                            this.checkOverflow();
                        });

                        this.resizeObserver.observe(el);
                    }

                    this.mutationObserver = new MutationObserver(() => {
                        this.checkOverflow();
                    });

                    this.mutationObserver.observe(el, {
                        childList: true,
                        subtree: true,
                        characterData: true,
                    });
                },

                cleanupObservers() {
                    if (this.resizeObserver) {
                        this.resizeObserver.disconnect();
                        this.resizeObserver = null;
                    }

                    if (this.mutationObserver) {
                        this.mutationObserver.disconnect();
                        this.mutationObserver = null;
                    }
                },

                handleKeydown(event) {
                    if (event.key === 'Escape' && this.isOpen) {
                        event.preventDefault();
                        this.close();

                        return;
                    }

                    if (event.key === 'Enter' && this.isOpen && this.preventSubmit) {
                        event.preventDefault();
                    }
                },
            }
        });
    </script>
@endPushOnce
