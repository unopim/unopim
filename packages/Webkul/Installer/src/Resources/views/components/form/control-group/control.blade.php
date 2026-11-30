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
                    <svg v-if="! showPassword" xmlns="http://www.w3.org/2000/svg" style="width: 1.25rem; height: 1.25rem;" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.04 12.32a1 1 0 0 1 0-.64C3.42 7.51 7.36 4.5 12 4.5s8.58 3.01 9.96 7.18a1 1 0 0 1 0 .64C20.58 16.49 16.64 19.5 12 19.5s-8.58-3.01-9.96-7.18Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>
                    <svg v-else xmlns="http://www.w3.org/2000/svg" style="width: 1.25rem; height: 1.25rem;" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.22A10.48 10.48 0 0 0 2.04 12c1.39 4.17 5.33 7.18 9.96 7.18 1.99 0 3.84-.55 5.42-1.51M6.23 6.23A10.45 10.45 0 0 1 12 4.82c4.64 0 8.58 3.01 9.96 7.18a10.5 10.5 0 0 1-4.29 5.41M6.23 6.23 3 3m3.23 3.23 3.65 3.65m7.79 7.79L21 21m-3.33-3.33-3.55-3.55m0 0a3 3 0 1 0-4.24-4.24m4.24 4.24L9.88 9.88"/></svg>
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