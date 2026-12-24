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
                    title="@lang('admin::app.components.modal.close')"
                    class="icon-cancel text-3xl cursor-pointer hover:bg-primary-50 dark:hover:bg-cherry-800 hover:rounded-md"
                    role="button"
                    tabindex="0"
                    aria-label="@lang('admin::app.components.modal.close')"
                    @click="toggle"
                    @keydown.enter.prevent="toggle"
                    @keydown.space.prevent="toggle"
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
                            role="dialog"
                            aria-modal="true"
                            tabindex="-1"
                            class="outline-none"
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
                    returnFocusTo: null,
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
                        this.rememberFocus();

                        this.$nextTick(() => {
                            this.checkOverflow();
                            this.observeContentChanges();
                            this.focusDialog();
                        });
                    } else {
                        this.cleanupObservers();
                        this.restoreFocus();
                    }
                },

                open() {
                    if (! this.isOpen) {
                        window.lockBodyScroll();

                        this.rememberFocus();
                    }

                    this.isOpen = true;

                    this.$emit('open', { isActive: this.isOpen });

                    this.$nextTick(() => {
                        this.checkOverflow();
                        this.observeContentChanges();
                        this.focusDialog();
                    });
                },

                close() {
                    const wasOpen = this.isOpen;

                    if (wasOpen) {
                        window.unlockBodyScroll();
                    }

                    this.isOpen = false;

                    this.cleanupObservers();

                    if (wasOpen) {
                        this.restoreFocus();
                    }

                    this.$emit('close', { isActive: this.isOpen });
                },

                rememberFocus() {
                    this.returnFocusTo = document.activeElement instanceof HTMLElement ? document.activeElement : null;
                },

                restoreFocus() {
                    const target = this.returnFocusTo;

                    this.returnFocusTo = null;

                    if (target && document.contains(target)) {
                        this.$nextTick(() => target.focus({ preventScroll: true }));
                    }
                },

                focusDialog() {
                    const dialog = this.$refs.modalContent;

                    if (dialog && ! dialog.contains(document.activeElement)) {
                        dialog.focus({ preventScroll: true });
                    }
                },

                focusableElements() {
                    const dialog = this.$refs.modalContent;

                    if (! dialog) {
                        return [];
                    }

                    return [...dialog.querySelectorAll('a[href], button, input, select, textarea, [tabindex]:not([tabindex="-1"]), [contenteditable="true"]')]
                        .filter((element) => ! element.disabled && element.getAttribute('type') !== 'hidden' && element.getClientRects().length > 0);
                },

                trapFocus(event) {
                    const dialog = this.$refs.modalContent;
                    const active = document.activeElement;
                    const owner = active?.closest('[aria-modal="true"]');

                    if (! dialog || (owner && owner !== dialog) || (! owner && dialog.querySelector('[aria-modal="true"]'))) {
                        return;
                    }

                    if (! dialog.contains(active) && active !== document.body) {
                        return;
                    }

                    const focusable = this.focusableElements();

                    if (! focusable.length) {
                        event.preventDefault();
                        dialog.focus({ preventScroll: true });

                        return;
                    }

                    const first = focusable[0];
                    const last = focusable[focusable.length - 1];

                    if (! dialog.contains(active) || active === dialog) {
                        event.preventDefault();
                        (event.shiftKey ? last : first).focus();
                    } else if (event.shiftKey && active === first) {
                        event.preventDefault();
                        last.focus();
                    } else if (! event.shiftKey && active === last) {
                        event.preventDefault();
                        first.focus();
                    }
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

                    if (event.key === 'Tab' && this.isOpen) {
                        this.trapFocus(event);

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
