@props(['wysiwyg' => false])

@unless ($wysiwyg)
    <span data-template-preview-toggle></span>
@endunless

@pushOnce('scripts')
    <style>
        .product-template-preview-wysiwyg .tox .tox-toolbar,
        .product-template-preview-wysiwyg .product-template-preview-output {
            padding-right: 3.25rem;
        }

        .product-template-preview-wysiwyg .product-template-preview-toggle {
            right: 1.25rem;
            z-index: 3;
        }

        .product-template-preview-output .rich-content-preview p {
            font-size: inherit;
            line-height: inherit !important;
        }
    </style>

    <script
        type="text/x-template"
        id="v-product-template-preview-template"
    >
        <div :class="{ 'product-template-preview-wysiwyg relative': wysiwyg }">
            <Teleport
                v-if="wysiwyg || toggleTarget"
                :to="toggleTarget"
                :disabled="wysiwyg"
            >
                <button
                    type="button"
                    class="product-template-preview-toggle inline-flex items-center justify-center rounded bg-primary-100 text-primary-700 hover:bg-primary-50 dark:bg-cherry-800 dark:text-slate-50 dark:hover:bg-cherry-700 cursor-pointer"
                    :class="wysiwyg ? 'absolute top-2.5 w-7 h-7' : 'w-5 h-5'"
                    :title="toggleTitle"
                    :aria-label="toggleTitle"
                    :aria-pressed="showRendered ? 'false' : 'true'"
                    @click="toggle"
                >
                    <span
                        class="leading-none"
                        :class="[showRendered ? 'icon-view' : 'icon-view-close', wysiwyg ? 'text-xl' : 'text-base']"
                    ></span>
                </button>
            </Teleport>

            <div
                ref="control"
                v-show="! showRendered || wysiwyg"
            >
                <slot></slot>
            </div>

            <template v-if="showRendered && ! wysiwyg">
                <div
                    class="product-template-preview-output w-full max-h-[50vh] overflow-y-auto py-2.5 px-3 border rounded-md text-sm text-gray-600 dark:text-gray-300 transition-all hover:border-gray-400 dark:bg-cherry-900 dark:hover:border-slate-300 dark:border-gray-600 cursor-pointer"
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
                        class="rich-content-preview break-words text-base leading-snug text-gray-900 dark:text-gray-200"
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

                wysiwyg: {
                    type: Boolean,
                    default: false,
                },
            },

            data() {
                return {
                    showRendered: this.templated && ! this.wysiwyg,

                    rawContent: null,

                    formElement: null,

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

                this.formElement = this.$el.closest('form');

                this.formElement?.addEventListener('submit', this.restoreBeforeSubmit, true);

                this.$emitter.on('unsaved-changes:reset', this.refreshRendered);

                if (this.showRendered) {
                    this.$nextTick(() => this.refresh());
                }
            },

            beforeUnmount() {
                this.formElement?.removeEventListener('submit', this.restoreBeforeSubmit, true);

                this.$emitter.off('unsaved-changes:reset', this.refreshRendered);
            },

            methods: {
                toggle() {
                    if (this.wysiwyg) {
                        this.toggleEditorPreview();

                        return;
                    }

                    if (this.showRendered) {
                        this.showRendered = false;

                        return;
                    }

                    this.showRendered = true;

                    this.refresh();
                },

                editorField() {
                    return this.$refs.control?.querySelector('textarea, input:not([type="hidden"])') ?? null;
                },

                editorInstance() {
                    const field = this.editorField();

                    return field ? window.tinymce?.get(field.id) ?? null : null;
                },

                toggleEditorPreview() {
                    const editor = this.editorInstance();

                    if (! editor) {
                        return;
                    }

                    if (this.showRendered) {
                        this.leaveEditorPreview();

                        return;
                    }

                    this.rawContent = editor.getContent();

                    this.showRendered = true;

                    this.refresh();
                },

                leaveEditorPreview() {
                    const editor = this.editorInstance();

                    if (editor) {
                        editor.mode.set('design');

                        editor.setContent(this.rawContent ?? '');
                    }

                    this.rawContent = null;

                    this.showRendered = false;
                },

                applyEditorPreview(output) {
                    const editor = this.editorInstance();

                    if (! editor) {
                        return;
                    }

                    let html = output ?? '';

                    if (typeof window.DOMPurify !== 'undefined') {
                        html = window.DOMPurify.sanitize(html, {
                            FORBID_TAGS: ['style'],
                            FORBID_ATTR: ['style', 'class'],
                        });
                    } else {
                        const container = document.createElement('div');

                        container.textContent = html;

                        html = container.innerHTML;
                    }

                    editor.setContent(html);

                    editor.mode.set('readonly');
                },

                restoreBeforeSubmit() {
                    if (this.wysiwyg && this.showRendered) {
                        this.leaveEditorPreview();
                    }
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
                    if (this.wysiwyg) {
                        if (this.showRendered) {
                            const editor = this.editorInstance();

                            editor?.mode.set('design');

                            this.rawContent = null;

                            this.showRendered = false;
                        }

                        return;
                    }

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

                    const payload = this.payload(form);

                    const field = this.editorField();

                    const editor = this.editorInstance();

                    if (editor && field?.name) {
                        payload.set(field.name, this.rawContent ?? editor.getContent());
                    }

                    this.$axios
                        .post(this.previewUrl, payload)
                        .then(({ data }) => {
                            if (request !== this.request) {
                                return;
                            }

                            if (this.wysiwyg) {
                                if (this.showRendered) {
                                    this.applyEditorPreview(data.output);
                                }

                                this.failed = false;

                                return;
                            }

                            this.output = data.output;

                            this.rich = data.rich_text === true;

                            this.errors = data.errors;

                            this.warnings = data.warnings;

                            this.failed = false;
                        })
                        .catch(() => {
                            if (request !== this.request) {
                                return;
                            }

                            this.failed = true;

                            if (this.wysiwyg && this.showRendered) {
                                this.leaveEditorPreview();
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
