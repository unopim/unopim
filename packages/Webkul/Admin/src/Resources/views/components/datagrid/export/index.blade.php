<v-datagrid-export {{ $attributes }}>
    <div class="transparent-button ">
        @lang('admin::app.export.export')
    </div>
</v-datagrid-export>

@pushOnce('scripts')
    <script
        type="text/x-template"
        id="v-datagrid-export-template"
    >
        <div>
            <!-- Modal Component -->
            <x-admin::modal ref="exportModal">
                <!-- Modal Toggle -->
                <x-slot:toggle>
                    <button class="transparent-button">
                        <span class="icon-export  text-2xl text-primary-700"></span>
                        @lang('admin::app.export.export')
                    </button>
                </x-slot>

                <!-- Modal Header -->
                <x-slot:header>
                    <p class="text-lg text-gray-800 dark:text-white font-bold">
                        @lang('admin::app.export.download')
                    </p>
                </x-slot>

                @php
                    $supportedType = app(\Webkul\DataTransfer\Services\JobTypeGate::class)->visible('quick_exporters');
                    $options = [];

                    foreach ($supportedType as $type => $value) {
                        $options[] = [
                            'id'    => $type,
                            'label' => trans($value['title'])
                        ];

                        if (! empty($value['route'])) {
                            $supportedType[$type]['route'] = route($value['route']);
                        }
                    }
                @endphp

                <!-- Modal Content -->
                <x-slot:content>
                    <x-admin::form action="">
                        <x-admin::form.control-group>
                            <x-admin::form.control-group.control
                                type="select"
                                id="format"
                                name="format"
                                :label="trans('admin::app.settings.data-transfer.exports.export.file-format')"
                                :value="old('format')"
                                v-model="format"
                                ::options="JSON.stringify(formatOptions)"
                                track-by="id"
                                label-by="label"
                            >
                            </x-admin::form.control-group.control>
                        </x-admin::form.control-group>
                        <x-admin::form.control-group v-if="profileAction">
                            <x-admin::form.control-group.label for="quick-export-profile">
                                @lang('admin::app.settings.data-transfer.exports.export.profile')
                            </x-admin::form.control-group.label>
                            <x-admin::form.control-group.control
                                type="select"
                                id="quick-export-profile"
                                name="quick_export_profile"
                                v-model="profile"
                                ::options="JSON.stringify(profileAction.options)"
                                track-by="value"
                                label-by="label"
                                :label="trans('admin::app.settings.data-transfer.exports.export.profile')"
                            />
                        </x-admin::form.control-group>
                        <x-admin::form.control-group v-if="!profileAction && !['csv', 'xls', 'xlsx'].includes(format) && format" class="!mb-0">
                            <x-admin::form.control-group.label>
                                @lang('admin::app.export.with-media')
                            </x-admin::form.control-group.label>
                            <input
                                type="hidden"
                                name="with_media"
                                value="0" />

                            <x-admin::form.control-group.control
                                type="switch"
                                name="with_media"
                                value="1"
                                v-model="with_media"/>
                        </x-admin::form.control-group>
                    </x-admin::form>
                </x-slot>

                <!-- Modal Footer -->
                <x-slot:footer>
                    <button
                        type="button"
                        class="primary-button"
                        @click="download"
                        :disabled="!format || submitting || (profileAction && (!selectedProfile || !hasSelection))"
                    >
                        @lang('admin::app.export.export')
                    </button>
                </x-slot>
            </x-admin::modal>
        </div>
    </script>

    <script type="module">
        app.component('v-datagrid-export', {
            template: '#v-datagrid-export-template',

            props: ['src', 'queueSrc'],

            data() {
                return {
                    format: 'xls',
                    profile: null,
                    submitting: false,

                    available: null,

                    applied: null,

                    resolveSelection: null,

                    supportedTypes: @json($supportedType),

                    routes: {},

                    with_media: false,
                };
            },

            computed: {
                profileActions() {
                    return (this.available?.massActions ?? []).filter(action => action.quickExportLabel && action.options?.length);
                },

                formatOptions() {
                    return [...@js($options), ...this.profileActions.map(action => ({
                        id: action.url,
                        label: action.quickExportLabel,
                    }))];
                },

                profileAction() {
                    return this.profileActions.find(action => action.url === this.format);
                },

                selectedProfile() {
                    const value = this.parseValue(this.profile)?.value ?? this.profile;
                    return this.profileAction?.options.find(option => String(option.value) === String(value));
                },

                hasSelection() {
                    const selection = this.applied?.massActions;
                    return selection?.meta.allMatching || selection?.indices.length > 0;
                },
            },

            mounted() {
                this.registerEvents();
                this.routes = Object.keys(this.supportedTypes)
                    .filter(key => !["csv", "xls", "xlsx"].includes(key)) // Exclude unwanted keys
                    .reduce((obj, key) => {
                        obj[key] = this.supportedTypes[key]?.route ?? []; // Use optional chaining
                        return obj;
                    }, {});
            },

            beforeUnmount() {
                this.$emitter.off('change-datagrid', this.updateProperties);
            },

            watch: {
                format(value) {
                    this.format = this.parseValue(value)?.id ?? this.format;
                    this.profile = null;
                }
            },

            methods: {
                registerEvents() {
                    this.$emitter.on('change-datagrid', this.updateProperties);
                },

                updateProperties({ available, applied, resolveSelection }) {
                    this.available = available;

                    this.applied = applied;

                    this.resolveSelection = resolveSelection ?? null;
                },

                /**
                 * Built-in formats export "all matching" on the queue from the grid's filters; any other
                 * format receives the resolved id list.
                 */
                async submitProfile() {
                    if (!this.selectedProfile || !this.hasSelection || this.submitting) return;
                    this.submitting = true;

                    try {
                        const value = this.selectedProfile.value;
                        const action = this.profileAction;
                        const selection = await this.resolveSelection(action);
                        const { data } = await this.$axios.post(action.url, { ...selection, value });
                        this.$refs.exportModal.toggle();
                        this.$emitter.emit('add-flash', { type: 'success', message: data.message });
                        if (data.redirect) this.$navigate(data.redirect);
                    } catch (error) {
                        this.$emitter.emit('add-flash', { type: 'error', message: error.response?.data?.message ?? error.message });
                    } finally {
                        this.submitting = false;
                    }
                },

                download() {
                    if (this.profileAction) {
                        this.submitProfile();
                        return;
                    }

                    if (this.resolveSelection && this.available?.records?.length) {
                        const queueable = !! this.queueSrc && ['csv', 'xls', 'xlsx'].includes(this.format);

                        this.resolveSelection({ supportsSelectAll: queueable, warnTruncation: true })
                            .then(selection => selection.select_all ? this.queue(selection) : this.export(selection.indices));

                        return;
                    }

                    this.export(this?.applied?.massActions?.indices);
                },

                queue(selection) {
                    this.$axios
                        .post(this.queueSrc, { ...selection, format: this.format })
                        .then(response => {
                            this.$emitter.emit('add-flash', { type: 'success', message: response.data.message });
                        })
                        .catch(error => {
                            this.$emitter.emit('add-flash', {
                                type: 'error',
                                message: error?.response?.data?.message || '@lang('admin::app.export.error')',
                            });
                        })
                        .finally(() => {
                            this.$refs.exportModal.toggle();
                        });
                },

                export(productIds) {
                    if (! this.available?.records?.length) {
                        this.$emitter.emit('add-flash', { type: 'warning', message: '@lang('admin::app.export.no-records')' });

                        this.$refs.exportModal.toggle();
                    } else {
                        const withMedia = this.with_media || 0;

                        let params = {
                            export: 1,

                            format: this.format,

                            sort: {},

                            with_media: withMedia,

                            productIds: productIds,

                            filters: {},

                            pagination: {
                                page: this?.applied?.pagination?.page ?? 1,
                                per_page: this?.applied?.pagination?.perPage ?? 10,
                            },
                        };

                        if (
                            this.applied.sort.column &&
                            this.applied.sort.order
                        ) {
                            params.sort = this.applied.sort;
                        }

                        this.applied.filters.columns.forEach(column => {
                            params.filters[column.index] = column.value;
                        });

                        let types = ['csv', 'xls', 'xlsx'];

                        if (types.includes(this.format)) {
                            this.$axios
                                .post(this.src, this.requestBody(params), { responseType: 'blob' })
                                .then((response) => {
                                    const url = window.URL.createObjectURL(new Blob([response.data]));

                                    /**
                                     * Get the filename from header
                                     */
                                    const contentDisposition = response.headers.get('Content-Disposition');

                                    const filename = contentDisposition ?
                                        contentDisposition.split('filename=')[1].replace(/["']/g, '') :
                                        (Math.random() + 1).toString(36).substring(7) + '.' + this.format;

                                    /**
                                     * Link generation.
                                     */
                                    const link = document.createElement('a');
                                    link.href = url;
                                    link.setAttribute('download', filename);

                                    /**
                                     * Adding a link to a document, clicking on the link, and then removing the link.
                                     */
                                    document.body.appendChild(link);
                                    link.click();
                                    document.body.removeChild(link);

                                    this.$refs.exportModal.toggle();
                                });
                        } else {
                            if (! params?.productIds?.length) {
                                this.$emitter.emit('add-flash', {
                                    type: 'warning',
                                    message: '@lang('admin::app.export.product-not-selected')'});
                                this.$refs.exportModal.toggle();

                                return;
                            }
                            const formatType = this.format;

                            this.$axios
                                .post(this.routes[this.format], {
                                    params
                                })
                                .then((response) => {
                                    this.$emitter.emit('add-flash', {
                                        type: 'success',
                                        message: response?.data?.message || '@lang('admin::app.export.export-success')',
                                    });
                                })
                                .catch((error) => {
                                    this.$emitter.emit('add-flash', {
                                        type: 'warning',
                                        message: error?.response?.data?.error || '@lang('admin::app.export.error')',
                                    });
                                })
                                .finally(() => {
                                    this.$refs.exportModal.toggle();
                                });
                        }
                    }
                },

                /**
                 * The id list goes in a POST body, as a long selection does not fit in a URL. In a JSON
                 * body the grid rejects an empty sort and treats an empty filter as matching nothing,
                 * so both are dropped the way a query string would drop them.
                 */
                requestBody(params) {
                    const { sort, filters, ...body } = params;

                    const appliedFilters = Object.fromEntries(
                        Object.entries(filters).filter(([, value]) => ! Array.isArray(value) || value.length)
                    );

                    return {
                        ...body,
                        ...(Object.keys(sort).length ? { sort } : {}),
                        ...(Object.keys(appliedFilters).length ? { filters: appliedFilters } : {}),
                    };
                },

                parseValue(value) {
                    try {
                        return value ? JSON.parse(value) : null;
                    } catch (error) {
                        return null;
                    }
                }
            },
        });
    </script>
@endPushOnce
