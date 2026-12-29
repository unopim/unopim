@if ($passportChannel !== null && $passportEnabled)
<x-admin::product.section-drawer
    id="passport"
    :title="trans('passport::app.catalog.products.edit.passport.title')"
    :subtitle="trans('passport::app.catalog.products.edit.passport.subtitle')"
    icon="icon-file"
>
    <x-slot:toggle>
        <x-admin::product.section-card
            id="passport"
            :title="trans('passport::app.catalog.products.edit.passport.title')"
            icon="icon-file"
        >
            <span data-passport-summary>
                {{ trans('passport::app.catalog.products.edit.passport.published-summary', [
                    'published' => $passportPublishedIds->count(),
                    'total'     => $passportRows->count(),
                ]) }}
            </span>
        </x-admin::product.section-card>
    </x-slot:toggle>

    <x-slot:headerActions>
        @if ($passportCanPublish)
            <button
                type="button"
                class="passport-publish-all-btn primary-button shrink-0"
                data-gated="{{ $passportPublishGated ? 1 : 0 }}"
                data-locale-ids="{{ json_encode($passportRows->where('ready', true)->pluck('locale_id')->values()) }}"
                title="{{ ! $passportPublicAccess
                    ? trans('passport::app.publications.public-access-disabled')
                    : ($passportOffline
                        ? $passportOfflineMessage
                        : ($passportRows->every('ready')
                            ? trans('passport::app.catalog.products.edit.passport.publish-all')
                            : trans('passport::app.catalog.products.edit.passport.publish-blocked'))) }}"
                @disabled($passportPublishGated || ! $passportRows->every('ready'))
            >
                {{ trans('passport::app.catalog.products.edit.passport.publish-all') }}
            </button>
        @endif
    </x-slot:headerActions>

    <x-slot:content>
        <div
            id="passport-panel"
            data-product-id="{{ $product->id }}"
            data-current-locale-id="{{ $passportCurrentLocaleId }}"
            data-current-locale-code="{{ core()->getRequestedLocaleCode() }}"
            data-channel-id="{{ $passportChannel->id }}"
            data-channel-code="{{ $passportChannel->code }}"
            data-republish-url="{{ $passportRepublishUrl }}"
            class="grid gap-2.5"
        >
            @if (! $passportPublicAccess)
                <div class="p-4 bg-white dark:bg-cherry-900 rounded box-shadow flex flex-wrap items-center gap-2.5">
                    <x-admin::badge variant="warning">
                        @lang('passport::app.catalog.products.edit.passport.public-access-badge')
                    </x-admin::badge>

                    <p class="text-xs text-gray-600 dark:text-gray-300">
                        @lang('passport::app.publications.public-access-disabled')
                    </p>

                    @if ($passportSettingsUrl !== null)
                        <a
                            href="{{ $passportSettingsUrl }}"
                            class="text-xs text-primary-600 dark:text-primary-400 underline"
                        >
                            @lang('passport::app.catalog.products.edit.passport.public-access-settings')
                        </a>
                    @endif
                </div>
            @endif

            @if ($passportOffline)
                <div class="p-4 bg-white dark:bg-cherry-900 rounded box-shadow flex items-center gap-2.5">
                    <x-admin::badge variant="danger">
                        {{ $passportStatusLabel }}
                    </x-admin::badge>

                    <p class="text-xs text-gray-600 dark:text-gray-300">
                        {{ $passportOfflineMessage }}
                    </p>
                </div>
            @endif

            <div class="p-4 bg-white dark:bg-cherry-900 rounded box-shadow flex flex-wrap justify-between items-center gap-4">
                <p class="text-xs text-gray-500 dark:text-gray-400">
                    @if ($passportAutoPublish)
                        {{ trans('passport::app.catalog.products.edit.passport.auto-publish-on') }}
                    @else
                        {{ trans('passport::app.catalog.products.edit.passport.auto-publish-off') }}
                    @endif
                </p>

                <p
                    id="passport-total-views"
                    class="text-xs text-gray-600 dark:text-gray-300 whitespace-nowrap"
                >
                    {{ trans('passport::app.catalog.products.edit.passport.total-views', ['count' => $passportViews]) }}
                </p>
            </div>

            <div class="bg-white dark:bg-cherry-900 rounded box-shadow min-w-0">
                <x-admin::tabs position="left">
                    <x-admin::tabs.item
                        :title="trans('passport::app.catalog.products.edit.passport.tabs.locales')"
                        value="passport-locales"
                        :is-selected="true"
                    >
                        <div class="passport-locales-table overflow-x-auto">
                            <x-admin::table class="min-w-0">
                                <x-admin::table.thead>
                                    <x-admin::table.thead.tr>
                                        <x-admin::table.th>{{ trans('passport::app.catalog.products.edit.passport.locale') }}</x-admin::table.th>
                                        <x-admin::table.th>{{ trans('passport::app.catalog.products.edit.passport.version') }}</x-admin::table.th>
                                        <x-admin::table.th>{{ trans('passport::app.catalog.products.edit.passport.published-at') }}</x-admin::table.th>
                                        <x-admin::table.th>{{ trans('passport::app.catalog.products.edit.passport.missing-fields') }}</x-admin::table.th>
                                        <x-admin::table.th class="text-right">{{ trans('passport::app.catalog.products.edit.passport.actions') }}</x-admin::table.th>
                                    </x-admin::table.thead.tr>
                                </x-admin::table.thead>

                                <x-admin::table.tbody>
                                    @foreach ($passportRows as $row)
                                        <x-admin::table.tbody.tr
                                            data-locale-code="{{ $row['locale_code'] }}"
                                            class="border-t border-gray-200 dark:border-gray-800"
                                        >
                                            <x-admin::table.td>{{ $row['locale_code'] }}</x-admin::table.td>

                                            <x-admin::table.td data-passport-version="{{ $row['locale_id'] }}">{{ $row['version'] ?? trans('passport::app.catalog.products.edit.passport.not-published') }}</x-admin::table.td>

                                            <x-admin::table.td data-passport-published-at="{{ $row['locale_id'] }}">{{ $row['published_at'] ?? '—' }}</x-admin::table.td>

                                            @php
                                                $missingState = \Illuminate\Support\Arr::only($row, [
                                                    'ready', 'missing_count', 'missing_fields', 'template_url',
                                                ]);
                                            @endphp

                                            <x-admin::table.td>
                                                <v-passport-missing
                                                    :locale-id="{{ $row['locale_id'] }}"
                                                    :initial="{{ \Illuminate\Support\Js::from($missingState) }}"
                                                ></v-passport-missing>
                                            </x-admin::table.td>

                                            <x-admin::table.td>
                                                <div class="flex items-center justify-end gap-2.5">
                                                    @if (! empty($row['preview_url']))
                                                        <a
                                                            href="{{ $row['preview_url'] }}"
                                                            target="_blank"
                                                            rel="noopener"
                                                            class="secondary-button"
                                                        >
                                                            @lang('passport::app.catalog.products.edit.passport.preview')
                                                        </a>
                                                    @endif

                                                    @if ($passportCanPublish)
                                                        <button
                                                            type="button"
                                                            class="passport-publish-btn primary-button"
                                                            data-gated="{{ $passportPublishGated ? 1 : 0 }}"
                                                            data-locale-id="{{ $row['locale_id'] }}"
                                                            title="{{ ! $passportPublicAccess
                                                                ? trans('passport::app.publications.public-access-disabled')
                                                                : ($passportOffline
                                                                    ? $passportOfflineMessage
                                                                    : ($row['ready']
                                                                        ? trans('passport::app.catalog.products.edit.passport.publish')
                                                                        : trans('passport::app.catalog.products.edit.passport.publish-blocked'))) }}"
                                                            @disabled($passportPublishGated || ! $row['ready'])
                                                        >
                                                            {{ $row['version'] === null
                                                                ? trans('passport::app.catalog.products.edit.passport.publish')
                                                                : trans('passport::app.catalog.products.edit.passport.republish') }}
                                                        </button>
                                                    @endif

                                                    <v-passport-actions
                                                        :locale-id="{{ $row['locale_id'] }}"
                                                        :initial-links="{{ \Illuminate\Support\Js::from(\Illuminate\Support\Arr::only($row, ['operator_link', 'authority_link', 'carrier_link'])) }}"
                                                    ></v-passport-actions>
                                                </div>
                                            </x-admin::table.td>
                                        </x-admin::table.tbody.tr>
                                    @endforeach
                                </x-admin::table.tbody>
                            </x-admin::table>
                        </div>
                    </x-admin::tabs.item>

                    <x-admin::tabs.item
                        :title="trans('passport::app.catalog.products.edit.passport.tabs.history')"
                        value="passport-history"
                    >
                        @if ($passportVersions->isEmpty())
                            <p class="py-6 text-sm text-gray-500 dark:text-gray-400 text-center">
                                @lang('passport::app.publications.versions.no-versions')
                            </p>
                        @else
                            <div class="overflow-x-auto">
                                <x-admin::table>
                                    <x-admin::table.thead>
                                        <x-admin::table.thead.tr>
                                            <x-admin::table.th>@lang('passport::app.publications.versions.locale')</x-admin::table.th>
                                            <x-admin::table.th>@lang('passport::app.publications.versions.version')</x-admin::table.th>
                                            <x-admin::table.th>@lang('passport::app.publications.versions.published-at')</x-admin::table.th>
                                            <x-admin::table.th>@lang('passport::app.publications.versions.published-by')</x-admin::table.th>
                                            <x-admin::table.th>@lang('passport::app.publications.versions.status')</x-admin::table.th>
                                            <x-admin::table.th class="text-right">@lang('passport::app.publications.versions.action')</x-admin::table.th>
                                        </x-admin::table.thead.tr>
                                    </x-admin::table.thead>

                                    <x-admin::table.tbody>
                                        @foreach ($passportVersions as $version)
                                            <x-admin::table.tbody.tr class="border-t border-gray-200 dark:border-gray-800">
                                                <x-admin::table.td>{{ $version->locale?->code }}</x-admin::table.td>

                                                <x-admin::table.td>
                                                    {{ $version->version }}

                                                    @if ($version->is_current)
                                                        <span class="ltr:ml-2 rtl:mr-2 text-xs font-semibold text-primary-600 dark:text-primary-400">
                                                            @lang('passport::app.publications.versions.current-badge')
                                                        </span>
                                                    @endif
                                                </x-admin::table.td>

                                                <x-admin::table.td>{{ $version->published_at }}</x-admin::table.td>

                                                <x-admin::table.td><span v-pre>{{ $version->publishedBy?->name ?? trans('passport::app.publications.versions.system') }}</span></x-admin::table.td>

                                                <x-admin::table.td>
                                                    @if ($version->redacted_at !== null)
                                                        @lang('passport::app.publications.versions.redacted')
                                                    @elseif ($version->is_current)
                                                        @lang('passport::app.publications.versions.current')
                                                    @else
                                                        @lang('passport::app.publications.versions.superseded')
                                                    @endif
                                                </x-admin::table.td>

                                                <x-admin::table.td>
                                                    <div class="flex items-center justify-end">
                                                        @if (! $version->is_current && $version->redacted_at === null && $passportCanPublish)
                                                            <button
                                                                type="button"
                                                                class="passport-republish-btn secondary-button"
                                                                data-version-id="{{ $version->id }}"
                                                                title="{{ $passportPublicAccess
                                                                    ? trans('passport::app.publications.versions.republish')
                                                                    : trans('passport::app.publications.public-access-disabled') }}"
                                                                @disabled(! $passportPublicAccess)
                                                            >
                                                                @lang('passport::app.publications.versions.republish')
                                                            </button>
                                                        @endif
                                                    </div>
                                                </x-admin::table.td>
                                            </x-admin::table.tbody.tr>
                                        @endforeach
                                    </x-admin::table.tbody>
                                </x-admin::table>
                            </div>

                            @if ($passportHistoryUrl !== null && $passportHistoryTotal > $passportVersions->count())
                                <div class="pt-4 text-right">
                                    <a
                                        href="{{ $passportHistoryUrl }}"
                                        class="text-sm font-medium text-primary-600 dark:text-primary-400"
                                    >
                                        {{ trans('passport::app.catalog.products.edit.passport.view-all-versions', ['count' => $passportHistoryTotal]) }}
                                    </a>
                                </div>
                            @endif
                        @endif
                    </x-admin::tabs.item>
                </x-admin::tabs>
            </div>
        </div>
    </x-slot:content>
