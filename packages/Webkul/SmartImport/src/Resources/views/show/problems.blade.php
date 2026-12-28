@php
    $fixable = array_slice(array_filter($problems, fn (array $problem): bool => in_array($problem['solution'], ['option', 'text'], true)), 0, 100, true);

    $answered = array_slice($answers, 0, 100);

    $hasOptions = array_any($fixable, fn (array $problem): bool => $problem['solution'] === 'option');

    $switches = array_filter([
        'create_options'   => $hasOptions && bouncer()->hasPermission('catalog.attributes.edit') ? 'review.create-options' : null,
        'create_categories' => array_any($problems, fn (array $problem): bool => $problem['code'] === 'unknown_category') && bouncer()->hasPermission('catalog.categories.create') ? 'review.create-categories' : null,
        'create_families'  => array_any($problems, fn (array $problem): bool => $problem['code'] === 'family_unknown') && bouncer()->hasPermission('catalog.families.create') ? 'review.create-families' : null,
        'leave_empty'      => $hasOptions ? 'review.leave-empty' : null,
        'include_warnings' => ($run->totals['warning'] ?? 0) || ($run->definition['options']['include_warnings'] ?? false) ? 'settings.include-warnings' : null,
    ]);

    $groups = array_filter([
        'file-title' => array_filter($problems, fn (array $problem, int $index): bool => ! isset($fixable[$index]) && ! in_array($problem['level'] ?? '', ['warn', 'note'], true), ARRAY_FILTER_USE_BOTH),
        'warn-title' => array_filter($problems, fn (array $problem, int $index): bool => ! isset($fixable[$index]) && in_array($problem['level'] ?? '', ['warn', 'note'], true), ARRAY_FILTER_USE_BOTH),
    ]);
@endphp

<x-admin::form
    id="smart-import-form"
    ajax
    :hide-save-when-tracked="false"
    method="PUT"
    :action="route('admin.smart_imports.fixes', $run->id)"
