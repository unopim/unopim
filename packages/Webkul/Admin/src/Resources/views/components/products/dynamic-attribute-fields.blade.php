@props([
    'fields'                 => [],
    'currentLocaleCode'      => core()->getRequestedLocaleCode(),
    'currentChannelCode'     => core()->getRequestedChannelCode(),
    'fieldsWrapper'          => 'values',
    'fieldValues'            => [],
    'channelCurrencies'      => [],
    'variantFields'          => [],
    'completenessAttributes' => [],
    'lockedFields'           => [],
    'requirementIndicators'  => [],
    'templateProductId'      => null,
])

@php
    $globaltranslationEnabled = core()->getConfigData('general.magic_ai.translation.enabled');

    if ($globaltranslationEnabled == 1) {
        $channelValue = core()->getConfigData('general.magic_ai.translation.source_channel');
        $localeValue = core()->getConfigData('general.magic_ai.translation.source_locale');
        $targetChannel = core()->getConfigData('general.magic_ai.translation.target_channel');
        $targetlocales = core()->getConfigData('general.magic_ai.translation.target_locale');
        $targetlocales = json_encode(is_array($targetlocales) ? $targetlocales : explode(',', $targetlocales ?? ''));
        $model = core()->getConfigData('general.magic_ai.translation.ai_model');
    }
@endphp

@php
    $selectedCodesByAttribute = [];

    foreach ($fields as $selectField) {
        if (! in_array($selectField->type, ['select', 'multiselect'])) {
            continue;
        }

        $selected = $fieldValues
            ? $selectField->getValueFromProductValues($fieldValues, $currentChannelCode, $currentLocaleCode)
            : null;

        $selected = old($fieldsWrapper.$selectField->getFlatAttributeName($currentChannelCode, $currentLocaleCode)) ?? $selected;

        if (isset($lockedFields[$selectField->code])) {
            $selected = $lockedFields[$selectField->code]['value'] ?? null;
        }

        if (is_string($selected) && str_contains($selected, ',')) {
            $selected = explode(',', $selected);
        }

        $codes = array_filter((array) $selected, static fn ($code): bool => $code !== '' && $code !== null);

        if (! empty($codes)) {
            $selectedCodesByAttribute[$selectField->id] = $codes;
        }
    }

    $preloadedSelectedOptions = ! empty($selectedCodesByAttribute)
        ? \Webkul\Attribute\Models\AttributeOption::query()
            ->whereIn('attribute_id', array_keys($selectedCodesByAttribute))
            ->whereIn('code', collect($selectedCodesByAttribute)->flatten()->unique()->values()->all())
            ->with('translations')
            ->get()
            ->groupBy('attribute_id')
        : collect();

    $templateCurrencies = $templateProductId
        ? collect($channelCurrencies)
            ->map(fn (\Webkul\Core\Contracts\Currency $currency): array => [
                'code'   => $currency->code,
                'symbol' => core()->currencySymbol($currency),
            ])
            ->values()
            ->all()
        : [];

    $templateFilters = $templateProductId
        ? app(\Webkul\Product\Templates\Filters\FilterRegistry::class)->suggestions()
        : [];
@endphp