</x-admin::product.section-drawer>

@pushOnce('scripts')
<script type="text/x-template" id="v-passport-missing-template">
    <template v-if="row.missing_count === null">
        <a
            v-if="row.template_url"
            :href="row.template_url"
            title="{{ trans('passport::app.templates.builder.edit') }}"
        >
            <x-admin::badge variant="danger">
                @lang('passport::app.catalog.products.edit.passport.missing-template')
            </x-admin::badge>
        </a>

        <x-admin::badge
            v-else
            variant="danger"
        >
            @lang('passport::app.catalog.products.edit.passport.missing-template')
        </x-admin::badge>
    </template>

    <x-admin::dropdown
        v-else-if="row.missing_count > 0"
        position="bottom-right"
        :teleport="true"
    >
        <x-slot:toggle>
            <button
                type="button"
                aria-label="{{ trans('passport::app.catalog.products.edit.passport.missing-fields') }}"
            >
                <x-admin::badge variant="danger">
                    @{{ row.missing_count }}
                </x-admin::badge>
            </button>
        </x-slot>

        <x-slot:content class="passport-missing-fields w-80 max-h-80 overflow-y-auto">
            <p class="mb-3 text-sm text-gray-600 dark:text-gray-300">
                @lang('passport::app.catalog.products.edit.passport.publish-blocked')
            </p>

            <div class="grid gap-2">
                <div
                    v-for="field in row.missing_fields"
                    :key="field.code"
                    class="flex items-center justify-between gap-4"
                >
                    <a
                        v-if="field.action_url"
                        :href="field.action_url"
                        data-passport-field-link
                        :data-passport-field-group="field.field_group"
                        :data-passport-per-locale="field.per_locale ? 1 : 0"
                        class="font-medium text-primary-600 hover:text-primary-700 dark:text-primary-300"
                        title="{{ trans('passport::app.templates.builder.edit') }}"
                    >
                        @{{ field.label }}
                    </a>

                    <span
                        v-else
                        class="font-medium text-gray-800 dark:text-white"
                    >
                        @{{ field.label }}
                    </span>

                    <x-admin::badge variant="neutral">
                        @{{ field.source }}
                    </x-admin::badge>
                </div>
            </div>
        </x-slot>
    </x-admin::dropdown>

    <x-admin::badge
        v-else
        variant="success"
    >
        0
    </x-admin::badge>
