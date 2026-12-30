@include('completeness::score-thresholds')

<!-- Channel Readiness Vue Component -->
<v-dashboard-channel-readiness>
    <x-admin::shimmer.dashboard.total-catalogs />
</v-dashboard-channel-readiness>

@pushOnce('scripts')
    <script
        type="text/x-template"
        id="v-dashboard-channel-readiness-template"
    >
        <template v-if="isLoading">
            <x-admin::shimmer.dashboard.total-catalogs />
        </template>

        <template v-else>
            <div class="bg-white dark:bg-cherry-900 rounded-lg box-shadow p-4">
                <template v-if="channels.length > 0">
                    <div class="space-y-4">
                        <component
                            :is="esEnabled || !canViewProducts ? 'div' : 'a'"
                            v-for="ch in channels"
                            :key="ch.channel"
                            :href="esEnabled || !canViewProducts ? undefined : productsUrl(ch)"
                            :title="esEnabled || !canViewProducts ? undefined : incompleteLinkTitle(ch)"
                            class="block rounded-md -m-1 p-1 transition-colors hover:bg-zinc-50 dark:hover:bg-cherry-800/50"
                        >
                            <div class="flex items-center justify-between mb-1.5">
                                <span class="text-sm font-semibold text-zinc-700 dark:text-slate-300">
                                    @{{ ch.label }}
                                </span>

                                <span class="text-xs text-zinc-500 dark:text-slate-400">
                                    <span class="font-bold" :style="{ color: getColor(ch.percentage) }">@{{ ch.ready }}</span>
                                    @lang('admin::app.dashboard.index.of') @{{ ch.total }}
                                    @lang('admin::app.dashboard.index.products-ready')
                                </span>
                            </div>

                            <div class="flex items-center gap-3">
                                <div class="flex-1 rounded-full h-2.5 overflow-hidden bg-gray-100">
                                    <div
                                        class="h-full rounded-full transition-all duration-700 ease-out"
                                        :style="{ width: Math.max(ch.percentage, 1) + '%', background: getColor(ch.percentage) }"
                                    ></div>
                                </div>

                                <span
                                    class="text-xs font-bold w-10 text-right"
                                    :style="{ color: getColor(ch.percentage) }"
                                >
                                    @{{ ch.percentage }}%
                                </span>
                            </div>
                        </component>
                    </div>
                </template>

                <!-- Empty State -->
                <div v-else class="py-6 text-center">
                    <p class="text-sm text-zinc-400 dark:text-slate-500">
                        @lang('admin::app.dashboard.index.no-readiness-data')
                    </p>
                </div>
            </div>
        </template>
    </script>

    <script type="module">
        app.component('v-dashboard-channel-readiness', {
            template: '#v-dashboard-channel-readiness-template',

            data() {
                return {
                    channels: [],
                    isLoading: true,
                    esEnabled: @json((bool) config('elasticsearch.enabled')),
                    canViewProducts: @json(bouncer()->hasPermission('catalog.products')),
                }
            },

            mounted() {
                this.getStats();
            },

            methods: {
                /**
                 * Forwards the admin page's own `?locale=` (if present) so the
                 * widget's count and its drill-down link are computed for the
                 * same locale the page itself is showing, instead of silently
                 * falling back to the admin's default locale.
                 */
                getStats() {
                    this.isLoading = true;

                    const locale = new URLSearchParams(window.location.search).get('locale');

                    this.$axios.get("{{ route('admin.dashboard.stats') }}", {
                            params: {
                                type: 'channel-readiness',
                                ...(locale ? { locale } : {}),
                            }
                        })
                        .then(response => {
                            this.channels = response.data.statistics;
                            this.isLoading = false;
                        })
                        .catch(error => {
                            this.isLoading = false;

                            console.error(error);
                        });
                },

                /**
                 * Read a live CSS custom property off :root so the theme and
                 * dark-mode overrides drive chart colours from one place.
                 * Called at render-time (not cached) so toggling dark-mode
                 * reflects immediately.
                 */
                cssVar(name) {
                    return getComputedStyle(document.documentElement).getPropertyValue(name).trim();
                },

                getColor(percentage) {
                    return this.cssVar('--chart-' + this.$completeness.level(percentage));
                },

                /**
                 * Deep-links to the products this channel and locale still counts as not ready.
                 */
                productsUrl(ch) {
                    const params = new URLSearchParams({
                        channel: ch.channel,
                        locale: ch.locale,
                        explicit_scope: '1',
                        'filters[completeness][operator]': 'lt',
                        'filters[completeness][value]': ch.readyThreshold,
                    });

                    return "{{ route('admin.catalog.products.index') }}?" + params.toString();
                },

                incompleteLinkTitle(ch) {
                    return @json(trans('admin::app.dashboard.index.readiness-drilldown'))
                        .replace(':channel', ch.label);
                }
            }
        });
    </script>
@endPushOnce
