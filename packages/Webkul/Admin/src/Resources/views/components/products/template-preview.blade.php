<span data-template-preview-toggle></span>

@pushOnce('scripts')
    <script
        type="text/x-template"
        id="v-product-template-preview-template"
    >
        <div>
            <Teleport
                v-if="toggleTarget"
                :to="toggleTarget"
            >
                <button
                    type="button"
                    class="inline-flex items-center gap-1 h-5 px-2 rounded-full bg-primary-100 text-primary-700 hover:bg-primary-50 dark:bg-cherry-800 dark:text-slate-50 dark:hover:bg-cherry-700 cursor-pointer"
                    :title="toggleTitle"
                    :aria-label="toggleTitle"
                    :aria-pressed="showRendered ? 'false' : 'true'"
                    @click="toggle"
                >
                    <span
                        class="text-base leading-none"
                        :class="showRendered ? 'icon-view' : 'icon-view-close'"
                    ></span>

                    @lang('admin::app.catalog.products.edit.templates.preview.label')
                </button>
            </Teleport>

            <div
                ref="control"
                v-show="! showRendered"
            >
                <slot></slot>
            </div>

            <template v-if="showRendered">
                <div
                    class="w-full max-h-[50vh] overflow-y-auto py-2.5 px-3 border rounded-md text-sm text-gray-600 dark:text-gray-300 transition-all hover:border-gray-400 dark:bg-cherry-900 dark:hover:border-slate-300 dark:border-gray-600 cursor-pointer"
                    @click="edit"
                >
                    <div
                        v-if="loading"
                        class="shimmer w-full h-5 rounded"
                    ></div>

                    <div
                        v-else-if="failed"
                        class="text-red-600 dark:text-red-400"
                    >
                        @lang('admin::app.catalog.products.edit.templates.preview.failed')
                    </div>

                    <div
                        v-else-if="output !== '' && richOutput !== null"
                        class="rich-content-preview break-words"
                        v-html="richOutput"
                    ></div>

                    <div
                        v-else-if="output !== ''"
                        class="whitespace-pre-wrap break-words"
                        v-text="output"
                    ></div>

                    <div
                        v-else
                        class="italic text-gray-500 dark:text-gray-400"
                    >
                        @lang('admin::app.catalog.products.edit.templates.preview.empty')
                    </div>
                </div>

                <ul
                    v-if="! loading && errors.length"
                    class="flex flex-col gap-1 mt-1"
                >
                    <li
                        v-for="(error, index) in errors"
                        :key="'error-' + index"
                        class="text-xs text-red-600 dark:text-red-400"
                        v-text="error"
                    ></li>
                </ul>

                <ul
                    v-if="! loading && warnings.length"
                    class="flex flex-col gap-1 mt-1"
                >
                    <li
                        v-for="(warning, index) in warnings"
                        :key="'warning-' + index"
                        class="text-xs text-amber-700 dark:text-amber-300"
                        v-text="warning"
                    ></li>
                </ul>
            </template>
        </div>
    </script>

    <script type="module">
        app.component('v-product-template-preview', {
            template: '#v-product-template-preview-template',

            props: {
                previewUrl: {
                    type: String,
                    required: true,
                },

                attribute: {
                    type: String,
                    required: true,
                },

                templated: {
                    type: Boolean,
                    default: false,
                },
            },

            data() {
                return {
                    showRendered: this.templated,

                    toggleTarget: null,

                    loading: false,

                    failed: false,

                    request: 0,

                    output: '',

                    rich: false,

                    errors: [],

                    warnings: [],
                };
            },

            computed: {
                toggleTitle() {
                    return this.showRendered
                        ? @json(trans('admin::app.catalog.products.edit.templates.preview.show-template'))
                        : @json(trans('admin::app.catalog.products.edit.templates.preview.show-rendered'));
                },

                richOutput() {
                    if (! this.rich || typeof window.DOMPurify === 'undefined') {
                        return null;
                    }

                    return window.DOMPurify.sanitize(this.output, {
                        FORBID_TAGS: ['style'],
                        FORBID_ATTR: ['style', 'class'],
                    });
                },
            },

            mounted() {
                this.toggleTarget = this.$refs.control
                    .closest('[data-control-group]')
                    ?.querySelector('[data-template-preview-toggle]') ?? null;

                if (this.showRendered) {
                    this.refresh();
                }

                this.$emitter.on('unsaved-changes:reset', this.refreshRendered);
            },

            beforeUnmount() {
                this.$emitter.off('unsaved-changes:reset', this.refreshRendered);
            },

            methods: {
                toggle() {
                    if (this.showRendered) {
                        this.showRendered = false;

                        return;
                    }

                    this.showRendered = true;

                    this.refresh();
                },

                edit() {
                    this.showRendered = false;

                    this.$nextTick(() => {
                        const control = this.$refs.control.querySelector('textarea, input:not([type="hidden"])');

                        const editor = control ? window.tinymce?.get(control.id) : null;

                        editor ? editor.focus() : control?.focus();
                    });
                },

                refreshRendered() {
                    if (this.showRendered) {
                        this.$nextTick(() => this.refresh());
                    }
                },

                refresh() {
                    const form = this.$el.closest('form');

                    if (! form) {
                        return;
                    }

                    const request = ++this.request;

                    this.loading = true;

                    this.$axios
                        .post(this.previewUrl, this.payload(form))
                        .then(({ data }) => {
                            if (request !== this.request) {
                                return;
                            }

                            this.output = data.output;

                            this.rich = data.rich_text === true;

                            this.errors = data.errors;

                            this.warnings = data.warnings;

                            this.failed = false;
                        })
                        .catch(() => {
                            if (request === this.request) {
                                this.failed = true;
                            }
                        })
                        .finally(() => {
                            if (request === this.request) {
                                this.loading = false;
                            }
                        });
                },

                payload(form) {
                    const payload = new FormData();

                    payload.append('attribute', this.attribute);

                    for (const [name, value] of new FormData(form)) {
                        if (name.startsWith('values[') && typeof value === 'string') {
                            payload.append(name, value);
                        }
                    }

                    return payload;
                },
            },
        });
    </script>
@endPushOnce