@foreach($fields as $field)
    @php
        $isLocalizable = $field->isLocaleBasedAttribute();
        $isChannelBased = $field->isChannelBasedAttribute();

        $isConfigurableAttribute = in_array($field->code, $variantFields);

        /** This only changes the value in the current page as we are not saving this attribute */
        if ($isConfigurableAttribute) {
            $field->is_required = true;
        }

        $value = '';

        $formattedoptions = [];

        $fieldName = $fieldsWrapper.$field->getAttributeInputFieldName($currentChannelCode, $currentLocaleCode);

        $flatFieldName = $fieldsWrapper.$field->getFlatAttributeName($currentChannelCode, $currentLocaleCode);

        if ($fieldValues) {
            $value = $field->getValueFromProductValues($fieldValues, $currentChannelCode, $currentLocaleCode);
        }

        $value = old($flatFieldName) ?? $value;

        $isLocked = isset($lockedFields[$field->code]);

        $isReadOnlyMedia = $isLocked && in_array($field->type, ['image', 'gallery', 'file'], true);

        $lockLevel = $isLocked ? ($lockedFields[$field->code]['level'] ?? null) : null;

        $isAxisLock = $isLocked && ! empty($lockedFields[$field->code]['axis']);

        $lockLevelLabel = $lockLevel
            ? trans('admin::app.catalog.products.edit.types.configurable.variant-inheritance.level-'.$lockLevel)
            : null;

        $lockLabel = $isAxisLock
            ? trans('admin::app.catalog.families.edit.axis-badge').($lockLevelLabel ? ' · '.$lockLevelLabel : '')
            : $lockLevelLabel;

        $lockTitle = $isAxisLock
            ? trans('admin::app.catalog.families.edit.axis-locked-info')
            : trans('admin::app.catalog.products.edit.types.configurable.variant-inheritance.locked', ['level' => $lockLabel]);

        $lockOwnerId = $isLocked ? ($lockedFields[$field->code]['ownerId'] ?? null) : null;

        if ($isLocked) {
            $value = $lockedFields[$field->code]['value'] ?? null;
        }

        $fieldLabel = $field->translate($currentLocaleCode)['name'] ?? '';

        $fieldLabel = empty($fieldLabel) ? '['.$field->code.']' : $fieldLabel;

        $fieldInstructions = $field->translate($currentLocaleCode)['instructions'] ?? '';

        $customExtensions = $field->resolvedAllowedExtensions();

        $imageExtensions = $customExtensions ?: \Webkul\Core\Rules\FileOrImageValidValue::IMAGE_ALLOWED_EXTENSIONS;

        $galleryExtensions = $customExtensions ?: array_merge(\Webkul\Core\Rules\FileOrImageValidValue::IMAGE_ALLOWED_EXTENSIONS, \Webkul\Core\Rules\FileOrImageValidValue::VIDEO_ALLOWED_EXTENSIONS);

        $fileExtensions = $customExtensions ?: \Webkul\Core\Rules\FileOrImageValidValue::FILE_ALLOWED_EXTENSION;

        $fieldType = $field->type;

        $isDisabled = $isLocked && ! $isReadOnlyMedia;

        $hasTemplatePreview = $templateProductId
            && $field->canHoldTemplate();

        $hasTemplateAssist = $hasTemplatePreview
            && ! $isDisabled;

        $hasTemplateValue = $hasTemplatePreview
            && app(\Webkul\Product\Templates\TemplateParser::class)->containsTemplate($value);

        $hasEditorTemplateToggle = $hasTemplatePreview
            && ! $isDisabled
            && $field->isRichText();
    @endphp

    {!! view_render_event('unopim.admin.products.dynamic-attribute-fields.field.before', ['field' => $field]) !!}

    <x-admin::form.control-group
        id="attribute-{{ $field->id }}"
        data-attribute-id="{{ $field->id }}"
    >
        <div class="inline-flex justify-between w-full">
            <x-admin::form.control-group.label :for="form_control_id($fieldName)">
                {{ $fieldLabel }}

                @if ($field->is_required || $isConfigurableAttribute)
                    <span class="required"></span>
                @endif

                @if (isset($completenessAttributes[$field->id]) && ! isset($value))
                    <span class="inline-block w-2 h-2 rounded-full bg-yellow-500"></span>
                @endif
            </x-admin::form.control-group.label>

            <div class="self-end mb-2 text-xs flex gap-1 items-center">
                <x-admin::products.attribute-requirements
                    :requirements="$requirementIndicators[$field->id] ?? []"
                    :attribute-id="$field->id"
                />

                @if ($hasTemplateAssist)
                    <x-admin::products.template-assist
                        :product-id="$templateProductId"
                        :field="$field"
                        :field-name="$fieldName"
                        :locale-code="$currentLocaleCode"
                        :currencies="$templateCurrencies"
                        :filters="$templateFilters"
                        :rich="$field->isRichText()"
                    />
                @endif

                @if ($hasTemplatePreview)
                    <x-admin::products.template-preview :wysiwyg="$hasEditorTemplateToggle" />
                @endif

                @if ($isLocked && $lockLabel)
                    <a
                        @if ($lockOwnerId) href="{{ route('admin.catalog.products.edit', $lockOwnerId) }}" @endif
                        class="inline-flex items-center gap-1 uppercase p-1 px-2 h-5 rounded-full bg-primary-50 dark:bg-cherry-800 border border-primary-200 dark:border-cherry-700 text-primary-600 dark:text-primary-400 {{ $lockOwnerId ? 'hover:bg-primary-100 dark:hover:bg-cherry-700 cursor-pointer' : 'cursor-default' }}"
                        title="{{ $lockTitle }}"
                    >
                        <svg class="w-2.5 h-2.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                            <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                        </svg>
                        {{ $lockLabel }}
                    </a>
                @endif

                @if (
                    ! $isDisabled
                    && $globaltranslationEnabled == 1
                    && ($fieldType == 'text' || $fieldType == 'textarea')
                    && $field->ai_translate == 1
                    && bouncer()->hasPermission('ai-agent')
                )
                    <span>
                        @include('admin::catalog.products.edit.fields.translate-button', [
                            'globaltranslationEnabled' => $globaltranslationEnabled,
                            'channelValue'             => $channelValue,
                            'localeValue'              => $localeValue,
                            'targetChannel'            => $targetChannel,
                            'targetlocales'            => $targetlocales,
                            'model'                    => $model,
                        ])
                    </span>
                @endif

                @if ($isChannelBased)
                    <span class="icon-channel uppercase box-shadow p-1 h-5 rounded-full bg-gray-100 border border-gray-200  text-gray-600 dark:!text-gray-600">
                        {{ "{$currentChannelCode}" }}
                    </span>
                @endif
                @if ($isLocalizable)
                    <span class="icon-language uppercase box-shadow p-1 h-5 rounded-full bg-gray-100 border border-gray-200  text-gray-600 dark:!text-gray-600">
                        {{ "{$currentLocaleCode}" }}
                    </span>
                @endif
            </div>
        </div>

        <fieldset @disabled($isDisabled) class="border-0 p-0 m-0 min-w-0 {{ $isDisabled ? 'opacity-60 cursor-not-allowed' : '' }}">
        @if ($isDisabled)
            <div class="pointer-events-none">
        @endif

        {!! view_render_event('unopim.admin.products.dynamic-attribute-fields.control.'.$fieldType.'.before', ['field' => $field, 'value' => $value, 'fieldName' => $fieldName]) !!}
        @if ($hasTemplatePreview)
            <v-product-template-preview
                preview-url="{{ route('admin.catalog.products.template_preview', ['id' => $templateProductId, 'channel' => $currentChannelCode, 'locale' => $currentLocaleCode]) }}"
                attribute="{{ $field->code }}"
                :templated="@json($hasTemplateValue)"
                :wysiwyg="@json($hasEditorTemplateToggle)"
            >
        @endif
        @switch ($fieldType)
            @case ('checkbox')
                @if (! empty($value))
                    <input type="hidden" name="{{ $fieldName }}" value="">
                @endIf

                @php
                    $fieldName = $fieldName.'[]';

                    $selectedValue = ! empty($value) && is_string($value) ? explode(',', $value) : $value;

                    $selectedValue = empty($selectedValue) || ! is_array($selectedValue) ? [] : $selectedValue;
                @endphp

                @foreach ($field->options as $option)
                    <div class="flex py-2 items-center gap-2">
                        <x-admin::form.control-group.control
                            type="checkbox"
                            :id="$field->code . '_' . $option->id"
                            :name="$fieldName"
                            :value="$option->code"
                            ::rules="{{ $field->getValidationsField() }}"
                            :label="$fieldLabel"
                            :for="$field->code . '_' . $option->id"
                            :checked="(bool) false !== array_search($option->code, $selectedValue)" 
                        />

                        <label
                            class="text-xs text-gray-600 dark:text-gray-300 font-medium cursor-pointer select-none"
                            for="{{ $field->code . '_' . $option->id }}"
                        >
                            {{ $option->translate($currentLocaleCode)?->label ?? "[{$option->code}]" }}
                        </label>
                    </div>
                @endforeach

                @break
            @case ('boolean')
                <input type="hidden" name="{{ $fieldName }}" value="false" />

                <x-admin::form.control-group.control
                    type="switch"
                    :id="$field->code"
                    :name="$fieldName"
                    :label="$fieldLabel"
                    :checked="(bool) ('true' == strtolower($value))"
                    value="true" 
                />

                @break
            @case('image')
                @php
                    if (is_array($value)) {
                        $value = current($value);
                    }

                    $savedImage = ! empty($value) ? [
                        'id'    => 0,
                        'url'   => Storage::url($value),
                        'value' => $value,
                    ] : [];
                @endphp

                @if (! empty($value) && ! $isReadOnlyMedia)
                    <input type="hidden" name="{{ $fieldName }}" value="">
                @endIf

                <x-admin::media.image
                    name="{{ $fieldName }}"
                    :id="$field->code"
                    ::rules="{{ $field->getValidationsField() }}"
                    :uploaded-images="! empty($value) ? [$savedImage] : []"
                    :accepted-extensions="$imageExtensions"
                    :instructions="$fieldInstructions"
                    width="270px"
                    height="140px"
                    :has-context="true"
                    :full-preview="true"
                    :read-only="$isReadOnlyMedia"
                    :allow-download="true"
                />
                @break
            @case('gallery')
                @php
                    $savedData = ! empty($value) ? array_map(function ($media, $index) {
                        $mimeType = Storage::exists($media) ? Storage::mimeType($media) : null;
                        $fileName = basename($media);

                        return [
                            'id'    => uniqid(),
                            'url'   => Storage::url($media),
                            'value' => $media,
                            'type'  => $mimeType,
                            'name'  => $fileName,
                        ];
                    }, (array)$value, array_keys((array)$value)) : [];
                @endphp

                @if (! empty($value) && ! $isReadOnlyMedia)
                    <input type="hidden" name="{{ $fieldName }}" value="">
                @endIf

                <x-admin::media.gallery
                    name="{{ $fieldName }}"
                    :id="$field->code"
                    ::rules="{{ $field->getValidationsField() }}"
                    :uploaded-images="! empty($value) ? $savedData : []"
                    :accepted-extensions="$galleryExtensions"
                    :instructions="$fieldInstructions"
                    :allow-multiple=true
                    width="270px"
                    height="140px"
                    :read-only="$isReadOnlyMedia"
                    :allow-download="true"
                />
                @break
            @case('file')
                @php
                    $fileName = last(explode('/', $value));
                    $fileName = strlen($fileName) > 20 ? substr($fileName, 0, 20) . '...' : $fileName;

                    $savedFile = ! empty($value) ? [
                        'id' => 0,
                        'url' => Storage::url($value),
                        'value' => $value,
                        'fileName' => $fileName,
                    ] : [];
                @endphp

                @if (! empty($value) && ! $isReadOnlyMedia)
                    <input type="hidden" name="{{ $fieldName }}" value="">
                @endIf

                <x-admin::media.files
                    :id="$field->code"
                    :name="$fieldName"
                    ::rules="{{ $field->getValidationsField() }}"
                    :label="$fieldLabel"
                    :uploaded-files="! empty($value) ? [$savedFile] : []"
                    :accepted-extensions="$fileExtensions"
                    :instructions="$fieldInstructions"
                    value="{{$value}}"
                    class="mt-3"
                    :read-only="$isReadOnlyMedia"
                    :allow-download="true"
                />
                @break
            @case('price')
                @php
                    $value = !is_array($value) && !empty($value) ? json_decode($value, true) : $value;
                @endphp
                <div class="grid gap-4 [grid-template-columns:repeat(auto-fit,_minmax(200px,_1fr))]">
                    @foreach ($channelCurrencies as $currency)
                        @php $currencyValue = $value[$currency->code] ?? ''; @endphp
                        <div class="grid content-start w-full">
                            <x-admin::form.control-group.control
                                type="price"
                                :id="$field->code . '_' . $currency->code"
                                :name="$fieldName . '[' . $currency->code . ']'"
                                ::rules="{{ $field->getValidationsField() }}"
                                :value="$currencyValue"
                                :label="$fieldLabel"
                            >
                                <x-slot:currency class="dark:text-gray-300">
                                    {{ core()->currencySymbol($currency->code) }}
                                </x-slot>
                            </x-admin::form.control-group.control>
                            <x-admin::form.control-group.error :control-name="$fieldName . '[' . $currency->code . ']'" />
                        </div>
                    @endForeach
                </div>
            @break
            @case('multiselect')
                @php
                    if (! is_array($value)) {
                        $value = str_contains((string) $value, ',')
                            ? explode(',', $value)
                            : (empty($value) ? '' : [$value]);
                    }
                @endphp
            @case('select')
                @php
                    $selectedValue = [];

                    $selectedCodes = array_filter((array) $value, static fn ($code): bool => $code !== '' && $code !== null);

                    $selectedOptions = ! empty($selectedCodes)
                        ? $preloadedSelectedOptions->get($field->id, collect())->whereIn('code', $selectedCodes)
                        : collect();

                    foreach ($selectedOptions as $option) {
                        $translatedOptionLabel = $option->translate($currentLocaleCode)?->label;

                        $selectedValue[] = [
                            'id'                => $option->id,
                            'code'              => $option->code,
                            'swatch_value'      => $option->swatch_value,
                            'swatch_value_url'  => $option->swatch_value_url,
                            'attribute'         => ['swatch_type' => $field->swatch_type],
                            'label'             => ! empty($translatedOptionLabel) ? $translatedOptionLabel : "[{$option->code}]",
                        ];
                    }

                    if ('select' == $fieldType) {
                        $selectedValue = ! empty($selectedValue[0]) ? $selectedValue[0] : $selectedValue;
                    }

                    $value = ! empty($selectedValue) ? json_encode($selectedValue) : '';
                @endphp
            @default
               <x-admin::form.control-group.control
                    :type="$fieldType"
                    :id="$field->code"
                    :name="$fieldName"
                    ::rules="{{ $field->getValidationsField() }}"
                    :tinymce="(bool) $field->enable_wysiwyg"
                    :options="json_encode([])"
                    :label="$fieldLabel"
                    :value="$value"
                    track-by="code"
                    async="true"
                    entity-name="attribute"
                    :attribute-id="$field->id"
                >

                <x-slot:option>
                    <div class="flex items-center space-x-2">
                        <div
                            v-if="option.attribute.swatch_type == 'image'"
                            class="justify-items-center border rounded relative overflow-hidden group w-12 h-12"
                        >
                            <img :src="option.swatch_value_url || '{{ unopim_asset('images/product-placeholders/front.svg') }}'"
                             class="w-full h-full object-contain object-top rounded border" ref="optionImage" />

                            <div class="flex items-center justify-center invisible w-full bg-white dark:bg-cherry-800 absolute top-0 bottom-0 opacity-80 group-hover:visible">
                                <div class="flex justify-between">
                                    <button type="button"
                                        title="@lang('admin::app.common.preview')"
                                        aria-label="@lang('admin::app.common.preview')"
                                        class="text-2xl p-1.5 rounded-md cursor-pointer hover:bg-primary-100 dark:hover:bg-gray-800"
                                        @click.stop.prevent="previewImage(option)"
                                    >
                                        <span class="icon-view cursor-pointer" aria-hidden="true"></span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div v-if="option.swatch_value && option.attribute.swatch_type == 'color'"
                            :style="{ backgroundColor: option.swatch_value }"
                            class="w-6 h-6 rounded border"></div>

                        <span>@{{ option[labelBy] }}</span>
                    </div>
                </x-slot:option>

                <x-slot:singleLabel>
                    <div class="flex items-center space-x-2">
                        <div
                            v-if="option.swatch_value_url && option.attribute.swatch_type == 'image'"
                            class="justify-items-center border rounded relative overflow-hidden group w-12 h-12"
                        >
                            <img :src="option.swatch_value_url || '{{ unopim_asset('images/product-placeholders/front.svg') }}'"
                             class="w-full h-full object-contain object-top rounded border" ref="optionImage" />

                            <div class="flex items-center justify-center invisible w-full bg-white dark:bg-cherry-800 absolute top-0 bottom-0 opacity-80 group-hover:visible">
                                <div class="flex justify-between">
                                    <span
                                        class="icon-view text-2xl p-1.5 rounded-md cursor-pointer hover:bg-primary-100 dark:hover:bg-gray-800"
                                        @mousedown.stop.prevent="previewImage(option)"
                                    ></span>
                                </div>
                            </div>
                        </div>

                        <div v-if="option.swatch_value && option.attribute.swatch_type == 'color'"
                            :style="{ backgroundColor: option.swatch_value }"
                            class="w-4 h-4 rounded border"></div>

                        <span>@{{ option[labelBy] }}</span>
                    </div>
                </x-slot:singleLabel>

                <x-slot:tag>
                        <div class="multiselect__tag space-x-2 items-center justify-center" style="display:inline-flex">
                            <div
                                v-if="option.attribute.swatch_type == 'image'"
                                class="justify-items-center border rounded relative overflow-hidden group w-12 h-12"
                            >
                                <img :src="option.swatch_value_url || '{{ unopim_asset('images/product-placeholders/front.svg') }}'"
                                 class="w-full h-full object-contain object-top rounded border" ref="optionImage" />
    
                                <div class="flex items-center justify-center invisible w-full bg-white dark:bg-cherry-800 absolute top-0 bottom-0 opacity-80 group-hover:visible">
                                    <div class="flex justify-between">
                                        <span
                                            class="icon-view text-2xl p-1.5 rounded-md cursor-pointer hover:bg-primary-100 dark:hover:bg-gray-800"
                                            @mousedown.stop.prevent="previewImage(option)"
                                        ></span>
                                    </div>
                                </div>
                            </div>
    
                            <div v-if="option.swatch_value && option.attribute.swatch_type == 'color'"
                                :style="{ backgroundColor: option.swatch_value }"
                                class="w-4 h-4 rounded border"></div>
    
                            <span>@{{ option[labelBy] }}</span>
                            <i tabindex="1" @click="remove(option)" class="multiselect__tag-icon"></i>
                        </div>
                   
                </x-slot:tag>

                <x-slot name="modal">
                    <x-admin::modal ref="imagePreviewModal">
                        <x-slot:header>
                            <p class="text-lg text-gray-800 dark:text-white font-bold"></p>
                        </x-slot:header>
                        <x-slot:content>
                            <div class="max-w-full h-[260px]">
                                <img :src="fileUrl" class="w-full h-full object-contain object-top" />
                            </div>
                        </x-slot:content>
                    </x-admin::modal>
                </x-slot>
                </x-admin::form.control-group.control>

        @endswitch
        @if ($hasTemplatePreview)
            </v-product-template-preview>
        @endif
        @if ($isLocked && ! $isReadOnlyMedia)
            </div>
        @endif
        </fieldset>

        @php
            if ($isConfigurableAttribute) {
                $field->is_required = $field->getOriginal('is_required');
            }
        @endphp

        @if ($field->is_unique)
        <x-admin::form.control-group.control
            type="hidden"
            name="uniqueFields[{{ $flatFieldName }}]"
            :value="$fieldName"
            :label="$fieldLabel"
            id="uniqueFields[{{ $flatFieldName }}]" 
        />
        @endIf

        {!! view_render_event('unopim.admin.products.dynamic-attribute-fields.control.'.$fieldType.'.after', ['field' => $field, 'value' => $value, 'fieldName' => $fieldName]) !!}

        <x-admin::form.control-group.error :control-name="$fieldName" />
    </x-admin::form.control-group>

    {!! view_render_event('unopim.admin.products.dynamic-attribute-fields.field.after', ['fieldType' => $fieldType]) !!}
@endforeach