</script>

<script type="text/x-template" id="v-passport-actions-template">
    <v-dropdown v-if="links.operator_link || links.authority_link || links.carrier_link" position="bottom-right" :teleport="true">
        <template v-slot:toggle>
            <button type="button" class="icon-chevron-down cursor-pointer rounded-md text-2xl leading-none text-gray-500 transition-all hover:text-primary-600 dark:text-gray-400 dark:hover:text-white" aria-label="{{ trans('passport::app.catalog.products.edit.passport.actions') }}"></button>
        </template>
        <template v-slot:menu>
            <ul class="py-4">
                <li v-if="links.operator_link" class="px-4 py-2 text-sm text-gray-600 transition-all hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-cherry-800">
                    <button type="button" class="passport-copy-link-btn" :data-link="links.operator_link" data-label="{{ trans('passport::app.catalog.products.edit.passport.copy-operator-link') }}">@lang('passport::app.catalog.products.edit.passport.copy-operator-link')</button>
                </li>
                <li v-if="links.authority_link" class="px-4 py-2 text-sm text-gray-600 transition-all hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-cherry-800">
                    <button type="button" class="passport-copy-link-btn" :data-link="links.authority_link" data-label="{{ trans('passport::app.catalog.products.edit.passport.copy-authority-link') }}">@lang('passport::app.catalog.products.edit.passport.copy-authority-link')</button>
                </li>
                <li v-if="links.carrier_link" class="px-4 py-2 text-sm text-gray-600 transition-all hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-cherry-800">
                    <a :href="links.carrier_link" download class="block">@lang('passport::app.catalog.products.edit.passport.download-qr')</a>
                </li>
            </ul>
        </template>
    </v-dropdown>