>
    <div class="flex gap-2.5 mt-3.5 max-xl:flex-wrap">
        <div class="flex flex-col gap-2 flex-1 min-w-0 max-xl:flex-auto">
            @if ($ready && bouncer()->hasPermission('data_transfer.smart_imports.execute'))
                <div class="flex flex-wrap items-center justify-between gap-4 rounded bg-white p-4 box-shadow dark:bg-cherry-900">
                    <p class="text-sm text-gray-600 dark:text-gray-300">
                        {{ trans_choice('smart-import::app.review.ready-note', $ready, ['total' => $run->totals['rows'] ?? $ready]) }}
                    </p>

                    <button
                        type="button"
                        class="secondary-button"
                        @click="$emitter.emit('smart-import:import')"
                    >
                        {{ trans_choice('smart-import::app.actions.import', $ready) }}
                    </button>
                </div>
            @endif

            @if ($problems === [])
                <x-admin::list.empty-state
                    icon="icon-done"
                    :title="trans('smart-import::app.review.no-problems')"
                    class="bg-white dark:bg-cherry-900"
                />
            @endif

            @if ($fixable !== [])
                <div class="p-4 bg-white dark:bg-cherry-900 rounded box-shadow">
                    <p class="text-base text-gray-800 dark:text-white font-semibold mb-4">
                        @lang('smart-import::app.review.fix-title')
                    </p>

                    @foreach ($fixable as $index => $problem)
                        @include('smart-import::show.problem')
                    @endforeach
                </div>
            @endif

            @foreach ($groups as $title => $group)
                <div class="p-4 bg-white dark:bg-cherry-900 rounded box-shadow">
                    <p class="text-base text-gray-800 dark:text-white font-semibold mb-4">
                        @lang("smart-import::app.review.{$title}")
                    </p>

                    <div class="overflow-x-auto">
                        <x-admin::table>
                            <x-admin::table.thead>
                                <x-admin::table.thead.tr>
                                    <x-admin::table.th>@lang('smart-import::app.review.problem')</x-admin::table.th>
                                    <x-admin::table.th>@lang('smart-import::app.review.what-to-do')</x-admin::table.th>
                                    <x-admin::table.th>@lang('smart-import::app.review.rows')</x-admin::table.th>
                                </x-admin::table.thead.tr>
                            </x-admin::table.thead>

                            <x-admin::table.tbody>
                                @foreach ($group as $problem)
                                    <x-admin::table.tbody.tr>
                                        <x-admin::table.td v-pre>
                                            <p class="whitespace-normal break-words">{{ $problem['label'] }}</p>

                                            <p class="whitespace-normal break-words text-xs text-gray-500 dark:text-gray-400">
                                                {{ implode(', ', $problem['examples'] ?? []) }}{{ $problem['rows'] > count($problem['examples'] ?? []) ? ' …' : '' }}
                                            </p>
                                        </x-admin::table.td>

                                        <x-admin::table.td>
                                            @if ($problem['advice'] === 'mapping')
                                                <a
                                                    href="{{ route('admin.smart_imports.show', array_filter(['id' => $run->id, 'columns' => 1, 'focus' => $problem['focus']])) }}"
                                                    class="text-primary-600 hover:underline"
                                                >
                                                    @lang('smart-import::app.review.advice.mapping')
                                                </a>
                                            @else
                                                @lang('smart-import::app.review.advice.'.$problem['advice'])
                                            @endif
                                        </x-admin::table.td>

                                        <x-admin::table.td>{{ $problem['rows'] }}</x-admin::table.td>
                                    </x-admin::table.tbody.tr>
                                @endforeach
                            </x-admin::table.tbody>
                        </x-admin::table>
                    </div>
                </div>
            @endforeach

            @if ($changes !== [] || ($run->totals['update'] ?? 0))
                <div class="p-4 bg-white dark:bg-cherry-900 rounded box-shadow">
                    <p class="text-base text-gray-800 dark:text-white font-semibold mb-4">
                        @lang('smart-import::app.changes.title')
                    </p>

                    @if ($changes === [])
                        <p class="text-sm text-gray-600 dark:text-gray-300">
                            @lang('smart-import::app.changes.none')
                        </p>
                    @else
                        <div class="overflow-x-auto">
                            <x-admin::table>
                                <x-admin::table.tbody>
                                    @foreach ($changes as $change)
                                        <x-admin::table.tbody.tr>
                                            <x-admin::table.td v-pre>{{ $change['label'] }}</x-admin::table.td>

                                            <x-admin::table.td>{{ trans_choice('smart-import::app.changes.count', $change['count']) }}</x-admin::table.td>
                                        </x-admin::table.tbody.tr>
                                    @endforeach
                                </x-admin::table.tbody>
                            </x-admin::table>
                        </div>
                    @endif
                </div>
            @endif

            @if ($answered !== [])
                <x-admin::accordion
                    :title="trans('smart-import::app.review.answers').' ('.count($answers).')'"
                    :is-active="false"
                >
                    <x-slot:content>
                        @foreach ($answered as $index => $problem)
                            @include('smart-import::show.problem', ['index' => "a{$index}"])
                        @endforeach
                    </x-slot>
                </x-admin::accordion>
            @endif
        </div>

        @if ($switches !== [])
            <div class="flex flex-col gap-2 w-[360px] max-w-full max-xl:w-full xl:sticky xl:top-4 xl:self-start">
                <x-admin::accordion :title="trans('smart-import::app.settings.title')">
                    <x-slot:content>
                        @foreach ($switches as $switch => $label)
                            <x-admin::form.control-group>
                                <x-admin::form.control-group.label>
                                    @lang("smart-import::app.{$label}")
                                </x-admin::form.control-group.label>

                                <x-admin::form.control-group.control type="hidden" :name="$switch" value="0" unbound />

                                <x-admin::form.control-group.control
                                    type="switch"
                                    name="{{ $switch }}"
                                    value="1"
                                    :label="trans('smart-import::app.'.$label)"
                                    :checked="(bool) ($run->definition['options'][$switch] ?? false)"
                                />
                            </x-admin::form.control-group>
                        @endforeach
                    </x-slot>
                </x-admin::accordion>
            </div>
        @endif
    </div>
</x-admin::form>
