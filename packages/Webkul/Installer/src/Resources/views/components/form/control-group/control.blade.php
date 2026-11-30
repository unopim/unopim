@props([
    'type' => 'text',
    'name' => '',
    'reveal' => false,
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

    /**
     * Adds a show/hide toggle to a password input. The visibility flag is the
     * `showPassword` data property of the enclosing Vue app, so a parent can
     * reveal several fields at once (e.g. password and its confirmation).
     */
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
            <div style="position: relative;">
        @endif

        <v-field
            name="{{ $name }}"
            v-slot="{ field }"
            {{ $attributes->only(['value', ':value', 'v-model', 'rules', ':rules', 'label', ':label']) }}
        >
            <input
                @if ('' !== $controlId) id="{{ $controlId }}" @endif
                @if ($revealable) :type="showPassword ? 'text' : 'password'" @else type="{{ $type }}" @endif
                @if ($revealable) :type="showPassword ? 'text' : 'password'" @else type="{{ $type }}" @endif
                name="{{ $name }}"
                v-bind="field"
                :class="[errors['{{ $name }}'] ? 'border border-red-600 hover:border-red-600' : '']"
                {{ $attributes->except(['value', ':value', 'v-model', 'rules', ':rules', 'label', ':label'])->merge(['class' => 'text-[14px] text-gray-600 appearance-none border rounded-md w-full py-2 px-3 transition-all hover:border-gray-400'] + $accessibleName) }}
                @if ($revealable) style="padding-inline-end: 2.5rem;" @endif
            >
        </v-field>

        @if ($revealable)
                <button
                    type="button"
                    class="text-gray-500 hover:text-gray-700"
                    style="position: absolute; top: 0; bottom: 0; inset-inline-end: 0; display: flex; align-items: center; padding: 0 0.75rem; background: none; border: 0; cursor: pointer;"
                    :aria-label="showPassword ? @js(trans('installer::app.installer.index.create-administrator.hide-password')) : @js(trans('installer::app.installer.index.create-administrator.show-password'))"
                    :title="showPassword ? @js(trans('installer::app.installer.index.create-administrator.hide-password')) : @js(trans('installer::app.installer.index.create-administrator.show-password'))"
                    @click="showPassword = ! showPassword"
                >
                    <span :class="showPassword ? 'icon-view-close' : 'icon-view'" style="font-size: 1.5rem;" aria-hidden="true"></span>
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