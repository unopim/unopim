<p {{ $attributes->merge(['class' => 'mt-1.5 flex items-start gap-1 text-xs text-gray-500 dark:text-gray-400']) }}>
    <span
        class="icon-information mt-0.5 shrink-0 text-sm text-gray-400 dark:!text-gray-500"
        aria-hidden="true"
    ></span>

    <span>{{ $slot }}</span>
</p>
