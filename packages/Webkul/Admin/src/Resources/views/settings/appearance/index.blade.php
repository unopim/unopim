@use('Webkul\Admin\Http\Requests\AppearanceForm')

@php
    $fields = collect([
        ['name' => 'logo_image', 'label' => 'logo', 'hints' => ['logo-size'], 'extensions' => AppearanceForm::LOGO_EXTENSIONS, 'max_size' => AppearanceForm::LOGO_MAX_SIZE, 'width' => '240px', 'dark' => false],
        ['name' => 'favicon', 'label' => 'favicon', 'hints' => ['favicon-size'], 'extensions' => AppearanceForm::FAVICON_EXTENSIONS, 'max_size' => AppearanceForm::FAVICON_MAX_SIZE, 'width' => '120px', 'dark' => false],
        ['name' => 'logo_image_dark', 'label' => 'dark-logo', 'hints' => ['logo-size', 'dark-logo-info'], 'extensions' => AppearanceForm::LOGO_EXTENSIONS, 'max_size' => AppearanceForm::LOGO_MAX_SIZE, 'width' => '240px', 'dark' => true],
        ['name' => 'favicon_dark', 'label' => 'dark-favicon', 'hints' => ['favicon-size', 'dark-favicon-info'], 'extensions' => AppearanceForm::FAVICON_EXTENSIONS, 'max_size' => AppearanceForm::FAVICON_MAX_SIZE, 'width' => '120px', 'dark' => true],
    ])->map(function (array $field): array {
        $value = core()->getConfigData('general.design.admin_logo.'.$field['name']);

        $field['images'] = $value ? [['id' => $field['name'], 'url' => Storage::url($value), 'value' => $value]] : [];

        return $field;
    });

    $customCss = app(\Webkul\Admin\Helpers\CustomCss::class)->get();
@endphp

<x-admin::page
    :title="trans('admin::app.settings.appearance.title')"
    :subtitle="trans('admin::app.settings.appearance.section-info')"
    :back="route('admin.settings.system.index')"
    :action="route('admin.settings.appearance.update')"
    method="PUT"
    enctype="multipart/form-data"
>
    <x-slot:actions>
        <button type="submit" class="primary-button">
            @lang('admin::app.settings.appearance.save-btn')
        </button>
    </x-slot>

    <div class="mt-6 grid grid-cols-1 gap-6 p-4 bg-white dark:bg-cherry-900 box-shadow rounded sm:grid-cols-2">
        @foreach ($fields as $field)
            <div class="flex gap-4 flex-col">
                <x-admin::form.control-group class="!mb-0 shrink-0">
                    <x-admin::form.control-group.label>
                        @lang('admin::app.settings.appearance.'.$field['label'])
                    </x-admin::form.control-group.label>

                    <x-admin::media.image
                        :name="$field['name']"
                        :show-suggestions="false"
                        :accepted-extensions="$field['extensions']"
                        :max-size="$field['max_size']"
                        :width="$field['width']"
                        height="120px"
                        object-fit="contain"
                        :dark-surface="$field['dark']"
                        :uploaded-images="$field['images']"
                    />

                    <x-admin::form.control-group.error :control-name="$field['name']" />
                </x-admin::form.control-group>

                <x-admin::form.control-group.help>
                    @foreach ($field['hints'] as $hint)
                        <span class="block">@lang('admin::app.settings.appearance.'.$hint)</span>
                    @endforeach
                </x-admin::form.control-group.help>
            </div>
        @endforeach
    </div>

    <div class="mt-6 p-4 bg-white dark:bg-cherry-900 box-shadow rounded">
        <x-admin::form.control-group class="!mb-0">
            <x-admin::form.control-group.label for="custom_css">
                @lang('admin::app.settings.appearance.custom-css')
            </x-admin::form.control-group.label>

            <x-admin::form.control-group.control
                type="textarea"
                id="custom_css"
                name="custom_css"
                rows="12"
                class="font-mono"
                spellcheck="false"
                :value="$customCss"
                :label="trans('admin::app.settings.appearance.custom-css')"
                :rules="'max:'.\Webkul\Admin\Helpers\CustomCss::MAX_LENGTH"
            />

            <x-admin::form.control-group.error control-name="custom_css" />
        </x-admin::form.control-group>

        <x-admin::form.control-group.help>
            @lang('admin::app.settings.appearance.custom-css-info')
        </x-admin::form.control-group.help>
    </div>
</x-admin::page>
