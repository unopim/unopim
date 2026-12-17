@if ($paginator->hasPages())
    <div class="flex justify-end gap-4 p-4 text-sm">
        @if ($paginator->previousPageUrl())
            <a href="{{ $paginator->previousPageUrl() }}" class="text-primary-700 dark:text-primary-300 font-semibold">@lang('admin::app.components.datagrid.toolbar.pagination.previous-page')</a>
        @endif

        @if ($paginator->nextPageUrl())
            <a href="{{ $paginator->nextPageUrl() }}" class="text-primary-700 dark:text-primary-300 font-semibold">@lang('admin::app.components.datagrid.toolbar.pagination.next-page')</a>
        @endif
    </div>
@endif
