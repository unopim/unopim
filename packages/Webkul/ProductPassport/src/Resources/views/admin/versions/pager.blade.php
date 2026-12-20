@if ($paginator->hasPages())
    <div class="flex justify-end gap-4 p-4 text-sm">
        @if ($paginator->previousPageUrl())
            <a href="{{ $paginator->previousPageUrl() }}" class="font-semibold text-primary-700 dark:text-primary-300">@lang('admin::app.components.datagrid.toolbar.pagination.previous-page')</a>
        @endif

        @if ($paginator->nextPageUrl())
            <a href="{{ $paginator->nextPageUrl() }}" class="font-semibold text-primary-700 dark:text-primary-300">@lang('admin::app.components.datagrid.toolbar.pagination.next-page')</a>
        @endif
    </div>
@endif