</script>

<script type="module">
    let inflight = null;

    app.component('v-passport-missing', {
        template: '#v-passport-missing-template',

        props: {
            localeId: {
                type: Number,
                required: true,
            },

            initial: {
                type: Object,
                required: true,
            },
        },

        data() {
            return {
                row: { ...this.initial },
            };
        },

        mounted() {
            this.refresh = () => this.fetch();

            this.$emitter.on('form-saved', this.refresh);
        },

        beforeUnmount() {
            this.$emitter.off('form-saved', this.refresh);
        },

        methods: {
            fetch() {
                inflight ??= this.$axios.get(@json($passportReadinessUrl))
                    .then(({ data }) => {
                        window.dispatchEvent(new CustomEvent('passport:readiness', { detail: data }));

                        return data.rows;
                    })
                    .catch((error) => {
                        this.$emitter.emit('add-flash', { type: 'error', message: @json(trans('admin::app.components.form.ajax-error')) });

                        throw error;
                    })
                    .finally(() => { inflight = null; });

                inflight
                    .then((rows) => {
                        const next = rows.find((row) => row.locale_id === this.localeId);

                        if (next) {
                            this.row = next;
                        }
                    })
                    .catch(() => {});
            },
        },
    });

    app.component('v-passport-actions', {
        template: '#v-passport-actions-template',

        props: {
            localeId: { type: Number, required: true },
            initialLinks: { type: Object, required: true },
        },

        data() {
            return { links: { ...this.initialLinks } };
        },

        mounted() {
            this.updateLinks = ({ detail }) => {
                const locale = detail?.find((row) => row.locale_id === this.localeId);

                if (locale) {
                    this.links = {
                        operator_link: locale.operator_link,
                        authority_link: locale.authority_link,
                        carrier_link: locale.carrier_link,
                    };
                }
            };

            window.addEventListener('passport:publication-updated', this.updateLinks);
        },

        beforeUnmount() {
            window.removeEventListener('passport:publication-updated', this.updateLinks);
        },
    });
