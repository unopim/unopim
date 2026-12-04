<p {{ $attributes->merge(['class' => 'mt-1.5 flex items-start gap-1.5 text-xs text-gray-600 dark:text-gray-300']) }}>
    <span
        class="icon-information shrink-0 text-base leading-4 text-gray-500 dark:text-gray-400"
        aria-hidden="true"
    ></span>

    <span>{{ $slot }}</span>
</p>
