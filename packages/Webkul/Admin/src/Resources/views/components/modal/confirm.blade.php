<v-modal-confirm ref="confirmModal"></v-modal-confirm>

@pushOnce('scripts')
    <script
        type="text/x-template"
        id="v-modal-confirm-template"
    >
        <div>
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
                    class="fixed inset-0 bg-gray-500 bg-opacity-50 transition-opacity z-[10050]"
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
                    class="fixed inset-0 z-[10050] transform transition overflow-y-auto"
                    v-if="isOpen"
                >
                    <div class="flex min-h-full items-end justify-center p-5 sm:items-center sm:p-0">
                        <div
                            ref="panel"
                            role="alertdialog"
                            aria-modal="true"
                            tabindex="-1"
                            @keydown.tab="keepFocusInside"
                            class="outline-none w-full max-w-[400px] z-[999] absolute left-1/2 top-1/2 rounded-lg bg-white dark:bg-cherry-800 box-shadow max-md:w-[90%] -translate-x-1/2 -translate-y-1/2"
                        >
                            <div class="flex justify-between items-center gap-2.5 px-4 py-3 border-b dark:border-cherry-700 text-lg text-gray-800 dark:text-white font-bold">
                                @{{ title }}
                            </div>

                            <div class="px-4 py-3 text-gray-600 dark:text-gray-300 text-left">
                                @{{ message }}
                            </div>

                            <div class="flex gap-2.5 justify-end px-4 py-2.5">
                                <button type="button" ref="disagreeButton" :class="options.btnDisagreeClass" @click="disagree">
                                    @{{ options.btnDisagree }}
                                </button>

                                <button type="button" :class="options.btnAgreeClass" @click="agree">
                                    @{{ options.btnAgree }}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </transition>
        </div>
    </script>

    <script type="module">
        app.component('v-modal-confirm', {
            template: '#v-modal-confirm-template',

            data() {
                return {
                    isOpen: false,

                    title: '',

                    message: '',

                    options: {
                        btnDisagree: '',
                        btnAgree: '',
                        btnAgreeClass: '',
                        btnDisagreeClass: '',
                    },

                    agreeCallback: null,

                    disagreeCallback: null,

                    returnFocusTo: null,
                };
            },

            created() {
                this.registerGlobalEvents();
            },

            beforeUnmount() {
                if (this.isOpen) {
                    window.unlockBodyScroll();
                }
            },

            methods: {
                open({
                    title = "@lang('admin::app.components.modal.confirm.title')",
                    message = "@lang('admin::app.components.modal.confirm.message')",
                    options = {
                        btnDisagree: "@lang('admin::app.components.modal.confirm.disagree-btn')",
                        btnAgree: "@lang('admin::app.components.modal.confirm.agree-btn')",
                        btnAgreeClass: 'primary-button',
                        btnDisagreeClass: 'transparent-button',
                    },
                    agree = () => {},
                    disagree = () => {},
                }) {
                    if (! this.isOpen) {
                        window.lockBodyScroll();

                        this.returnFocusTo = document.activeElement instanceof HTMLElement ? document.activeElement : null;
                    }

                    window.dispatchEvent(new CustomEvent('overlay:opened'));

                    this.isOpen = true;

                    this.title = title;

                    this.message = message;

                    this.options = options;

                    this.agreeCallback = agree;

                    this.disagreeCallback = disagree;

                    this.$nextTick(() => this.$refs.disagreeButton?.focus({ preventScroll: true }));
                },

                openDelete({
                    title = "@lang('admin::app.components.modal.delete.title')",
                    message = "@lang('admin::app.components.modal.delete.message')",
                    options = {
                        btnDisagree: "@lang('admin::app.components.modal.delete.disagree-btn')",
                        btnAgree: "@lang('admin::app.components.modal.delete.agree-btn')",
                        btnAgreeClass: 'danger-button',
                        btnDisagreeClass: 'transparent-button',
                    },
                    agree = () => {},
                    disagree = () => {},
                }) {
                    this.open({title, message, options, agree, disagree});
                },

                disagree() {
                    if (this.isOpen) {
                        window.unlockBodyScroll();
                    }

                    this.isOpen = false;

                    this.restoreFocus();

                    this.disagreeCallback();
                },

                agree() {
                    if (this.isOpen) {
                        window.unlockBodyScroll();
                    }

                    this.isOpen = false;

                    this.restoreFocus();

                    this.agreeCallback();
                },

                restoreFocus() {
                    const target = this.returnFocusTo;

                    this.returnFocusTo = null;

                    if (target && document.contains(target)) {
                        target.focus({ preventScroll: true });
                    }
                },

                keepFocusInside(event) {
                    const buttons = [...this.$refs.panel.querySelectorAll('button')];

                    if (! buttons.length) {
                        return;
                    }

                    const first = buttons[0];
                    const last = buttons[buttons.length - 1];

                    if (event.shiftKey && document.activeElement === first) {
                        event.preventDefault();
                        last.focus();
                    } else if (! event.shiftKey && document.activeElement === last) {
                        event.preventDefault();
                        first.focus();
                    } else if (document.activeElement === this.$refs.panel) {
                        event.preventDefault();
                        first.focus();
                    }
                },

                registerGlobalEvents() {
                    this.$emitter.on('open-confirm-modal', this.open);

                    this.$emitter.on('open-delete-modal', this.openDelete);
                },
            }
        });
    </script>
@endPushOnce
