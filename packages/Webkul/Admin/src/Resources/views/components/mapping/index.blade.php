@props([
    'headings' => [],
    'hasActions' => false,
    'columns' => null,
    'actionsHeading' => null,
])

@php
    $grid = ($columns ?? count($headings)) >= 3 ? 'grid-cols-3' : 'grid-cols-2';
@endphp

<div {{ $attributes }}>
    @if ($headings !== [] || isset($toolbar))
        <div
            class="js-mapping-head sticky z-10 bg-white dark:bg-cherry-900"
            style="top: var(--mapping-head-top, 0px)"
        >
            @isset($toolbar)
                <div class="flex flex-wrap items-center justify-between gap-2 border-b px-4 py-2 text-xs text-gray-600 dark:border-cherry-800 dark:text-gray-300">
                    {{ $toolbar }}
                </div>
            @endisset

            @if ($headings !== [])
                <div class="flex items-center gap-2 border-b bg-primary-50 px-4 py-2.5 text-sm font-semibold text-gray-600 max-sm:hidden dark:border-cherry-800 dark:bg-cherry-800 dark:text-gray-300">
                    <div class="grid min-w-0 flex-1 items-center gap-4 {{ $grid }}">
                        @foreach ($headings as $heading)
                            <span>{{ $heading }}</span>
                        @endforeach
                    </div>

                    @if ($hasActions)
                        <div class="w-28 shrink-0">
                            {{ $actions ?? $actionsHeading }}
                        </div>
                    @endif
                </div>
            @endif
        </div>
    @endif

    {{ $slot }}
</div>

@pushOnce('scripts')
    <script type="module">
        const placeMappingHeads = () => {
            const header = document.querySelector('.js-sticky-header');
            const top = header ? header.offsetHeight + parseFloat(getComputedStyle(header).top || 0) : 0;

            document.documentElement.style.setProperty('--mapping-head-top', `${top}px`);
        };

        placeMappingHeads();

        const header = document.querySelector('.js-sticky-header');

        if (header) {
            new ResizeObserver(placeMappingHeads).observe(header);
        }
    </script>
@endPushOnce
