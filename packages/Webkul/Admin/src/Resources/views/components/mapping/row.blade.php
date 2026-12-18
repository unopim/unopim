@aware([
    'headings' => [],
    'hasActions' => false,
    'columns' => null,
])

@props([
    'label',
    'hint' => null,
    'hintTitle' => null,
    'required' => false,
])

@php
    $grid = ($columns ?? count($headings)) >= 3 ? 'grid-cols-3' : 'grid-cols-2';
@endphp

<div {{ $attributes->merge(['class' => 'flex items-center gap-2 border-b px-4 py-3 last:border-b-0 dark:border-cherry-800']) }}>
    <div class="grid min-w-0 flex-1 items-center gap-4 {{ $grid }} max-sm:grid-cols-1">
        <div class="min-w-0">
            <x-admin::form.control-group.label
                :class="$required ? '!mb-0 required' : '!mb-0'"
                v-pre
            >
                {{ $label }}
            </x-admin::form.control-group.label>

            @isset($description)
                {{ $description }}
            @elseif ($hint !== null && $hint !== '')
                <p
                    class="mt-0.5 truncate text-xs text-gray-500 dark:text-gray-400"
                    @if ($hintTitle) title="{{ $hintTitle }}" @endif
                    v-pre
                >
                    {{ $hint }}
                </p>
            @endisset
        </div>

        {{ $slot }}
    </div>

    @if ($hasActions)
        <div class="flex w-28 shrink-0 items-center justify-end gap-1">
            {{ $actions ?? '' }}
        </div>
    @endif
</div>
