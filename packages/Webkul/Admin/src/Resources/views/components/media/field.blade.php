@props([
    'type'       => 'image',
    'name'       => '',
    'instructions' => '',
])

{!! view_render_event('unopim.admin.media.'.$type.'.before', ['name' => $name]) !!}

{{ $slot }}

@if (! empty(trim($instructions)))
    <x-admin::form.control-group.help class="whitespace-pre-line"><span v-pre>{{ $instructions }}</span></x-admin::form.control-group.help>
@endif

{!! view_render_event('unopim.admin.media.'.$type.'.after', ['name' => $name]) !!}

{{-- Register the shared leaves once so containers can reference the Vue tags. --}}
<x-admin::media.card v-if="false" />
<x-admin::media.add-tile v-if="false" />
