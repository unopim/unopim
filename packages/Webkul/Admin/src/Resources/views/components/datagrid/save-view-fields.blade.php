@props(['drawer' => false])

@php
    $prefix = $drawer ? 'drawer-' : '';
    $shareId = $drawer ? 'drawer_share_saved_filter' : 'share_saved_filter';
    $save = $drawer ? 'saveViewFromDrawer()' : 'saveView()';
@endphp

<x-admin::form.control-group class="!mb-0">
    <x-admin::form.control-group.control
        type="text"
        :name="$prefix.'view_name'"
        v-model="viewName"
        :aria-label="trans('admin::app.components.datagrid.filters.saved-filters.name')"
        :placeholder="trans('admin::app.components.datagrid.filters.saved-filters.name')"
        @keyup.enter="{{ $save }}"
        :data-view-name="$drawer ? null : ''"
        :data-drawer-view-name="$drawer ? '' : null"
    />
</x-admin::form.control-group>

<x-admin::form.control-group class="!mb-0 flex items-center gap-2">
    <x-admin::form.control-group.control
        type="checkbox"
        :name="$shareId"
        :id="$shareId"
        :for="$shareId"
        value="1"
        ::checked="viewShared"
        @change="viewShared = $event.target.checked"
    />

    <x-admin::form.control-group.label
        class="!mb-0 cursor-pointer !text-gray-600 dark:!text-gray-300"
        :for="$shareId"
    >
        @lang('admin::app.components.datagrid.filters.saved-filters.share')
    </x-admin::form.control-group.label>
</x-admin::form.control-group>

<button
    type="button"
    data-{{ $prefix }}save-view
    class="secondary-button block w-full text-center"
    :class="! viewName.trim() ? 'cursor-not-allowed opacity-50' : ''"
    :disabled="! viewName.trim()"
    @click="{{ $save }}"
>
    @lang('admin::app.components.datagrid.filters.saved-filters.save')
</button>
