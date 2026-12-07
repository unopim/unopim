<x-admin::layouts.with-history>
    <x-slot:entityName>
        Measurement
    </x-slot:entityName>

    <x-slot:title>
        @lang('measurement::app.measurement.edit.measurement_edit')
    </x-slot:title>

    <x-slot:pageHeader>
        <x-admin::layouts.edit-page-header
            :title="trans('measurement::app.measurement.edit.measurement_edit').' | '.trans('measurement::app.measurement.edit.name').': '.$family->name"
            :back-url="route('admin.measurement.families.index')"
            :back-label="trans('measurement::app.measurement.edit.back')"
            :save-label="bouncer()->hasPermission('catalog.measurements.families.edit') ? trans('measurement::app.measurement.edit.save') : null"
            form="measurement_family_edit_form"
            :sticky="false"
        />
    </x-slot>

    <x-admin::form
        id="measurement_family_edit_form"
        method="PUT"
        action="{{ route('admin.measurement.families.update', $family->id) }}"
        :ajax="true"
    >
        <div class="mt-3.5 flex gap-2.5 max-xl:flex-wrap">
            <div class="left-column flex flex-1 flex-col gap-2 max-xl:flex-auto">
                <div class="relative rounded bg-white p-4 box-shadow dark:bg-cherry-900">
                    <p class="mb-4 text-base font-semibold text-gray-800 dark:text-white">
                        @lang('measurement::app.measurement.edit.general')
                    </p>

                    <x-admin::form.control-group>
                        <x-admin::form.control-group.label class="required">
                            @lang('measurement::app.measurement.edit.code')
                        </x-admin::form.control-group.label>

                        <x-admin::form.control-group.control
                            type="text"
                            name="code"
                            value="{{ old('code', $family->code) }}"
                            rules="required"
                            :placeholder="trans('measurement::app.measurement.index.enter_code')"
                            disabled
                        />

                        <x-admin::form.control-group.error control-name="code" />
                    </x-admin::form.control-group>

                    <div>
                        <div class="flex items-center justify-between p-1.5">
                            <p class="mb-4 text-base font-semibold text-gray-800 dark:text-white">
                                @lang('measurement::app.measurement.edit.label')
                            </p>
                        </div>

                        <x-admin::form.translatable-field
                            :locales="$locales"
                            :values="collect($locales)->mapWithKeys(fn ($locale) => [$locale->code => old('labels.' . $locale->code, $labels[$locale->code] ?? '')])->all()"
                            name-template="labels[:locale]"
                            :label="trans('measurement::app.measurement.edit.label')"
                        />
                    </div>
                </div>
            </div>
        </div>
    </x-admin::form>

    @if (bouncer()->hasPermission('catalog.measurements.units'))
        <div class="mt-4 rounded bg-white p-4 box-shadow dark:bg-cherry-900">
            <v-locales>
                <div class="flex items-center justify-between gap-4 max-sm:flex-wrap">
                    <p class="text-xl font-bold text-gray-800 dark:text-slate-50">
                        @lang('measurement::app.measurement.edit.units')
                    </p>

                    <div class="flex items-center gap-x-2.5">
                        @if (bouncer()->hasPermission('catalog.measurements.units.create'))
                            <button
                                type="button"
                                class="primary-button"
                            >
                                @lang('measurement::app.measurement.edit.create_units')
                            </button>
                        @endif
                    </div>
                </div>

                <x-admin::shimmer.datagrid />
            </v-locales>
        </div>
    @endif
    @pushOnce('scripts')
        @if (bouncer()->hasPermission('catalog.measurements.units'))
        <script type="text/x-template" id="v-locales-template">
            <div class="flex items-center justify-between gap-4 max-sm:flex-wrap">
                <p class="text-xl font-bold text-gray-800 dark:text-slate-50">
                    @lang('measurement::app.measurement.edit.units')
                </p>

                <div class="flex items-center gap-x-2.5">
                    @if (bouncer()->hasPermission('catalog.measurements.units.create'))
                        <button
                            type="button"
                            class="primary-button"
                            @click="selectedLocales = 0; resetForm(); $refs.localeUpdateOrCreateModal.toggle()"
                        >
                            @lang('measurement::app.measurement.edit.create_units')
                        </button>
                    @endif
                </div>
            </div>

            @php
                $hasDeletePermission = bouncer()->hasPermission('catalog.measurements.units.delete');
                $hasEditPermission = bouncer()->hasPermission('catalog.measurements.units.edit');
            @endphp

            <x-admin::datagrid
                :src="route('admin.measurement.families.units', $family->id)"
                ref="datagrid"
            >
                <template #body="{ columns, records, performAction, applied, setCurrentSelectionMode }">
                    <div
                        v-for="record in records"
                        class="row grid items-center gap-2.5 border-b px-4 py-4 text-gray-600 transition-all hover:bg-primary-50 dark:border-cherry-800 dark:text-gray-300 dark:hover:bg-cherry-800"
                        :style="`grid-template-columns: repeat(${gridsCount}, minmax(0, 1fr))`"
                    >
                        <p v-text="record.code"></p>

                        <p v-text="record.label"></p>

                        <p v-html="record.is_standard"></p>

                        <div class="flex justify-end">
                            @if ($hasEditPermission)
                                <a
                                    v-if="record.actions.find(a => a.index === 'edit' && a.url)"
                                    @click="selectedLocales = 1; editModal(record.actions.find(a => a.index === 'edit').url)"
                                >
                                    <span
                                        class="icon-edit cursor-pointer rounded-md p-1.5 text-2xl transition-all hover:bg-primary-100 dark:hover:bg-gray-800"
                                        title="@lang('measurement::app.measurement.edit.edit_action')"
                                    ></span>
                                </a>
                            @endif

                            @if ($hasDeletePermission)
                                <a
                                    v-if="record.actions.find(a => a.index === 'delete' && a.url)"
                                    @click="performAction(record.actions.find(a => a.index === 'delete'))"
                                >
                                    <span
                                        class="icon-delete cursor-pointer rounded-md p-1.5 text-2xl transition-all hover:bg-primary-100 dark:hover:bg-gray-800"
                                        title="@lang('measurement::app.measurement.edit.delete_action')"
                                    ></span>
                                </a>
                            @endif
                        </div>
                    </div>
                </template>
            </x-admin::datagrid>

            @if (bouncer()->hasPermission('catalog.measurements.units.create') || bouncer()->hasPermission('catalog.measurements.units.edit'))
            <x-admin::form
                v-slot="{ meta, errors, handleSubmit }"
                as="div"
                ref="modalForm"
            >
                <form
                    ref="createLocaleForm"
                    @submit="handleSubmit($event, updateOrCreate)"
                >
                    <x-admin::modal ref="localeUpdateOrCreateModal">
                        <x-slot:header>
                            <p class="text-lg font-bold text-gray-800 dark:text-white">
                                <span v-if="selectedLocales">
                                    @lang('measurement::app.measurement.unit.edit_unit')
                                </span>

                                <span v-else>
                                    @lang('measurement::app.measurement.unit.create_unit')
                                </span>
                            </p>
                        </x-slot>

                        <x-slot:content>
                            <x-admin::form.control-group.control
                                type="hidden"
                                name="id"
                                v-model="unit.id"
                            />

                            <div class="grid grid-cols-2 gap-4">
                                <x-admin::form.control-group class="mb-0">
                                    <x-admin::form.control-group.label class="required">
                                        @lang('admin::app.settings.locales.index.create.code')
                                    </x-admin::form.control-group.label>

                                    <x-admin::form.control-group.control
                                        type="text"
                                        id="code"
                                        name="code"
                                        rules="required"
                                        v-model="unit.code"
                                        :label="trans('admin::app.settings.locales.index.create.code')"
                                        :placeholder="trans('admin::app.settings.locales.index.create.code')"
                                        ::readonly="selectedLocales === 1"
                                    />

                                    <x-admin::form.control-group.error control-name="code" />
                                </x-admin::form.control-group>

                                <x-admin::form.control-group class="mb-0">
                                    <x-admin::form.control-group.label class="required">
                                        @lang('measurement::app.measurement.unit.symbol')
                                    </x-admin::form.control-group.label>

                                    <x-admin::form.control-group.control
                                        type="text"
                                        id="symbol"
                                        name="symbol"
                                        rules="required"
                                        v-model="unit.symbol"
                                        :placeholder="trans('measurement::app.measurement.edit.enter_symbol')"
                                    />

                                    <x-admin::form.control-group.error control-name="symbol" />
                                </x-admin::form.control-group>
                            </div>

                            <div class="mt-4">
                                <x-admin::form.translatable-fields
                                    class="mb-0"
                                    :locales="$locales"
                                    :label="trans('measurement::app.measurement.edit.label')"
                                >
                                    @foreach ($locales as $locale)
                                        <x-admin::form.control-group
                                            class="mb-0"
                                            v-show="locale === '{{ $locale->code }}'"
                                        >
                                            <x-admin::form.control-group.control
                                                type="text"
                                                id="label-{{ $locale->code }}"
                                                ::name="`labels[{{ $locale->code }}]`"
                                                :label="$locale->name"
                                                v-model="unit.labels['{{ $locale->code }}']"
                                            />

                                            <x-admin::form.control-group.error control-name="labels[{{ $locale->code }}]" />
                                        </x-admin::form.control-group>
                                    @endforeach
                                </x-admin::form.translatable-fields>
                            </div>

                            <div class="mt-4">
                                <x-admin::form.control-group class="mb-0">
                                    <x-admin::form.control-group.label class="required">
                                        @lang('measurement::app.measurement.unit.conversion_operation')
                                    </x-admin::form.control-group.label>
                                </x-admin::form.control-group>

                                <div
                                    v-for="(conversion, index) in unit.conversions"
                                    :key="index"
                                    class="flex items-start gap-2"
                                >
                                    <x-admin::form.control-group class="mb-2 w-1/3">
                                        <x-admin::form.control-group.control
                                            type="text"
                                            ::name="'convert_value[' + index + ']'"
                                            rules="required|decimal"
                                            inputmode="decimal"
                                            v-model="conversion.value"
                                            @keypress="restrictDecimal($event)"
                                            @paste="restrictPaste($event)"
                                            :placeholder="trans('measurement::app.measurement.edit.enter_conversion_value')"
                                            ::disabled="isConversionDisabled"
                                            :label="trans('measurement::app.measurement.unit.conversion_value')"
                                        />

                                        <v-error-message
                                            :name="'convert_value[' + index + ']'"
                                            v-slot="{ message }"
                                        >
                                            <p
                                                class="mt-1 text-xs italic text-red-600"
                                                v-text="message"
                                            ></p>
                                        </v-error-message>
                                    </x-admin::form.control-group>

                                    <x-admin::form.control-group class="mb-2 flex-1">
                                        <x-admin::form.control-group.control
                                            type="select"
                                            ::name="'convert_from_standard[' + index + ']'"
                                            rules="required"
                                            v-model="conversion.operator"
                                            :options="json_encode($operationOptions)"
                                            track-by="value"
                                            label-by="label"
                                            ::disabled="isConversionDisabled"
                                            :label="trans('measurement::app.measurement.unit.conversion_operator')"
                                        />

                                        <v-error-message
                                            :name="'convert_from_standard[' + index + ']'"
                                            v-slot="{ message }"
                                        >
                                            <p
                                                class="mt-1 text-xs italic text-red-600"
                                                v-text="message"
                                            ></p>
                                        </v-error-message>
                                    </x-admin::form.control-group>

                                    <button
                                        type="button"
                                        class="mt-1.5 flex items-center justify-center rounded"
                                        @click="removeConversion(index)"
                                        :disabled="unit.conversions.length === 1 || isConversionDisabled"
                                    >
                                        <span
                                            class="icon-delete cursor-pointer rounded-md text-2xl transition-all hover:bg-primary-100 dark:hover:bg-gray-800"
                                            title="@lang('measurement::app.measurement.edit.delete_action')"
                                        ></span>
                                    </button>
                                </div>

                                <div class="mt-2">
                                    <button
                                        type="button"
                                        class="secondary-button"
                                        @click="addConversion"
                                        :disabled="unit.conversions.length >= 5 || isConversionDisabled"
                                    >
                                        @lang('measurement::app.measurement.unit.add_new_operation')
                                    </button>
                                </div>
                            </div>
                        </x-slot>

                        <x-slot:footer>
                            <div class="flex items-center gap-x-2.5">
                                <button
                                    type="submit"
                                    class="primary-button"
                                >
                                    @lang('measurement::app.measurement.unit.save')
                                </button>
                            </div>
                        </x-slot>
                    </x-admin::modal>
                </form>
            </x-admin::form>
            @endif
        </script>

        <script type="module">
            app.component('v-locales', {
                template: '#v-locales-template',

                data() {
                    return {
                        unit: {
                            id: null,
                            code: null,
                            name: null,
                            labels: {},
                            status: false,
                            conversions: [
                                {
                                    operator: 'mul',
                                    value: null,
                                },
                            ],
                        },

                        familyUsedInProducts: Boolean(
                            {{ json_encode($familyUsedInProducts ?? false) }}
                        ),

                        selectedLocales: 0,
                    };
                },

                computed: {
                    gridsCount() {
                        let count = this.$refs.datagrid.available.columns.length;

                        if (this.$refs.datagrid.available.actions.length) {
                            ++count;
                        }

                        if (this.$refs.datagrid.available.massActions.length) {
                            ++count;
                        }

                        return count;
                    },

                    isConversionDisabled() {
                        if (this.selectedLocales === 0) {
                            return false;
                        }

                        return this.familyUsedInProducts
                            || this.unit.is_used_in_products
                            || this.unit.is_standard;
                    },
                },

                methods: {
                    toFieldNameKeys(errors) {
                        return Object.fromEntries(
                            Object.entries(errors ?? {}).map(([key, value]) => [
                                key.replace(/\.([^.]+)/g, '[$1]'),
                                Array.isArray(value) ? value[0] : value,
                            ])
                        );
                    },

                    updateOrCreate(params, { resetForm, setErrors }) {
                        let formData = new FormData(this.$refs.createLocaleForm);

                        let url = "{{ route('admin.measurement.families.units.store', $family->id) }}";

                        if (this.selectedLocales && this.unit.code) {
                            url = "{{ route('admin.measurement.families.units.update', ['familyId' => $family->id, 'code' => '__CODE__']) }}"
                                .replace('__CODE__', this.unit.code);

                            formData.append('_method', 'PUT');
                        }

                        this.$axios.post(url, formData, {
                            headers: {
                                'Content-Type': 'multipart/form-data',
                            },
                        })
                        .then((response) => {
                            this.$refs.localeUpdateOrCreateModal.close();

                            this.$emitter.emit('add-flash', {
                                type: 'success',
                                message: @json(trans('measurement::app.messages.unit.saved')),
                            });

                            this.$refs.datagrid.get();

                            resetForm();
                        })
                        .catch((error) => {
                            if (error.response?.status === 422) {
                                setErrors(this.toFieldNameKeys(error.response.data.errors));
                            } else if (error.response?.status === 404) {
                                this.$refs.localeUpdateOrCreateModal.close();

                                this.$emitter.emit('add-flash', {
                                    type: 'error',
                                    message: error.response.data?.message
                                        || @json(trans('measurement::app.messages.family.error')),
                                });

                                this.refreshUnits();
                            } else if (error.response?.status === 403) {
                                this.$refs.localeUpdateOrCreateModal.close();

                                this.$emitter.emit('add-flash', {
                                    type: 'error',
                                    message: error.response.data?.message
                                        || @json(trans('measurement::app.acl.unauthorized')),
                                });
                            } else {
                                this.$emitter.emit('add-flash', {
                                    type: 'error',
                                    message: error.response?.data?.message
                                        || @json(trans('measurement::app.acl.unauthorized')),
                                });
                            }
                        });
                    },

                    editModal(url) {
                        this.$axios.get(url).then((response) => {
                            let conversions = response.data.data.convert_from_standard ?? [];

                            if (! Array.isArray(conversions)) {
                                conversions = [
                                    {
                                        operator: response.data.data.convert_from_standard ?? 'mul',
                                        value: response.data.data.convert_value ?? null,
                                    },
                                ];
                            }

                            this.unit = {
                                code: response.data.data.code,
                                labels: response.data.data.labels ?? {},
                                symbol: response.data.data.symbol ?? null,
                                is_standard: response.data.data.is_standard ?? 0,
                                is_used_in_products: response.data.data.is_used_in_products ?? false,

                                conversions: conversions.length
                                    ? conversions.map((conversion) => ({
                                        operator: conversion.operator ?? 'mul',
                                        value: conversion.value ?? null,
                                    }))
                                    : [
                                        {
                                            operator: 'mul',
                                            value: null,
                                        },
                                    ],
                            };

                            this.selectedLocales = 1;

                            this.$refs.localeUpdateOrCreateModal.toggle();
                        })
                        .catch((error) => {
                            this.$emitter.emit('add-flash', {
                                type: 'error',
                                message: error.response?.data?.message
                                    || @json(trans('measurement::app.messages.family.error')),
                            });

                            if (error.response?.status === 404) {
                                this.refreshUnits();
                            }
                        });
                    },

                    /**
                     * Reload the units grid, or reload the page when the family itself is gone so the
                     * server can redirect to the families list with its not-found message.
                     */
                    refreshUnits() {
                        this.$axios.get(@json(route('admin.measurement.families.units', $family->id)))
                            .then(() => this.$refs.datagrid.get())
                            .catch((error) => {
                                if (error.response?.status === 404) {
                                    window.location.reload();

                                    return;
                                }

                                this.$emitter.emit('add-flash', {
                                    type: 'error',
                                    message: @json(trans('measurement::app.messages.family.error')),
                                });
                            });
                    },

                    addConversion() {
                        if (this.unit.conversions.length >= 5) {
                            return;
                        }

                        this.unit.conversions.push({
                            operator: 'mul',
                            value: null,
                        });
                    },

                    removeConversion(index) {
                        if (this.unit.conversions.length === 1) {
                            return;
                        }

                        this.unit.conversions.splice(index, 1);
                    },

                    /**
                     * Allow only digits and a single decimal point while typing,
                     * so the conversion value can be e.g. 1, 1.0, 1.001, 0.001
                     * and nothing else (letters/symbols are blocked at source).
                     */
                    restrictDecimal(event) {
                        if (event.ctrlKey || event.metaKey) {
                            return;
                        }

                        const char = event.key;

                        if (char.length > 1) {
                            return;
                        }

                        if (/[0-9]/.test(char)) {
                            return;
                        }

                        if (char === '.' && ! event.target.value.includes('.')) {
                            return;
                        }

                        event.preventDefault();
                    },

                    /**
                     * Block pasting anything that is not a plain decimal number.
                     */
                    restrictPaste(event) {
                        const pasted = (event.clipboardData || window.clipboardData).getData('text');

                        if (! /^\d*\.?\d*$/.test(pasted)) {
                            event.preventDefault();
                        }
                    },

                    resetForm() {
                        this.unit = {
                            code: null,
                            labels: {},
                            symbol: null,
                            is_used_in_products: false,

                            conversions: [
                                {
                                    operator: 'mul',
                                    value: null,
                                },
                            ],
                        };

                        this.selectedLocales = 0;
                    },
                },
            });
        </script>
        @endif
    @endPushOnce
</x-admin::layouts.with-history>
