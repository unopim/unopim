@props([
    'leaf' => null,
])

@php
    $trail = isset($menu) ? $menu->getActiveTrail() : [];

    $currentPath = trim((string) parse_url(Request::url(), PHP_URL_PATH), '/');

    $deepest = end($trail) ?: null;

    $leafIsCurrent = $deepest && trim((string) parse_url($deepest['url'], PHP_URL_PATH), '/') === $currentPath;

    $ancestors = $leafIsCurrent ? array_slice($trail, 0, -1) : $trail;

    $leafLabel = $leafIsCurrent && $deepest ? trans($deepest['name']) : $leaf;
@endphp

@if (! empty($ancestors))
    <nav
        aria-label="{{ trans('admin::app.components.layouts.breadcrumbs.label') }}"
        class="flex flex-wrap items-center gap-1.5 text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400"
    >
        @foreach ($ancestors as $crumb)
            <a
                href="{{ $crumb['url'] }}"
                class="text-gray-600 hover:text-unopim-primary hover:text-primary-700 dark:text-gray-300 dark:hover:text-primary-400"
            >
                @lang($crumb['name'])
            </a>

            <span
                class="text-gray-300 dark:text-gray-600"
                aria-hidden="true"
            >/</span>
        @endforeach

        @if ($leafLabel)
            <span
                class="text-gray-500 dark:text-gray-400"
                aria-current="page"
                v-pre
            >
                {{ $leafLabel }}
            </span>
        @endif
    </nav>
@endif