</script>

<script>
    (function () {
        var publishRoute = '{{ route('admin.catalog.passports.publish', $product->id) }}';
        var csrfToken    = '{{ csrf_token() }}';

        var pollInterval = 2000;
        var pollLimit    = 45;
        var stopped      = false;

        function flash(type, message) {
            window.app.config.globalProperties.$emitter?.emit('add-flash', { type: type, message: message });
        }

        function onReadiness(event) {
            var rows = (event.detail && event.detail.rows) || [];
            var variants = (event.detail && event.detail.variants) || {};
            var publishLabel = @json(trans('passport::app.catalog.products.edit.passport.publish'));
            var blockedLabel = @json(trans('passport::app.catalog.products.edit.passport.publish-blocked'));
            var allLabel = @json(trans('passport::app.catalog.products.edit.passport.publish-all'));

            rows.forEach(function (row) {
                var button = document.querySelector('.passport-publish-btn[data-locale-id="' + row.locale_id + '"]');

                if (! button || button.dataset.gated === '1' || button.dataset.busy === '1') {
                    return;
                }

                button.disabled = ! row.ready;
                button.title = row.ready ? publishLabel : blockedLabel;
            });

            var panel = document.getElementById('passport-panel');
            var current = panel ? rows.find(function (row) { return String(row.locale_id) === panel.dataset.currentLocaleId; }) : null;

            if (current && current.missing_count !== null) {
                var variantClasses = Object.keys(variants).reduce(function (all, name) {
                    return all.concat(variants[name].split(' '));
                }, []);

                document.querySelectorAll('[data-requirement="dpp"][data-attribute-id]').forEach(function (badge) {
                    var indicator = current.requirements[badge.dataset.attributeId];

                    if (! indicator || ! variants[indicator.variant]) {
                        return;
                    }

                    badge.classList.remove.apply(badge.classList, variantClasses);
                    badge.classList.add.apply(badge.classList, variants[indicator.variant].split(' '));
                    badge.title = indicator.title;
                });
            }

            var all = document.querySelector('.passport-publish-all-btn');

            if (all && all.dataset.gated !== '1' && all.dataset.busy !== '1') {
                var everyReady = rows.length > 0 && rows.every(function (row) { return row.ready; });

                all.disabled = ! everyReady;
                all.title = everyReady ? allLabel : blockedLabel;
                all.dataset.localeIds = JSON.stringify(rows.filter(function (row) { return row.ready; }).map(function (row) { return row.locale_id; }));
            }
        }

        function focusField(field) {
            setTimeout(function () {
                field.querySelector('input:not([type="hidden"]), textarea, select')?.focus({ preventScroll: true });
            }, 400);
        }

        function closePassportDrawer() {
            window.app.config.globalProperties.$emitter?.emit('section-drawer:close', 'passport');
        }

        function revealUnloadedField(link, anchor) {
            var groupId = link.dataset.passportFieldGroup;
            var emitter = window.app.config.globalProperties.$emitter;

            if (! emitter || ! groupId || document.querySelector('[data-attribute-group-id="' + groupId + '"]')) {
                return false;
            }

            var observer = new MutationObserver(function () {
                var loaded = document.getElementById(anchor);

                if (loaded) {
                    observer.disconnect();
                    clearTimeout(fallback);
                    focusField(loaded);
                }
            });

            var fallback = setTimeout(function () {
                observer.disconnect();
                window.location.href = link.href;
            }, 8000);

            observer.observe(document.body, { childList: true, subtree: true });

            closePassportDrawer();

            emitter.emit('attribute-group:reveal-field', { anchor: anchor, groupId: Number(groupId) });

            return true;
        }

        function onFieldLinkClick(event) {
            var link = event.target.closest ? event.target.closest('a[data-passport-field-link]') : null;
            var panel = document.getElementById('passport-panel');

            if (! link || ! panel || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey) {
                return;
            }

            var target = new URL(link.href, window.location.href);
            var isEditedLocale = target.searchParams.get('locale') === panel.dataset.currentLocaleCode
                || link.dataset.passportPerLocale === '0';

            if (
                target.pathname !== window.location.pathname
                || ! isEditedLocale
                || target.searchParams.get('channel') !== panel.dataset.channelCode
                || ! target.hash
            ) {
                return;
            }

            var anchor = target.hash.slice(1);
            var field = document.getElementById(anchor);

            if (! field) {
                if (revealUnloadedField(link, anchor)) {
                    event.preventDefault();
                }

                return;
            }

            event.preventDefault();

            closePassportDrawer();

            window.revealInvalidField(field);

            focusField(field);
        }

        var publishedLocaleIds = new Set(@json($passportPublishedIds));
        var summaryLabel = @json(trans('passport::app.catalog.products.edit.passport.published-summary', ['total' => $passportRows->count()]));

        function applyLocaleState(locales) {
            locales.forEach(function (locale) {
                var version = document.querySelector('[data-passport-version="' + locale.locale_id + '"]');
                var publishedAt = document.querySelector('[data-passport-published-at="' + locale.locale_id + '"]');

                if (locale.version) {
                    publishedLocaleIds.add(locale.locale_id);
                }

                if (version && locale.version) {
                    version.textContent = locale.version;
                }

                if (publishedAt && locale.published_at) {
                    publishedAt.textContent = locale.published_at;
                }

                var publishButton = document.querySelector('.passport-publish-btn[data-locale-id="' + locale.locale_id + '"]');

                if (publishButton && locale.version) {
                    publishButton.textContent = @json(trans('passport::app.catalog.products.edit.passport.republish'));
                }
            });

            document.querySelector('[data-passport-summary]').textContent = summaryLabel.replace(':published', publishedLocaleIds.size);
        }

        {{-- Publishing runs on the queue, so the panel follows the attempt the request created rather than claiming a result the worker has not reached yet. --}}
        function watch(url, button, original, attempt) {
            if (stopped) {
                return;
            }

            fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                if (stopped) {
                    return;
                }

                if (! data.settled) {
                    if (attempt >= pollLimit) {
                        button.textContent = original;
                        button.disabled = false;
                        delete button.dataset.busy;

                        flash('warning', @json(trans('passport::app.publications.mass-publish.publish-still-running')));

                        return;
                    }

                    setTimeout(function () { watch(url, button, original, attempt + 1); }, pollInterval);

                    return;
                }

                button.disabled = false;

                delete button.dataset.busy;
                button.textContent = original;

                applyLocaleState(data.locales);
                window.dispatchEvent(new CustomEvent('passport:publication-updated', { detail: data.locales }));

                if (data.status === 'failed') {
                    flash('error', @json(trans('passport::app.publications.mass-publish.publish-failed')));

                    return;
                }

                if (data.refused) {
                    flash('error', data.refused_message);

                    return;
                }

                var published = data.locales.filter(function (locale) { return locale.published; }).length;

                flash(
                    published ? 'success' : 'info',
                    published
                        ? @json(trans('passport::app.publications.mass-publish.published-now')).replace(':count', published)
                        : @json(trans('passport::app.publications.mass-publish.publish-unchanged'))
                );
            })
            .catch(function () {
                if (stopped) {
                    return;
                }

                button.textContent = original;
                button.disabled = false;
                delete button.dataset.busy;

                flash('error', @json(trans('admin::app.components.form.ajax-error')));
            });
        }

        function publish(button, localeIds) {
            var panel = document.getElementById('passport-panel');
            var channelId = panel ? parseInt(panel.dataset.channelId, 10) : NaN;

            if (! channelId) {
                return;
            }

            button.disabled = true;
            button.dataset.busy = '1';

            var original = button.textContent;
            button.textContent = @json(trans('passport::app.catalog.products.edit.passport.publishing'));

            fetch(publishRoute, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ channel_id: channelId, locale_ids: localeIds }),
            })
            .then(function (response) { return response.json().then(function (data) { return { ok: response.ok, data: data }; }); })
            .then(function (result) {
                if (stopped) {
                    return;
                }

                if (! result.ok) {
                    button.textContent = original;
                    button.disabled = false;
                    delete button.dataset.busy;

                    flash('error', result.data.message || @json(trans('admin::app.components.form.ajax-error')));

                    return;
                }

                watch(result.data.attempt_url, button, original, 1);
            })
            .catch(function () {
                if (stopped) {
                    return;
                }

                button.textContent = original;
                button.disabled = false;
                delete button.dataset.busy;

                flash('error', @json(trans('admin::app.components.form.ajax-error')));
            });
        }

        function copyLink(button) {
            var link = button.dataset.link;
            var restore = button.dataset.label;

            function flash() {
                button.textContent = @json(trans('passport::app.catalog.products.edit.passport.link-copied'));
                setTimeout(function () { button.textContent = restore; }, 1500);
            }

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(link).then(flash).catch(flash);

                return;
            }

            var field = document.createElement('textarea');
            field.value = link;
            document.body.appendChild(field);
            field.select();
            try { document.execCommand('copy'); } catch (error) { /* clipboard unavailable */ }
            document.body.removeChild(field);
            flash();
        }

        function republish(button) {
            var panel = document.getElementById('passport-panel');
            var url = panel && panel.dataset.republishUrl;

            if (! url) { return; }

            button.disabled = true;

            var original = button.textContent;
            button.textContent = @json(trans('passport::app.publications.versions.republishing'));

            fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: JSON.stringify({ version_id: parseInt(button.dataset.versionId, 10) }),
            })
            .then(function (response) { return response.json().then(function (data) { return { ok: response.ok, data: data }; }); })
            .then(function (result) {
                button.textContent = result.ok
                    ? @json(trans('passport::app.catalog.products.edit.passport.queued'))
                    : (result.data.message || original);

                if (! result.ok) {
                    button.disabled = false;
                }
            })
            .catch(function () {
                button.textContent = original;
                button.disabled = false;
            });
        }

        function onPanelClick(event) {
            var rollback = event.target.closest('.passport-republish-btn');

            if (rollback && ! rollback.disabled) {
                republish(rollback);

                return;
            }

            var copy = event.target.closest('.passport-copy-link-btn');

            if (copy) {
                copyLink(copy);

                return;
            }

            var single = event.target.closest('.passport-publish-btn');

            if (single && ! single.disabled) {
                publish(single, [parseInt(single.dataset.localeId, 10)]);

                return;
            }

            var all = event.target.closest('.passport-publish-all-btn');

            if (all && ! all.disabled) {
                var ids = JSON.parse(all.dataset.localeIds || '[]');

                if (ids.length) {
                    publish(all, ids);
                }
            }
        }

        if (typeof window.__passportPanelCleanup === 'function') {
            window.__passportPanelCleanup();
        }

        function cleanup() {
            stopped = true;

            window.removeEventListener('passport:readiness', onReadiness);
            document.removeEventListener('click', onFieldLinkClick);
            document.removeEventListener('click', onPanelClick);
            document.removeEventListener('unopim:navigate:before', cleanup);

            if (window.__passportPanelCleanup === cleanup) {
                delete window.__passportPanelCleanup;
            }
        }

        window.__passportPanelCleanup = cleanup;

        window.addEventListener('passport:readiness', onReadiness);
        document.addEventListener('click', onFieldLinkClick);
        document.addEventListener('click', onPanelClick);
        document.addEventListener('unopim:navigate:before', cleanup);
    })();
</script>
@endPushOnce
@endif
