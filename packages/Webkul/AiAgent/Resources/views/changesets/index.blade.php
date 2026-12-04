<x-admin::layouts>
    <x-slot:title>
        @lang('ai-agent::app.changesets.index.title')
    </x-slot:title>

    <div class="flex justify-between items-center">
        <p class="text-xl text-gray-800 dark:text-slate-50 font-bold">
            @lang('ai-agent::app.changesets.index.title')
        </p>
    </div>

    {!! view_render_event('unopim.admin.ai-agent.changesets.list.before') !!}

    <x-admin::datagrid :src="route('ai-agent.changesets.index')" />

    {!! view_render_event('unopim.admin.ai-agent.changesets.list.after') !!}
</x-admin::layouts>
