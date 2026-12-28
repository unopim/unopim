{!! view_render_event('unopim.admin.catalog.product.edit.form.types.configurable.before', ['product' => $product]) !!}

<v-product-variations :errors="errors"></v-product-variations>
<x-admin::media.gallery v-if="false" />

{!! view_render_event('unopim.admin.catalog.product.edit.form.types.configurable.after', ['product' => $product]) !!}

@pushOnce('scripts')
    <!-- Variations Template -->
    <script
        type="text/x-template"
        id="v-product-variations-template"
    >
        <div class="relative bg-white dark:bg-cherry-900 rounded box-shadow">
            <div class="flex flex-wrap gap-2.5 justify-between mb-2.5 p-4">
                <div class="flex flex-col gap-2">
                    <p class="text-base text-gray-800 dark:text-white font-semibold">
                        @lang('admin::app.catalog.products.edit.types.configurable.title')
                    </p>

                    <p class="text-xs text-gray-500 dark:text-gray-300 font-medium">
                        @lang('admin::app.catalog.products.edit.types.configurable.info')
                    </p>
                </div>
                
                <div class="flex gap-x-1 items-center justify-between w-full">
                    <div></div>
                    <div
                        class="secondary-button"
                        role="button"
                        tabindex="0"
                        @click="openVariantCreate()"
                        @keydown.enter.prevent="openVariantCreate()"
                        @keydown.space.prevent="openVariantCreate()"
                    >
                        @lang('admin::app.catalog.products.edit.types.configurable.add-btn')
                    </div>
                </div>
            </div>

            <x-admin::form.control-group.control unbound
                type="hidden"
                name="variants_partial"
                value="1"
            />

            <template
                v-for="variant in dirtyVariants"
                :key="'dirty_' + variant.id"
            >
                <x-admin::form.control-group.control unbound
                    type="hidden"
                    ::name="'variants[' + variant.id + '][sku]'"
                    ::value="variant.sku"
                />

                <x-admin::form.control-group.control unbound
                    type="hidden"
                    ::name="'variants[' + variant.id + '][values][common][sku]'"
                    ::value="variant.sku"
                />

                <x-admin::form.control-group.control unbound
                    type="hidden"
                    v-for="attribute in superAttributes"
                    ::key="attribute.code"
                    ::name="'variants[' + variant.id + '][values][common][' + attribute.code + ']'"
                    ::value="variant?.values?.common?.[attribute.code]"
                />
            </template>

            <x-admin::form.control-group.control unbound
                type="hidden"
                name="removed_variants[]"
                v-for="removedId in removedIds"
                ::key="'removed_' + removedId"
                ::value="removedId"
            />

            <form
                class="grid gap-2.5 px-4 pb-4 sm:grid-cols-2 lg:grid-cols-4 items-end"
                data-unsaved-ignore
                v-if="total || isFiltering"
                @submit.prevent="applySearch"
            >
                <x-admin::form.control-group class="!mb-0">
                    <x-admin::form.control-group.label>
                        @lang('admin::app.catalog.products.edit.types.configurable.filters.search')
                    </x-admin::form.control-group.label>

                    <x-admin::search
                        name="variant_sku_search"
                        v-model="search"
                        :placeholder="trans('admin::app.catalog.products.edit.types.configurable.filters.search-placeholder')"
                        @input="onSearchInput"
                    />
                </x-admin::form.control-group>

                <x-admin::form.control-group
                    class="!mb-0"
                    v-for="attribute in superAttributes"
                    ::key="attribute.code + '_' + filterResetKey"
                >
                    <x-admin::form.control-group.label>
                        @{{ attribute.name || '[' + attribute.code + ']' }}
                    </x-admin::form.control-group.label>

                    <v-async-select-handler
                        entity-name="attribute"
                        :attribute-id="String(attribute.id)"
                        track-by="code"
                        label-by="label"
                        placeholder="@lang('admin::app.catalog.products.edit.types.configurable.filters.any-option')"
                        @select-option="onFilterPick($event, attribute.code)"
                        @remove-option="onFilterPick(null, attribute.code)"
                    ></v-async-select-handler>
                </x-admin::form.control-group>

                <div v-if="isFiltering">
                    <button
                        type="button"
                        class="transparent-button"
                        @click="clearFilters"
                    >
                        @lang('admin::app.catalog.products.edit.types.configurable.filters.clear')
                    </button>
                </div>
            </form>

            <template v-if="rows.length">
                <div
                    class="grid transition-opacity"
                    :class="{ 'opacity-50 pointer-events-none': isLoading }"
                >
                    <v-product-variation-item
                        v-for="variant in rows"
                        :key="variant.id"
                        :variant="variant"
                        :attributes="superAttributes"
                        :default-id="defaultId"
                        @onRemoved="removeVariant"
                        @onUpdated="markEdited"
                        :errors="errors"
                    >
                    </v-product-variation-item>
                </div>

                <div
                    class="flex flex-wrap gap-2.5 items-center justify-between px-4 py-3"
                    v-if="total"
                >
                    <p
                        class="text-xs text-gray-600 dark:text-gray-300"
                        v-text="rangeLabel"
                    ></p>

                    <x-admin::pagination.compact
                        current-page="page"
                        total-pages="lastPage"
                        change="changePage"
                        class="!border-t-0 !pt-0"
                    />
                </div>
            </template>

            <template v-else-if="isFiltering">
                <p
                    class="px-4 pb-6 text-sm text-gray-500 dark:text-gray-300"
                    v-if="! isLoading"
                >
                    @lang('admin::app.catalog.products.edit.types.configurable.filters.no-results')
                </p>
            </template>

            <template v-else-if="! isLoading">
                <div class="grid gap-3.5 justify-center justify-items-center py-10 px-2.5">
                    <img
                        src="{{ unopim_asset('images/icon-add-product.svg') }}"
                        class="w-20 h-20 dark:invert dark:mix-blend-exclusion"
                        alt=""
                    />

                    <div class="flex flex-col gap-1.5 items-center">
                        <p class="text-base text-gray-400 font-semibold">
                            @lang('admin::app.catalog.products.edit.types.configurable.empty-title')
                        </p>

                        <p class="text-gray-400">
                            @lang('admin::app.catalog.products.edit.types.configurable.empty-info')
                        </p>
                    </div>
                </div>
            </template>

            <x-admin::form
                v-slot="{ meta, errors, handleSubmit, setErrors }"
                as="div"
            >
                <form @submit="handleSubmit($event, addVariant)" ref="variantCreateForm">
                    <x-admin::modal ref="variantCreateModal">
                        <x-slot:header>
                            <p class="text-lg text-gray-800 dark:text-white font-bold">
                                @lang('admin::app.catalog.products.edit.types.configurable.create.title')
                            </p>
                        </x-slot>
        
                        <x-slot:content>
                            <x-admin::form.control-group>
                                <x-admin::form.control-group.label class="required">
                                    @lang('admin::app.catalog.products.edit.types.configurable.edit.sku')
                                </x-admin::form.control-group.label>
                                <x-admin::form.control-group.control
                                    id="sku"
                                    name="sku"
                                    rules="required"
                                />
                                <x-admin::form.control-group.error control-name="sku" />
                            </x-admin::form.control-group>

                            <x-admin::form.control-group
                                v-for='(attribute, index) in superAttributes'
                                ::key="attribute.code"
                            >
                                <x-admin::form.control-group.label class="required">
                                    @{{ attribute.name || '[' + attribute.code + ']' }}
                                </x-admin::form.control-group.label>

                                <x-admin::form.control-group.control
                                    type="select"
                                    ::id="attribute.code"
                                    ::name="attribute.code"
                                    rules="required"
                                    ::label="attribute.name"
                                    track-by="code"
                                    async="true"
                                    entity-name="attribute"
                                    ::attribute-id="attribute.id"
                                >
                                </x-admin::form.control-group.control>

                                <v-error-message :name="attribute.code" v-slot="{ message }">
                                    <p
                                        class="mt-1 text-red-600 text-xs italic"
                                        v-text="message"
                                    >
                                    </p>
                                </v-error-message>
                            </x-admin::form.control-group>
                        </x-slot>
        
                        <x-slot:footer>
                            <div class="flex gap-x-2.5 items-center">
                                <button 
                                    type="submit"
                                    class="primary-button"
                                >
                                    @lang('admin::app.catalog.products.edit.types.configurable.create.save-btn')
                                </button>
                            </div>
                        </x-slot>
                    </x-admin::modal>
                </form>
            </x-admin::form>
        </div>
    </script>

    <!-- Variations Mass Action Template -->
    <script type="text/x-template" id="v-product-variations-mass-action-template">
        <div class="flex gap-1.5 items-center px-4">
            <span
                class="flex icon-checkbox-normal text-2xl cursor-pointer select-none"
                :class="{
                    '!icon-checkbox-check text-primary-700': variants.length == selectedVariants.length,
                    '!icon-checkbox-partial text-primary-700': selectedVariants.length && variants.length != selectedVariants.length
                }"
                for="select-all-variants"
                @click="selectAll"
            >
            </span>

            <x-admin::form
                v-slot="{ meta, errors, handleSubmit }"
                as="div"
            >
                <form @submit="handleSubmit($event, updateAll)">
                    <x-admin::drawer
                        ref="updateVariantsDrawer"
                        class="text-left"
                    >
                        <x-slot:header>
                            <div class="flex justify-between items-center">
                                <p class="text-xl font-medium dark:text-white">
                                    @{{ updateTypes[selectedType].title }}
                                </p>

                                <button
                                    class="ltr:mr-11 rtl:ml-11 primary-button"
                                    type="submit"
                                >
                                    @lang('admin::app.catalog.products.edit.types.configurable.edit.save-btn')
                                </button>
                            </div>
                        </x-slot>

                        <x-slot:content class="p-4">
                            <x-admin::form
                                v-slot="{ meta, errors, handleSubmit }"
                                as="div"
                            >
                                <form @submit="handleSubmit($event, update)">
                                    <template v-if="selectedType == 'editPrices'">
                                        <div class="pb-2.5 border-b dark:border-gray-800">
                                            <div class="flex gap-2.5 items-end">
                                                <x-admin::form.control-group class="flex-1 !mb-0">
                                                    <x-admin::form.control-group.label>
                                                        @lang('admin::app.catalog.products.edit.types.configurable.mass-edit.apply-to-all-sku')
                                                    </x-admin::form.control-group.label>
                        
                                                    <div class="relative">
                                                        <span class="absolute ltr:left-4 rtl:right-4 top-1/2 -translate-y-1/2 text-gray-500">
                                                            {{ core()->currencySymbol(core()->getBaseCurrencyCode()) }}
                                                        </span>

                                                        <x-admin::form.control-group.control
                                                            type="text"
                                                            class="ltr:pl-8 rtl:pr-8"
                                                            name="price"
                                                            ::rules="{required: true, decimal: true, min_value: 0}"
                                                            :label="trans('admin::app.catalog.products.edit.types.configurable.mass-edit.price')"
                                                        />
                                                    </div>
                                                </x-admin::form.control-group>

                                                <button class="secondary-button">
                                                    @lang('admin::app.catalog.products.edit.types.configurable.mass-edit.apply-to-all-btn')
                                                </button>
                                            </div>
                    
                                            <x-admin::form.control-group.error control-name="price" />
                                        </div>
                                    </template>


                                    <template v-if="selectedType == 'addImages'">
                                        <div class="pb-2.5 border-b dark:border-gray-800">
                                            <v-media-gallery
                                                name="images"
                                                class="mb-2.5"
                                                v-bind:allow-multiple="true"
                                                :uploaded-images="updateTypes[selectedType].images"
                                            >
                                            </v-media-gallery>

                                            <button class="secondary-button">
                                                @lang('admin::app.catalog.products.edit.types.configurable.mass-edit.apply-to-all-btn')
                                            </button>
                                        </div>
                                    </template>

                                    <template v-if="selectedType == 'editWeight'">
                                        <div class="pb-2.5 border-b dark:border-gray-800">
                                            <div class="flex gap-2.5 items-end">
                                                <x-admin::form.control-group class="flex-1 !mb-0">
                                                    <x-admin::form.control-group.label>
                                                        @lang('admin::app.catalog.products.edit.types.configurable.mass-edit.apply-to-all-weight')
                                                    </x-admin::form.control-group.label>
                        
                                                    <div class="relative">
                                                        <x-admin::form.control-group.control
                                                            type="text"
                                                            name="weight"
                                                            ::rules="{ required: true, regex: /^([0-9]*[1-9][0-9]*(\.[0-9]+)?|[0]+\.[0-9]*[1-9][0-9]*)$/ }"
                                                            value="0"
                                                            :label="trans('admin::app.catalog.products.edit.types.configurable.mass-edit.weight')"
                                                        />
                                                    </div>
                                                </x-admin::form.control-group>

                                                <button class="secondary-button">
                                                    @lang('admin::app.catalog.products.edit.types.configurable.mass-edit.apply-to-all-btn')
                                                </button>
                                            </div>
                    
                                            <x-admin::form.control-group.error control-name="weight" />
                                        </div>
                                    </template>

                                    <template v-if="selectedType == 'editName'">
                                        <div class="pb-2.5 border-b dark:border-gray-800">
                                            <div class="flex gap-2.5 items-end">
                                                <x-admin::form.control-group class="flex-1 !mb-0">
                                                    <x-admin::form.control-group.label>
                                                        @lang('admin::app.catalog.products.edit.types.configurable.mass-edit.apply-to-all-name')
                                                    </x-admin::form.control-group.label>

                                                    <div class="relative">
                                                        <x-admin::form.control-group.control
                                                            type="text"
                                                            name="name"
                                                            ::rules="{ required: true }"
                                                            :label="trans('admin::app.catalog.products.edit.types.configurable.mass-edit.name')"
                                                        />
                                                    </div>
                                                </x-admin::form.control-group>

                                                <button class="secondary-button">
                                                    @lang('admin::app.catalog.products.edit.types.configurable.mass-edit.apply-to-all-btn')
                                                </button>
                                            </div>
                    
                                            <x-admin::form.control-group.error control-name="name" />
                                        </div>
                                    </template>

                                    <template v-if="selectedType == 'editStatus'">
                                        <div class="pb-2.5 border-b dark:border-gray-800">
                                            <div class="flex gap-2.5 items-end">
                                                <x-admin::form.control-group class="flex-1 !mb-0">
                                                    <x-admin::form.control-group.label>
                                                        @lang('admin::app.catalog.products.edit.types.configurable.mass-edit.apply-to-all-status')
                                                    </x-admin::form.control-group.label>
                                                    @php
                                                        $formattedOptions = [
                                                            [
                                                                'id'    => 0,
                                                                'label' => trans('admin::app.catalog.products.edit.types.configurable.edit.enabled'),
                                                            ], [
                                                                'id'    => 1,
                                                                'label' => trans('admin::app.catalog.products.edit.types.configurable.edit.disabled'),
                                                            ]
                                                        ];
                                                    @endphp
                                                    <div class="relative">
                                                        <x-admin::form.control-group.control
                                                            type="select"
                                                            name="status"
                                                            :options="json_encode($formattedOptions)"
                                                            ::rules="{ required: true }"
                                                            :label="trans('admin::app.catalog.products.edit.types.configurable.mass-edit.status')"
                                                        >
                                                        </x-admin::form.control-group.control>
                                                    </div>
                                                </x-admin::form.control-group>

                                                <button class="secondary-button">
                                                    @lang('admin::app.catalog.products.edit.types.configurable.mass-edit.apply-to-all-btn')
                                                </button>
                                            </div>

                                            <x-admin::form.control-group.error control-name="status" />
                                        </div>
                                    </template>
                                </form>
                            </x-admin::form>

                            <div
                                class="py-4 border-b dark:border-cherry-800 last:border-b-0"
                                :class="{'grid grid-cols-2 gap-3 justify-between items-center': [
                                        'editName', 'editSku',
                                ].includes(selectedType), 'flex justify-between items-center' : [
                                    'editWeight', 'editPrices', 'editStatus',
                                ].includes(selectedType)}"
                                v-for="variant in tempSelectedVariants"
                                :key="variant.id"
                            >
                                <div class="text-sm text-gray-800">
                                    <span
                                        class="dark:text-white after:content-['_/_'] last:after:content-['']"
                                        v-for='(attribute, index) in superAttributes'
                                        :key="attribute.code"
                                    >
                                        @{{ optionName(attribute, variant?.values?.common[attribute.code]) }}
                                    </span>
                                </div>

                                <template v-if="selectedType == 'editPrices'">
                                    <x-admin::form.control-group class="flex-1 mb-0 max-w-[115px]">
                                        <div class="relative">
                                            <span class="absolute ltr:left-4 rtl:right-4 top-1/2 -translate-y-1/2 text-gray-500">
                                                {{ core()->currencySymbol(core()->getBaseCurrencyCode()) }}
                                            </span>

                                            <v-field
                                                type="text"
                                                class="flex w-full min-h-[39px] py-1.5 ltr:pl-8 rtl:pr-8 bg-white dark:bg-cherry-800 border dark:border-cherry-800 rounded-md text-sm text-gray-600 dark:text-gray-300 font-normal transition-all hover:border-gray-400"
                                                :class="[errors['variants[variant_' + variant.id + ']'] ? 'border border-red-500' : '']"
                                                :name="'variants[variant_' + variant.id + ']'"
                                                :rules="{required: true, decimal: true, min_value: 0}"
                                                v-model="variant.price"
                                                label="@lang('admin::app.catalog.products.edit.types.configurable.mass-edit.price')"
                                            >
                                            </v-field>
                                        </div>

                                        <v-error-message
                                            :name="'variants[variant_' + variant.id + ']'"
                                            v-slot="{ message }"
                                        >
                                            <p
                                                class="mt-1 text-red-600 text-xs italic"
                                                v-text="message"
                                            >
                                            </p>
                                        </v-error-message>
                                    </x-admin::form.control-group>
                                </template>

                                <template v-if="selectedType == 'editWeight'">
                                    <x-admin::form.control-group class="flex-1 mb-0 max-w-[115px]">
                                        <div class="relative">
                                            <v-field
                                                type="text"
                                                class="flex w-full min-h-[39px] py-1.5 ltr:pl-2.5 rtl:pr-2.5 bg-white dark:bg-cherry-800  border dark:border-cherry-800   rounded-md text-sm text-gray-600 dark:text-gray-300 font-normal transition-all hover:border-gray-400"
                                                :class="[errors['variants[variant_' + variant.id + ']'] ? 'border border-red-500' : '']"
                                                :name="'variants[variant_' + variant.id + ']'"
                                                ::rules="{ required: true, regex: /^([0-9]*[1-9][0-9]*(\.[0-9]+)?|[0]+\.[0-9]*[1-9][0-9]*)$/ }"
                                                v-model="variant.weight"
                                                label="@lang('admin::app.catalog.products.edit.types.configurable.mass-edit.weight')"
                                            >
                                            </v-field>
                                        </div>

                                        <v-error-message
                                            :name="'variants[variant_' + variant.id + ']'"
                                            v-slot="{ message }"
                                        >
                                            <p
                                                class="mt-1 text-red-600 text-xs italic"
                                                v-text="message"
                                            >
                                            </p>
                                        </v-error-message>
                                    </x-admin::form.control-group>
                                </template>

                                <template v-if="selectedType == 'editStatus'">
                                    <x-admin::form.control-group class="flex-1 mb-0 max-w-[115px]">
                                        <div class="relative">
                                            <v-field
                                                as="select"
                                                class="custom-select flex w-full min-h-[39px] py-1.5 px-3 bg-white dark:bg-cherry-800 border dark:border-cherry-800 rounded-md text-sm text-gray-600 dark:text-gray-300 font-normal transition-all hover:border-gray-400"
                                                :class="[errors['variants[variant_' + variant.id + ']'] ? 'border border-red-500' : '']"
                                                :name="'variants[variant_' + variant.id + ']'"
                                                ::rules="{ required: true }"
                                                v-model="variant.status"
                                                label="@lang('admin::app.catalog.products.edit.types.configurable.edit.enabled')"
                                            >
                                                <option value="1">
                                                    @lang('admin::app.catalog.products.edit.types.configurable.edit.enabled')
                                                </option>

                                                <option value="0">
                                                    @lang('admin::app.catalog.products.edit.types.configurable.edit.disabled')
                                                </option>
                                            </v-field>
                                        </div>

                                        <v-error-message
                                            :name="'variants[variant_' + variant.id + ']'"
                                            v-slot="{ message }"
                                        >
                                            <p
                                                class="mt-1 text-red-600 text-xs italic"
                                                v-text="message"
                                            >
                                            </p>
                                        </v-error-message>
                                    </x-admin::form.control-group>
                                </template>

                                <template v-if="selectedType == 'editName'">
                                    <x-admin::form.control-group 
                                        class="flex-1 mb-0"
                                        ::class="{ 
                                            'max-w-[115px]' : selectedType !== 'editName',
                                            '!mb-0': selectedType === 'editName'
                                        }"
                                    >
                                        <div class="relative">
                                            <v-field
                                                type="text"
                                                class="flex w-full min-h-[39px] py-1.5 ltr:pl-2.5 rtl:pr-2.5 bg-white dark:bg-cherry-800  border dark:border-cherry-800   rounded-md text-sm text-gray-600 dark:text-gray-300 font-normal transition-all hover:border-gray-400"
                                                :class="[errors['variants[variant_' + variant.id + ']'] ? 'border border-red-500' : '']"
                                                :name="'variants[variant_' + variant.id + ']'"
                                                ::rules="{ required: true }"
                                                v-model="variant.name"
                                                label="@lang('admin::app.catalog.products.edit.types.configurable.edit.variant-name')"
                                            >
                                            </v-field>
                                        </div>

                                        <v-error-message
                                            :name="'variants[variant_' + variant.id + ']'"
                                            v-slot="{ message }"
                                        >
                                            <p
                                                class="mt-1 text-red-600 text-xs italic"
                                                v-text="message"
                                            >
                                            </p>
                                        </v-error-message>
                                    </x-admin::form.control-group>
                                </template>

                                <template v-if="selectedType == 'editSku'">
                                    <x-admin::form.control-group 
                                        class="flex-1 mb-0"
                                        ::class="{ 
                                            'max-w-[115px]' : selectedType !== 'editSku',
                                            '!mb-0': selectedType === 'editSku'
                                        }"
                                    >
                                        <div class="relative">
                                            <v-field
                                                type="text"
                                                class="flex w-full min-h-[39px] py-1.5 ltr:pl-2.5 rtl:pr-2.5 bg-white dark:bg-cherry-800  border dark:border-cherry-800   rounded-md text-sm text-gray-600 dark:text-gray-300 font-normal transition-all hover:border-gray-400"
                                                :class="[errors['variants[variant_' + variant.id + ']'] ? 'border border-red-500' : '']"
                                                :name="'variants[variant_' + variant.id + ']'"
                                                ::rules="{ required: true }"
                                                v-model="variant.sku"
                                                label="@lang('admin::app.catalog.products.edit.types.configurable.edit.variant-sku')"
                                                v-slugify
                                            >
                                            </v-field>
                                        </div>

                                        <v-error-message
                                            :name="'variants[variant_' + variant.id + ']'"
                                            v-slot="{ message }"
                                        >
                                            <p
                                                class="mt-1 text-red-600 text-xs italic"
                                                v-text="message"
                                            >
                                            </p>
                                        </v-error-message>
                                    </x-admin::form.control-group>
                                </template>
                                
                                <template v-if="selectedType == 'addImages'">
                                    <v-media-gallery
                                        name="images"
                                        class="mt-2.5"
                                        v-bind:allow-multiple="true"
                                        :uploaded-images="variant.temp_images"
                                    >
                                    </v-media-gallery>
                                </template>
                            </div>
                        </x-slot>
                    </x-admin::drawer>
                </form>
            </x-admin::form>
        </div>
    </script>

    <!-- Variation Item Template -->
    <script type="text/x-template" id="v-product-variation-item-template"> 
        <div class="flex gap-2.5 justify-between px-4 py-6 border-b border-slate-300 dark:border-gray-800">

            <div class="flex gap-2.5">
                <template
                    v-for="(image, index) in variant.images"
                    :key="image.id ?? 'new_' + index"
                >
                    <input type="hidden" :name="'variants[' + variant.id + '][images][files][' + image.id + ']'" v-if="! image.is_new"/>

                    <input
                        type="file"
                        :name="'variants[' + variant.id + '][images][files][]'"
                        :id="$.uid + '_imageInput_' + index"
                        class="hidden"
                        accept="image/*"
                        :ref="$.uid + '_imageInput_' + index"
                    />
                </template>

                <div
                    class="w-full h-[60px] max-w-[60px] max-h-[60px] relative rounded overflow-hidden"
                    :class="{'border border-dashed border-gray-300 dark:border-cherry-800 dark:invert dark:mix-blend-exclusion': ! variant?.image, 'w-[60px]': variant?.image}"
                >
                    <template v-if="! variant?.image">
                        <img
                            src="{{ unopim_asset('images/product-placeholders/front.svg') }}"
                            alt="@lang('admin::app.catalog.products.edit.types.configurable.image-placeholder')"
                        >

                        <p class="w-full absolute bottom-1.5 text-[6px] text-gray-400 text-center font-semibold">
                            @lang('admin::app.catalog.products.edit.types.configurable.image-placeholder')
                        </p>
                    </template>

                    <template v-else>
                        <img
                            :src="variant?.image"
                            :alt="variant.sku"
                            class="w-full h-full object-cover object-top"
                        >
                    </template>
                </div>

                <div class="grid gap-1.5 place-content-start">
                    <p class="text-gray-600 dark:text-gray-300">
                        @{{ "@lang('admin::app.catalog.products.edit.types.configurable.sku')".replace(':sku', variant.sku) }}
                    </p>

                    <v-error-message
                        :name="'variants[' + variant.id + '].sku'"
                        v-slot="{ message }"
                    >
                        <p
                            class="mt-1 text-red-600 text-xs italic"
                            v-text="message"
                        >
                        </p>
                    </v-error-message>

                    <div class="flex gap-1.5 place-items-start">
                        <span
                            class="label-active"
                            v-if="isDefault"
                        >
                            @lang('admin::app.catalog.products.edit.types.configurable.default')
                        </span>

                        <p class="text-gray-600 dark:text-gray-300">
                            <span
                                class="after:content-[',_'] last:after:content-['']"
                                v-for='(attribute, index) in attributes'
                                :key="attribute.code"
                            >
                                @{{ attribute.name + ': ' + optionName(attribute, variant?.values?.common[attribute.code]) }}
                            </span>
                        </p>
                    </div>
                </div>
            </div>

            <div class="grid gap-1 place-content-start text-right">
                <div class="flex gap-2.5">

                    <i
                        class="icon-delete text-xl text-red-500 cursor-pointer"
                        role="button"
                        tabindex="0"
                        aria-label="@lang('admin::app.catalog.products.index.datagrid.delete')"
                        @click="remove"
                        @keydown.enter.prevent="remove"
                        @keydown.space.prevent="remove"
                        title="@lang('admin::app.catalog.products.index.datagrid.delete')"
                    ></i>

                    <div>
                        <p
                            class="text-emerald-600 cursor-pointer transition-all"
                            role="button"
                            tabindex="0"
                            aria-label="@lang('admin::app.catalog.products.index.datagrid.edit')"
                            @click="$refs.editVariantDrawer.open()"
                            @keydown.enter.prevent="$refs.editVariantDrawer.open()"
                            @keydown.space.prevent="$refs.editVariantDrawer.open()"
                            title="@lang('admin::app.catalog.products.index.datagrid.edit')"
                        >
                            <i class="icon-edit text-xl"></i>
                        </p>

                        <teleport to="body">
                            <x-admin::form
                                v-slot="{ meta, errors, handleSubmit }"
                                as="div"
                            >
                                <form @submit="handleSubmit($event, update)" ref="editVariantForm">
                                    <x-admin::drawer
                                        ref="editVariantDrawer"
                                        class="text-left"
                                    >
                                        <x-slot:header>
                                            <div class="flex justify-between items-center">
                                                <p class="text-xl font-medium dark:text-white">
                                                    @lang('admin::app.catalog.products.edit.types.configurable.edit.title')
                                                </p>

                                                <button class="ltr:mr-11 rtl:ml-11 primary-button">
                                                    @lang('admin::app.catalog.products.edit.types.configurable.edit.save-btn')
                                                </button>
                                            </div>
                                        </x-slot>

                                        <x-slot:content>
                                            <x-admin::form.control-group.control
                                                type="hidden"
                                                name="id"
                                                ::value="variant.id"
                                            />
                                            <x-admin::form.control-group>
                                                <x-admin::form.control-group.label class="required">
                                                    @lang('admin::app.catalog.products.edit.types.configurable.edit.sku')
                                                </x-admin::form.control-group.label>

                                                <x-admin::form.control-group.control
                                                    type="text"
                                                    name="sku"
                                                    rules="required"
                                                    ::value="variant.sku"
                                                    :label="trans('admin::app.catalog.products.edit.types.configurable.edit.sku')"
                                                />

                                                <x-admin::form.control-group.error control-name="sku" />
                                            </x-admin::form.control-group>


                                        <x-admin::form.control-group
                                            v-for='(attribute, index) in attributes'
                                            ::key="attribute.code"
                                        >
                                            <x-admin::form.control-group.label class="required">
                                                @{{ attribute.name }}
                                            </x-admin::form.control-group.label>

                                            <x-admin::form.control-group.control
                                                type="select"
                                                ::id="attribute.code"
                                                ::name="attribute.code"
                                                rules="required"
                                                ::label="attribute.name"
                                                ::value="variant?.values?.common[attribute.code] ? {code: variant?.values?.common[attribute.code], label: optionName(attribute, variant?.values?.common[attribute.code])} : null"
                                                track-by="code"
                                                async="true"
                                                entity-name="attribute"
                                                ::attribute-id="attribute.id"
                                            >
                                            </x-admin::form.control-group.control>

                                            <v-error-message :name="attribute.code" v-slot="{ message }">
                                                <p
                                                    class="mt-1 text-red-600 text-xs italic"
                                                    v-text="message"
                                                >
                                                </p>
                                            </v-error-message>
                                        </x-admin::form.control-group>

                                            <div
                                                class="mt-2.5 text-sm text-gray-800 dark:text-white font-semibold"
                                                v-if="typeof variant.id !== 'string'"
                                            >
                                                @lang('admin::app.catalog.products.edit.types.configurable.edit.edit-info')

                                                <a
                                                    :href="'{{ route('admin.catalog.products.edit', ':id') }}'.replace(':id', variant.id)" 
                                                    class="inline-block text-primary-700 hover:text-primary-700 hover:underline"
                                                    target="_blank"
                                                >
                                                    @lang('admin::app.catalog.products.edit.types.configurable.edit.edit-link-title')
                                                </a>
                                            </div>
                                        </x-slot>
                                    </x-admin::drawer>
                                </form>
                            </x-admin::form>
                        </teleport>
                    </div>
                </div>
            </div>
        </div>
    </script>

    <script type="module">
        app.component('v-product-variations', {
            template: '#v-product-variations-template',

            props: ['errors'],

            data () {
                return {
                    defaultId: parseInt('{{ $product->additional['default_variant_id'] ?? null }}'),

                    superAttributes: @json($product->super_attributes()->with(['options', 'options.attribute', 'options.translations'])->get()),

                    variants: [],

                    addedVariants: [],

                    editedVariants: {},

                    removedIds: [],

                    addedSequence: 0,

                    page: 1,

                    lastPage: 1,

                    total: 0,

                    from: 0,

                    to: 0,

                    perPage: 10,

                    search: '',

                    filters: {},

                    filterResetKey: 0,

                    isLoading: false,

                    requestId: 0,

                    searchTimer: null,

                    selectedVariant: {
                        id: null,
                        sku: '',
                        status: 1,
                    },
                }
            },

            computed: {
                rows() {
                    return [...this.addedVariants, ...this.variants];
                },

                dirtyVariants() {
                    return [...this.addedVariants, ...Object.values(this.editedVariants)];
                },

                isFiltering() {
                    return this.search.trim() !== '' || Object.values(this.filters).some((value) => value);
                },

                rangeLabel() {
                    return "@lang('admin::app.catalog.products.edit.types.configurable.filters.range')"
                        .replace(':from', this.from ?? 0)
                        .replace(':total', this.total)
                        .replace(':to', this.to ?? 0);
                },
            },

            mounted() {
                this.loadVariants();

                this.$emitter.on('form-saved', this.resetStagedChanges);

                this.$emitter.on('unsaved-changes:reset', this.resetStagedChanges);
            },

            beforeUnmount() {
                clearTimeout(this.searchTimer);

                this.$emitter.off('form-saved', this.resetStagedChanges);

                this.$emitter.off('unsaved-changes:reset', this.resetStagedChanges);
            },

            methods: {
                loadVariants(page = this.page) {
                    const requestId = ++this.requestId;

                    const filters = Object.fromEntries(Object.entries(this.filters).filter(([, value]) => value));

                    this.isLoading = true;

                    return this.$axios.post("{{ route('admin.catalog.products.configurable_variants', $product->id) }}", {
                            page,
                            perPage: this.perPage,
                            query: this.search.trim() || undefined,
                            filters,
                            exclude: this.removedIds,
                            channel: @js(core()->getRequestedChannelCode()),
                            locale: @js(core()->getRequestedLocaleCode()),
                        })
                        .then(({ data }) => {
                            if (requestId !== this.requestId) {
                                return;
                            }

                            this.variants = data.data.map((variant) => this.editedVariants[variant.id] ?? variant);
                            this.page = data.meta.current_page;
                            this.lastPage = data.meta.last_page;
                            this.total = data.meta.total;
                            this.from = data.meta.from;
                            this.to = data.meta.to;

                            if (! this.variants.length && this.page > this.lastPage) {
                                return this.loadVariants(this.lastPage);
                            }
                        })
                        .catch((error) => {
                            if (requestId === this.requestId) {
                                this.$emitter.emit('add-flash', { type: 'error', message: error?.response?.data?.message ?? "@lang('admin::app.catalog.products.edit.types.configurable.filters.load-error')" });
                            }
                        })
                        .finally(() => {
                            if (requestId === this.requestId) {
                                this.isLoading = false;
                            }
                        });
                },

                changePage(page) {
                    if (! Number.isInteger(page) || page < 1 || page > this.lastPage || page === this.page) {
                        return;
                    }

                    this.loadVariants(page);
                },

                onSearchInput() {
                    clearTimeout(this.searchTimer);

                    this.searchTimer = setTimeout(() => this.loadVariants(1), 400);
                },

                applySearch() {
                    clearTimeout(this.searchTimer);

                    this.loadVariants(1);
                },

                onFilterPick(event, attributeCode) {
                    const option = event && event.target ? event.target.value : event;

                    this.filters = Object.assign({}, this.filters, { [attributeCode]: option?.code ?? null });

                    this.loadVariants(1);
                },

                clearFilters() {
                    clearTimeout(this.searchTimer);

                    this.search = '';
                    this.filters = {};
                    this.filterResetKey++;

                    this.loadVariants(1);
                },

                markEdited(variant) {
                    if (typeof variant.id === 'number') {
                        this.editedVariants = Object.assign({}, this.editedVariants, { [variant.id]: variant });
                    }

                    this.touchUnsaved('variants');
                },

                resetStagedChanges() {
                    this.addedVariants = [];
                    this.editedVariants = {};
                    this.removedIds = [];

                    this.loadVariants();
                },

                touchUnsaved(name) {
                    this.$nextTick(() => {
                        this.$el?.dispatchEvent?.(new CustomEvent('unsaved-changes:touch', {
                            detail: { name },
                            bubbles: true,
                        }));
                    });
                },

                openVariantCreate() {
                    const open = () => this.$refs.variantCreateModal.open();

                    if (window.unopimConfirmUnsavedLeave) {
                        window.unopimConfirmUnsavedLeave(open);

                        return;
                    }

                    open();
                },

                async addVariant(params, { resetForm, setErrors }) {
                    let formData = new FormData(this.$refs.variantCreateForm);

                    for (const key of formData.keys()) {
                        let formValue = formData.getAll(key);

                        params[key] = formValue.pop();
                    }

                    let filteredVariants = [...this.rows, ...Object.values(this.editedVariants)].filter((variant) => {
                        let matchCount = 0;

                        for (let key in params) {
                            if (variant?.values?.common[key] == params[key]) {
                                matchCount++;
                            }
                        }

                        return matchCount == this.superAttributes.length;
                    })

                    let configurableValues = {};

                    if (filteredVariants.length) {
                        this.$emitter.emit('add-flash', { type: 'warning', message: "@lang('admin::app.catalog.products.edit.types.configurable.create.variant-already-exists')" });

                        return;
                    }

                    let requiredTranslation = "@lang('validation.required')";
                    let optionErrors = false;

                    for (const attribute of this.superAttributes) {
                        if (params[attribute.code].length === 0) {
                            setErrors({
                                [attribute.code]: requiredTranslation.replace(':attribute', attribute.code),
                            });
                            optionErrors = true;
                        }

                        configurableValues[attribute.code] = params[attribute.code];
                    }

                    if (optionErrors) {
                        return;
                    }

                    let isUnique = await this.isUniqueVariant({sku: params.sku, variantAttributes: configurableValues});

                    if (! isUnique) {
                        return;
                    }

                    const optionIds = Object.values(params);

                    this.addedVariants.push(Object.assign({
                        id: 'variant_' + this.addedSequence++,
                        status: 1,
                        values: {
                            common: params
                        }
                    }, params));

                    this.touchUnsaved('variants');

                    resetForm();

                    this.$refs.variantCreateModal.close();
                },

                removeVariant(variant) {
                    this.$emitter.emit('open-delete-modal', {
                        agree: () => {
                            if (typeof variant.id === 'number') {
                                const editedVariants = Object.assign({}, this.editedVariants);

                                delete editedVariants[variant.id];

                                this.editedVariants = editedVariants;
                                this.removedIds.push(variant.id);

                                this.touchUnsaved('removed_variants');
                            } else {
                                this.addedVariants.splice(this.addedVariants.indexOf(variant), 1);

                                this.touchUnsaved('variants');
                            }

                            this.loadVariants();
                        },
                    });
                },

                isUniqueVariant(params) {
                    params.parentId = {{ $product->id }};

                    return this.$axios.post("{{ route('admin.catalog.products.check-variant') }}", params)
                        .then((response) => {
                            if (response?.data?.errors?.message) {
                                this.$emitter.emit('add-flash', { type: 'warning', message: response?.data?.errors?.message});

                                return false;
                            }

                            return true;
                        })
                        .catch(error => {
                            console.error(error);

                            return false;
                        });
                },
            }
        });

        app.component('v-product-variation-item', {
            template: '#v-product-variation-item-template',

            props: [
                'variant',
                'attributes',
                'defaultId',
                'errors',
            ],

            computed: {
                isDefault() {
                    return this.variant.id == this.defaultId;
                },
            },

            watch: {
                'variant.images': {
                    handler(newValue) {
                        setTimeout(() => this.setFiles());
                    },
                    deep: true
                }
            },

            methods: {
                optionName(attribute, optionCode) {
                    let attributeOption = attribute.options.find((option) => {
                        return option.code == optionCode;
                    })

                    return attributeOption?.label ?? '[' + optionCode + ']';
                },

                async update(params) {
                    let formData = new FormData(this.$refs.editVariantForm);

                    let configurableValues = {};

                    for (const key of formData.keys()) {
                        let formValue = formData.getAll(key);
                        params[key] = formValue.pop();
                    }

                    for (const attribute of this.attributes) {
                        configurableValues[attribute.code] = params[attribute.code];
                    }

                    let isUnique = await this.isUniqueVariant({sku: params.sku, variantAttributes: configurableValues, variantId: params.id.includes('variant_') ? null : params.id});

                    if (! isUnique) {
                        return;
                    }

                    Object.assign(this.variant, {
                        sku: params.sku,
                        values: {
                            common: params
                        }
                    });

                    this.$emit('onUpdated', this.variant);

                    this.$refs.editVariantDrawer.close();
                },

                setFiles() {
                    this.variant?.images?.forEach((image, index) => {
                        if (image.file instanceof File) {
                            image.is_new = 1;

                            const dataTransfer = new DataTransfer();

                            dataTransfer.items.add(image.file);

                            this.$refs[this.$.uid + '_imageInput_' + index][0].files = dataTransfer.files;
                        } else {
                            image.is_new = 0;
                        }
                    });
                },

                remove() {
                    this.$emit('onRemoved', this.variant);
                },

                isUniqueVariant(params) {
                    params.parentId = {{ $product->id }};

                    return this.$axios.post("{{ route('admin.catalog.products.check-variant') }}", params)
                        .then((response) => {
                            if (response?.data?.errors?.message) {
                                this.$emitter.emit('add-flash', { type: 'warning', message: response?.data?.errors?.message});

                                return false;
                            }

                            return true;
                        })
                        .catch(error => {
                            console.error(error);

                            return false;
                        });
                },
            }
        });
    </script>
@endPushOnce
