@props([
    'type' => 'text',
    'name' => '',
    'reveal' => false,
])

@php
    $labelledBy = 'hidden' === $type ? null : pull_form_label_id();

    $accessibleName = match (true) {
        'hidden' === $type, $attributes->hasAny(['aria-label', ':aria-label', 'aria-labelledby', ':aria-labelledby', 'id']) => [],
        $attributes->has(':label') => [':aria-label' => $attributes->get(':label')],
        $attributes->has('label')  => ['aria-label' => $attributes->get('label')],
        null !== $labelledBy       => ['aria-labelledby' => $labelledBy],
        default                    => [],
    };

    $revealable = 'password' === $type && filter_var($reveal, FILTER_VALIDATE_BOOLEAN);

    $controlId = (string) $attributes->get('id');

    /** Re-emitted from $controlId so the label sharing this bag does not duplicate the id. */
    $attributes = $attributes->except(['id']);
@endphp

@switch($type)
    @case('hidden')
    @case('text')
    @case('email')
    @case('password')
    @case('number')
        @if ($revealable)
            <div class="relative">
        @endif

        <v-field
            name="{{ $name }}"
            v-slot="{ field }"
            {{ $attributes->only(['value', ':value', 'v-model', 'rules', ':rules', 'label', ':label']) }}
        >
            <input
                @if ('' !== $controlId) id="{{ $controlId }}" @endif
                @if ($revealable) :type="revealed['{{ $name }}'] ? 'text' : 'password'" @else type="{{ $type }}" @endif
                name="{{ $name }}"
                v-bind="field"
                :class="[errors['{{ $name }}'] ? 'border border-red-600 hover:border-red-600' : '']"
                {{ $attributes->except(['value', ':value', 'v-model', 'rules', ':rules', 'label', ':label'])->merge(['class' => 'text-[14px] text-gray-600 appearance-none border rounded-md w-full py-2 px-3 transition-all hover:border-gray-400'.($revealable ? ' pe-10' : '')] + $accessibleName) }}
            >
        </v-field>

        @if ($revealable)
                <button
                    type="button"
                    class="group absolute inset-y-0 end-0 flex items-center px-3 bg-transparent border-0 cursor-pointer"
                    :aria-label="revealed['{{ $name }}'] ? @js(trans('installer::app.installer.index.create-administrator.hide-password')) : @js(trans('installer::app.installer.index.create-administrator.show-password'))"
                    :title="revealed['{{ $name }}'] ? @js(trans('installer::app.installer.index.create-administrator.hide-password')) : @js(trans('installer::app.installer.index.create-administrator.show-password'))"
                    @click="revealed['{{ $name }}'] = ! revealed['{{ $name }}']"
                >
                    <span :class="revealed['{{ $name }}'] ? 'icon-view-close' : 'icon-view'" class="text-[24px] text-gray-500 group-hover:text-gray-700" aria-hidden="true"></span>
                </button>
            </div>
        @endif

        @break

    @case('select')
        <v-field
            name="{{ $name }}"
            v-slot="{ field }"
            {{ $attributes->only(['value', ':value', 'v-model', 'rules', ':rules', 'label', ':label']) }}
        >
            <select
                @if ('' !== $controlId) id="{{ $controlId }}" @endif
                name="{{ $name }}"
                v-bind="field"
                :class="[errors['{{ $name }}'] ? 'border border-red-500' : '']"
                {{ $attributes->except(['value', ':value', 'v-model', 'rules', ':rules', 'label', ':label'])->merge(['class' => 'inline-flex gap-x-1 items-center justify-between text-gray-600 text-[14px] font-normal py-[0.8rem] px-3 w-full bg-white border border-gray-300 rounded-md cursor-pointer transition-all hover:border-gray-400'] + $accessibleName) }}
            >
                {{ $slot }}
            </select>
        </v-field>

        @break

    @case('checkbox')
        <v-field
            v-slot="{ field }"
            name="{{ $name }}"
            type="checkbox"
            class="hidden"
            {{ $attributes->only(['value', ':value', 'v-model', 'rules', ':rules', 'label', ':label']) }}
        >
            <input
                @if ('' !== $controlId) id="{{ $controlId }}" @endif
                type="checkbox"
                name="{{ $name }}"
                v-bind="field"
                class="sr-only peer"
                {{ $attributes->except(['rules', 'label', ':label'])->merge($accessibleName) }}
            />

            <v-checkbox-handler
                :field="field"
                checked="{{ $attributes->get('checked') }}"
            >
            </v-checkbox-handler>
        </v-field>

        <label
            class="icon-checkbox-normal text-[24px] peer-checked:icon-checkbox-active peer-checked:text-primary-700  cursor-pointer"
            {{ $attributes->except(['value', ':value', 'v-model', 'rules', ':rules', 'label', ':label']) }}
        >
        </label>

        @break
@endswitch