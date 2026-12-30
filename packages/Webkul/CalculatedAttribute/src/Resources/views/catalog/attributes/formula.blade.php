@php
    $calculatedAttribute = $attribute ?? null;

    $formulaValue = old('formula', $calculatedAttribute->formula ?? '');
@endphp

<div
    class="mt-2 w-full bg-white dark:bg-cherry-900 box-shadow rounded"
    v-show="selectedAttributeType == '{{ $calculatedType }}'"
>
    <div class="flex justify-between items-center p-1.5">
        <p class="p-2.5 text-gray-800 dark:text-white text-base font-semibold">
            @lang('calculated_attribute::app.formula.title')
        </p>
    </div>

    <div class="px-4 pb-4">
        <x-admin::form.control-group>
            <x-admin::form.control-group.label class="required">
                @lang('calculated_attribute::app.formula.label')
            </x-admin::form.control-group.label>

            <x-admin::form.control-group.control
                type="textarea"
                id="formula"
                name="formula"
                rows="3"
                spellcheck="false"
                autocapitalize="off"
                autocomplete="off"
                class="font-mono"
                value="{{ $formulaValue }}"
                :label="trans('calculated_attribute::app.formula.label')"
                :placeholder="trans('calculated_attribute::app.formula.placeholder')"
            />

            <x-admin::form.control-group.error control-name="formula" />

            <x-admin::form.control-group.help>
                @lang('calculated_attribute::app.formula.info')
            </x-admin::form.control-group.help>

            <x-admin::form.control-group.help>
                @lang('calculated_attribute::app.formula.reference-hint')
            </x-admin::form.control-group.help>
        </x-admin::form.control-group>
    </div>

    <x-admin::accordion
        :title="trans('calculated_attribute::app.formula.available')"
        :is-active="false"
    >
        <x-slot:content>
            <div class="flex flex-wrap gap-1">
                @foreach ($formulaFunctions as $functionName)
                    <code class="px-1.5 py-0.5 rounded bg-gray-100 dark:bg-cherry-800 text-xs text-gray-700 dark:text-gray-300">{{ $functionName }}</code>
                @endforeach
            </div>

            <x-admin::form.control-group.help class="mt-3 font-semibold">
                @lang('calculated_attribute::app.formula.variables.title')
            </x-admin::form.control-group.help>

            @foreach ($formulaVariables as $variable)
                <x-admin::form.control-group.help>
                    <code>{{ $variable }}</code>
                    — @lang('calculated_attribute::app.formula.variables.' . $variable)
                </x-admin::form.control-group.help>
            @endforeach

            <x-admin::form.control-group.help class="mt-3 font-semibold">
                @lang('calculated_attribute::app.formula.examples')
            </x-admin::form.control-group.help>

            @foreach ([
                "concat('-', manufacturer, manufacturer_part_number)" => 'example-concat',
                "category_label_path('#')"                           => 'example-category',
                'coalesce(short_description, name)'                    => 'example-fallback',
            ] as $example => $explanation)
                <x-admin::form.control-group.help>
                    <code>{{ $example }}</code>
                    — @lang('calculated_attribute::app.formula.' . $explanation)
                </x-admin::form.control-group.help>
            @endforeach
        </x-slot>
    </x-admin::accordion>
</div>
