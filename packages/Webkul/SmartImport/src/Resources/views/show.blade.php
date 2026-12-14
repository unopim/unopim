@php
    $canCreate = bouncer()->hasPermission('data_transfer.smart_imports.create');
    $canExecute = bouncer()->hasPermission('data_transfer.smart_imports.execute');
    $ready = $run->state === \Webkul\SmartImport\Enums\RunState::Ready ? ($run->totals['ready'] ?? 0) : 0;
    $isStuck = $run->state === \Webkul\SmartImport\Enums\RunState::Ready && ! $ready;
    $confirm = trans('smart-import::app.review.confirm', ['new' => $run->totals['new'] ?? 0, 'update' => $run->totals['update'] ?? 0]);
    $skipped = ($run->totals['rows'] ?? 0) - ($run->totals['ready'] ?? 0) - ($run->totals['imported'] ?? 0);

    $import = [
        'title'   => trans_choice('smart-import::app.actions.import', $ready),
        'message' => $skipped > 0 ? $confirm.' '.trans_choice('smart-import::app.review.left-out', $skipped) : $confirm,
    ];
@endphp

<x-admin::layouts>
    <x-slot:title>
        {{ $run->file_name }}
    </x-slot>

    <div class="js-sticky-header sticky -top-3 z-[9999] -mx-4 -mt-3 border-b border-gray-200 bg-white transition-shadow dark:border-gray-800 dark:bg-cherry-800">
        <div class="bg-primary-50 bg-opacity-50 px-4 pt-3 dark:bg-transparent">
            <x-admin::layouts.edit-page-header
                :title="'#'.$run->id"
                :back-url="route('admin.smart_imports.index')"
                :back-label="trans('smart-import::app.actions.back')"
                :save-label="in_array($tab, ['columns', 'problems'], true) && $canCreate ? trans('smart-import::app.actions.check') : null"
                form="smart-import-form"
                :sticky="false"
            >
                <x-slot:heading>
                    <span class="flex items-center gap-2">
                        <span v-pre>{{ $run->file_name }}</span>

                        <x-admin::badge :variant="$isStuck ? 'warning' : $run->state->badgeVariant()">
                            {{ $isStuck ? trans('smart-import::app.review.none-ready') : $run->state->label() }}
                        </x-admin::badge>
                    </span>
                </x-slot>

                <x-slot:actions>
                    @if ($run->file_path && $canExecute)
                        <a
                            href="{{ route('admin.smart_imports.file', $run->id) }}"
                            class="transparent-button"
                            download
                        >
                            @lang('smart-import::app.actions.file')
                        </a>
                    @endif

                    @if ($canExecute && $tab !== '' && $tab !== 'columns' && ($skipped > 0 || $problems !== []))
                        <a
                            href="{{ route('admin.smart_imports.report', $run->id) }}"
                            class="transparent-button"
                            download
                        >
                            @lang('smart-import::app.review.download')
                        </a>
                    @endif

                    @if ($tab === 'products' && $ready && $canExecute)
                        <button
                            type="button"
                            class="primary-button"
                            @click="$emitter.emit('smart-import:import')"
                        >
                            {{ trans_choice('smart-import::app.actions.import', $ready) }}
                        </button>
                    @endif

                    @if ($run->job_track_id && bouncer()->hasPermission('data_transfer.job_tracker'))
                        <a
                            href="{{ route('admin.settings.data_transfer.tracker.view', $run->job_track_id) }}"
                            class="secondary-button"
                        >
                            @lang('smart-import::app.actions.tracker')
                        </a>
                    @endif

                    @if (($run->totals['imported'] ?? 0) && bouncer()->hasPermission('catalog.products'))
                        <a
                            href="{{ route('admin.catalog.products.index') }}"
                            class="primary-button"
                        >
                            @lang('smart-import::app.actions.products')
                        </a>
                    @endif
                </x-slot>
            </x-admin::layouts.edit-page-header>

            <x-admin::layouts.edit-tabs
                :items="$tabs"
                :active="$tab"
            />
        </div>
    </div>

    <x-admin::layouts.sticky-header-dropdown-guard />

    <div class="pt-4">
        @if ($run->error)
            <x-admin::list.empty-state
                icon="icon-information"
                :title="$run->state->label()"
                :description="$run->errorMessage()"
                class="bg-white dark:bg-cherry-900"
                v-pre
            />
        @endif

        @if ($missingMedia = \Webkul\SmartImport\Publishing\Outcome::mediaMissing($run->totals ?? []))
            @if (in_array($run->state, [\Webkul\SmartImport\Enums\RunState::Completed, \Webkul\SmartImport\Enums\RunState::CompletedWithErrors, \Webkul\SmartImport\Enums\RunState::CompletedWithWarnings], true))
                <div class="mb-3 rounded border border-gray-200 bg-white p-3 text-sm text-gray-600 dark:border-cherry-700 dark:bg-cherry-900 dark:text-gray-300">
                    {{ trans_choice('smart-import::app.media.missing', $missingMedia) }}
                </div>
            @endif
        @endif

        @if ($run->state->isBusy())
            @include('smart-import::show.busy')
        @elseif ($tab !== '')
            @include("smart-import::show.{$tab}")
        @endif
    </div>

    @include('smart-import::show.actions')

    @pushOnce('scripts')
        <script type="module">
            new MutationObserver(() => {
                const headerSave = document.querySelector('.js-sticky-header button[type="submit"][form="smart-import-form"]');

                if (headerSave) {
                    headerSave.style.display = document.body.classList.contains('unsaved-bar-open') ? 'none' : '';
                }
            }).observe(document.body, { attributes: true, attributeFilter: ['class'] });
        </script>
    @endPushOnce
</x-admin::layouts>
