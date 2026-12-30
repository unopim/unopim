<x-admin::layouts>
    <x-slot:title>
        @lang('admin::app.settings.data-transfer.exports.create.title')
    </x-slot>

    {!! view_render_event('unopim.admin.settings.data_transfer.exports.create.before') !!}

    <v-export-profile></v-export-profile>

    @pushOnce('scripts')
        <script type="text/x-template" id="v-export-profile-template">
            <x-admin::form
                ajax
                :action="route('admin.settings.data_transfer.exports.store')"
                enctype="multipart/form-data"
                ref="exportCreateForm"
            >
                {!! view_render_event('unopim.admin.settings.data_transfer.exports.create.create_form_controls.before') !!}

                <x-admin::page-header :title="trans('admin::app.settings.data-transfer.exports.create.title')">
                    <x-slot:actions>
                        <a
                            href="{{ route('admin.settings.data_transfer.exports.index') }}"
                            class="transparent-button"
                        >
                            @lang('admin::app.settings.data-transfer.exports.create.back-btn')
                        </a>

                        <button type="submit" class="primary-button">
                            @lang('admin::app.settings.data-transfer.exports.create.save-btn')
                        </button>
                    </x-slot>
                </x-admin::page-header>

                <div class="flex gap-2.5 mt-3.5 max-xl:flex-wrap">
                    <div class="flex flex-col gap-2 flex-1 max-xl:flex-auto">
                        {!! view_render_event('unopim.admin.settings.data_transfer.exports.create.card.general.before') !!}

                        <div class="p-4 bg-white dark:bg-cherry-900 rounded box-shadow">
                            <p class="text-base text-gray-800 dark:text-white font-semibold mb-4">
                                @lang('admin::app.settings.data-transfer.exports.create.general')
                            </p>

                            <div class="grid grid-cols-2 max-sm:grid-cols-1 gap-x-5">
                                <x-admin::form.control-group>
                                    <x-admin::form.control-group.label class="required">
                                        @lang('admin::app.settings.data-transfer.exports.create.code')
                                    </x-admin::form.control-group.label>

                                    <x-admin::form.control-group.control
                                        type="text"
                                        name="code"
                                        :value="old('code')"
                                        rules="required"
                                        :label="trans('admin::app.settings.data-transfer.exports.create.code')"
                                        :placeholder="trans('admin::app.settings.data-transfer.exports.create.code')"
                                    />

                                    <x-admin::form.control-group.error control-name="code" />
                                </x-admin::form.control-group>

                                <x-admin::form.control-group>
                                    <x-admin::form.control-group.label class="required">
                                        @lang('admin::app.settings.data-transfer.exports.create.type')
                                    </x-admin::form.control-group.label>

                                    @php
                                        $options = [];
                                        foreach ($exporterConfig as $index => $export) {
                                            $options[] = ['id' => $index, 'label' => trans($export['title'])];
                                        }
                                        $optionsJson = json_encode($options);
                                    @endphp

                                    <x-admin::form.control-group.control
                                        type="select"
                                        name="entity_type"
                                        id="export-type"
                                        :value="old('entity_type')"
                                        v-model="entityType"
                                        ref="exportType"
                                        rules="required"
                                        :label="trans('admin::app.settings.data-transfer.exports.create.type')"
                                        :options="$optionsJson"
                                        track-by="id"
                                        label-by="label"
                                    >
                                    </x-admin::form.control-group.control>

                                    <x-admin::form.control-group.error control-name="entity_type" />
                                </x-admin::form.control-group>
                            </div>
                        </div>
                        {!! view_render_event('unopim.admin.settings.data_transfer.exports.create.card.general.after') !!}

                        {!! view_render_event('unopim.admin.settings.data_transfer.exports.create.card.scope.before') !!}

                        <div
                            v-if="hasScopeFilters"
                            class="p-4 bg-white dark:bg-cherry-900 rounded box-shadow"
                        >
                            <p class="text-base text-gray-800 dark:text-white font-semibold mb-4">
                                @lang('admin::app.settings.data-transfer.exports.create.scope-filters')
                            </p>

                            <x-admin::data-transfer.filter-fields
                                ::entity-type="entityType"
                                :exporter-config="$exporterConfig"
                                only="channels,locales,currencies,attributes"
                                grid-class="grid grid-cols-1"
                            />
                        </div>

                        {!! view_render_event('unopim.admin.settings.data_transfer.exports.create.card.scope.after') !!}

                        <div
                            v-if="hasOtherFilters"
                            class="p-4 bg-white dark:bg-cherry-900 rounded box-shadow"
                        >
                            <p class="text-base text-gray-800 dark:text-white font-semibold mb-4">
                                @lang('admin::app.settings.data-transfer.exports.create.filters')
                            </p>

                            <x-admin::data-transfer.filter-fields
                                ::entity-type="entityType"
                                :exporter-config="$exporterConfig"
                                :except="\Webkul\DataTransfer\Helpers\ExportFilterFields::knownList()"
                                grid-class="grid grid-cols-2 max-sm:grid-cols-1 gap-x-5"
                            />
                        </div>

                        <div
                            v-if="hasProductFilters"
                            class="p-4 bg-white dark:bg-cherry-900 rounded box-shadow"
                        >
                            <p class="text-base text-gray-800 dark:text-white font-semibold mb-4">
                                @lang('admin::app.settings.data-transfer.exports.create.product-filters')
                            </p>

                            <x-admin::data-transfer.filter-fields
                                ::entity-type="entityType"
                                :exporter-config="$exporterConfig"
                                only="attribute_families,status"
                                grid-class="grid grid-cols-2 max-sm:grid-cols-1 gap-x-5"
                            />

                            <x-admin::data-transfer.filter-fields
                                ::entity-type="entityType"
                                :exporter-config="$exporterConfig"
                                only="completeness,time_condition,time_value,time_date,time_date_end"
                                grid-class="grid grid-cols-2 max-sm:grid-cols-1 gap-x-5"
                            />

                            <template v-if="supportsCategories">
                                <x-admin::data-transfer.category-tree
                                    ::info="filterFields.find(field => field.name === 'categories')?.info"
                                    :label="trans('data_transfer::app.exporters.products.filters.categories')"
                                    :value="old('filters.categories') ?? []"
                                />
                            </template>

                            <x-admin::data-transfer.filter-fields
                                ::entity-type="entityType"
                                :exporter-config="$exporterConfig"
                                only="sku"
                                grid-class="grid grid-cols-1"
                            />
                        </div>

                        <template v-if="supportsConditions">
                            <div class="p-4 bg-white dark:bg-cherry-900 rounded box-shadow">
                                <p class="text-base text-gray-800 dark:text-white font-semibold mb-4">
                                    @lang('admin::app.settings.data-transfer.exports.create.attribute-conditions')
                                </p>

                                <x-admin::data-transfer.filter-fields
                                    ::entity-type="entityType"
                                    :exporter-config="$exporterConfig"
                                    only="custom_attributes"
                                    grid-class="grid grid-cols-1"
                                />
                            </div>
                        </template>
                    </div>

                    <div class="flex flex-col gap-2 w-[360px] max-w-full max-sm:w-full">
                        {!! view_render_event('unopim.admin.settings.data_transfer.exports.create.card.accordion.filters.befor') !!}

                        <div
                            v-if="hasOutputFields"
                            class="p-4 bg-white dark:bg-cherry-900 rounded box-shadow"
                        >
                            <p class="text-base text-gray-800 dark:text-white font-semibold mb-4">
                                @lang('admin::app.settings.data-transfer.exports.create.output')
                            </p>

                            {!! view_render_event('unopim.admin.settings.data_transfer.exports.create.card.accordion.filters.output.before') !!}
                            <x-admin::data-transfer.filter-fields
                                ::entity-type="entityType"
                                :exporter-config="$exporterConfig"
                                only="file_format,with_media,with_associations,header_row,use_labels,date_format,file_path"
                            />
                            {!! view_render_event('unopim.admin.settings.data_transfer.exports.create.card.accordion.filters.output.after') !!}
                        </div>

                        {!! view_render_event('unopim.admin.settings.data_transfer.exports.create.card.accordion.filters.after') !!}

                        {!! view_render_event('unopim.admin.settings.data_transfer.exports.create.card.accordion.settings.before') !!}

                        <div
                            v-if="selectedFileFormat == 'Csv'"
                            class="p-4 bg-white dark:bg-cherry-900 rounded box-shadow"
                        >
                            <p class="text-base text-gray-800 dark:text-white font-semibold mb-4">
                                @lang('admin::app.settings.data-transfer.exports.create.format-settings')
                            </p>

                            <x-admin::form.control-group>
                                <x-admin::form.control-group.label class="required">
                                    @lang('admin::app.settings.data-transfer.exports.create.field-separator')
                                </x-admin::form.control-group.label>

                                <x-admin::form.control-group.control
                                    type="text"
                                    name="field_separator"
                                    rules="required"
                                    :value="old('field_separator') ?? ','"
                                    :label="trans('admin::app.settings.data-transfer.exports.create.field-separator')"
                                    :placeholder="trans('admin::app.settings.data-transfer.exports.create.field-separator')"
                                />

                                <x-admin::form.control-group.error control-name="field_separator" />
                            </x-admin::form.control-group>
                        </div>

                        {!! view_render_event('unopim.admin.settings.data_transfer.exports.create.card.accordion.settings.after') !!}
                    </div>
                </div>

                {!! view_render_event('unopim.admin.settings.data_transfer.exports.create.create_form_controls.after') !!}
            </x-admin::form>
        </script>

        <script type="module">
            @php
                $defaultEntityType = isset($exporterConfig['categories']) ? 'categories' : array_key_first($exporterConfig);

                $selectedEntityType = old('entity_type', $defaultEntityType);

                if (! isset($exporterConfig[$selectedEntityType]['filters']['fields'])) {
                    $selectedEntityType = $defaultEntityType;
                }

                $setsKey = app(\Webkul\Admin\Fields\FieldConfig::class)->payload($exporterConfig)['key'];
            @endphp

            app.component('v-export-profile', {
                template: '#v-export-profile-template',

                data() {
                    const setsKey = @json($setsKey);

                    return {
                        fileFormat: 'Csv',
                        selectedFileFormat: "{{ old('filters.file_format') ?? null }}",
                        entityType: "{{ $selectedEntityType }}",
                        setsKey,
                        filterFields: (window.unopim?.fieldSets?.[setsKey] ?? {})[@json($selectedEntityType)] ?? [],
                    };
                },

                mounted() {
                    this.$emitter.on('filter-value-changed', this.handleFilterValues);
                },

                computed: {
                    hasScopeFilters() {
                        return this.filterFields.some(field => ['channels', 'locales', 'currencies', 'attributes'].includes(field.name));
                    },

                    hasProductFilters() {
                        return this.filterFields.some(field => ['attribute_families', 'categories', 'completeness', 'time_condition', 'status', 'sku'].includes(field.name));
                    },

                    hasOutputFields() {
                        return this.filterFields.some(field => ['file_format', 'with_media', 'with_associations', 'header_row', 'use_labels', 'date_format', 'file_path'].includes(field.name));
                    },

                    hasOtherFilters() {
                        const known = @json(\Webkul\DataTransfer\Helpers\ExportFilterFields::KNOWN);

                        const genericTypes = @json(\Webkul\DataTransfer\Helpers\ExportFilterFields::genericCardTypes($exporterConfig));

                        return genericTypes.includes(this.entityType) && this.filterFields.some(field => ! known.includes(field.name));
                    },

                    supportsConditions() {
                        return this.filterFields.some(field => field.name === 'custom_attributes');
                    },

                    supportsCategories() {
                        return this.filterFields.some(field => field.name === 'categories');
                    },
                },

                watch: {
                    entityType(value) {
                        let configKey = this.parseValue(value)?.id;

                        if (! configKey) {
                            return;
                        }

                        this.filterFields = this.fieldsFor(configKey);

                        this.$emitter.emit('entity-type-changed', value);

                        const form = this.$refs.exportCreateForm;

                        const filters = this.retainedFilters(form.values);

                        this.selectedFileFormat = filters.file_format ?? '';

                        form.resetForm({
                            values: {
                                ...this.withoutFilters(form.values),
                                ...Object.fromEntries(Object.entries(filters).map(([name, value]) => [`filters[${name}]`, value])),
                            },
                            errors: this.withoutFilters(form.errors),
                        });

                        this.$emitter.emit('filter-values-reset', filters);
                    },
                },

                methods: {
                    filterName(key) {
                        return key.match(/^filters\[(.+)\]$/)?.[1] ?? null;
                    },

                    withoutFilters(entries) {
                        return Object.fromEntries(
                            Object.entries(entries ?? {}).filter(([key]) => key !== 'filters' && ! this.filterName(key))
                        );
                    },

                    retainedFilters(values) {
                        const retained = {};

                        for (const [key, value] of Object.entries(values ?? {})) {
                            const name = this.filterName(key);

                            const field = this.filterFields.find(candidate => candidate.name === name);

                            if (field && this.acceptsValue(field, value)) {
                                retained[name] = value;
                            }
                        }

                        return retained;
                    },

                    acceptsValue(field, value) {
                        const values = Array.isArray(value) ? value : [value];

                        if (! values.length || values.some(item => item === null || item === undefined || item === '')) {
                            return false;
                        }

                        if (! Array.isArray(field.options) || ! field.options.length) {
                            return true;
                        }

                        const allowed = field.options.map(option => String(option.value));

                        return values.every(item => allowed.includes(String(item)));
                    },

                    fieldsFor(entityType) {
                        return (window.unopim?.fieldSets?.[this.setsKey] ?? {})[entityType] ?? [];
                    },

                    parseValue(value) {
                        try {
                            return value ? JSON.parse(value) : null;
                        } catch (error) {
                            return value;
                        }
                    },

                    handleFilterValues(changed) {
                        if ('file_format' == changed.filterName) {
                            this.selectedFileFormat = changed.value;
                        }
                    },

                    onAjaxSubmit(...args) {
                        return this.$root.onAjaxSubmit(...args);
                    },

                    onInvalidSubmit(...args) {
                        return this.$root.onInvalidSubmit(...args);
                    },
                },
            })
        </script>
    @endPushOnce
</x-admin::layouts>
