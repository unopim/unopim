@props(['drawer' => false])

@php
    $prefix = $drawer ? 'drawer-' : '';
    $shareId = $drawer ? 'drawer_share_saved_filter' : 'share_saved_filter';
    $save = $drawer ? 'saveViewFromDrawer()' : 'saveView()';
@endphp

<input
    aria-label="@lang('admin::app.components.datagrid.filters.saved-filters.name')"
    type="text"
    data-{{ $prefix }}view-name
    @class([
        'w-full rounded-md border bg-white px-3 py-1.5 text-sm text-gray-600 transition-all hover:border-gray-400 focus:border-gray-400 focus:outline-none dark:border-cherry-800 dark:text-gray-300 dark:hover:border-gray-400',
        'dark:bg-cherry-900' => $drawer,
        'dark:bg-cherry-800' => ! $drawer,
    ])
    placeholder="@lang('admin::app.components.datagrid.filters.saved-filters.name')"
    v-model="viewName"
    @keyup.enter="{{ $save }}"
/>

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

    <label
        class="cursor-pointer text-xs font-medium text-gray-600 dark:text-gray-300"
        for="{{ $shareId }}"
    >
        @lang('admin::app.components.datagrid.filters.saved-filters.share')
    </label>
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
