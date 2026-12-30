@props([
    'isMultiRow' => false,
    'compact' => false,
    'stickyHeader' => false,
])

<x-admin::form.fields.load :types="['text', 'number', 'category-tree']" />

<v-datagrid
    compact="{{ $compact ? 'true' : 'false' }}"
    sticky-header="{{ $stickyHeader ? 'true' : 'false' }}"
    {{ $attributes }}
>
    <x-admin::shimmer.datagrid :isMultiRow="$isMultiRow" />

    {{ $slot }}
</v-datagrid>

@pushOnce('scripts')
    <script
        type="text/x-template"
        id="v-datagrid-template"
    >
        <div :class="[{'compact-datagrid': isCompact()}, toolbarLayout['is-stacked'] ? 'pb-20' : '']">
            <x-admin::datagrid.toolbar />

            <div class="flex mt-4">
                <x-admin::datagrid.table :isMultiRow="$isMultiRow">
                    <template #header>
                        <slot
                            name="header"
                            :columns="available.columns"
                            :actions="available.actions"
                            :mass-actions="available.massActions"
                            :records="available.records"
                            :meta="available.meta"
                            :sort-page="sortPage"
                            :selectAllRecords="selectAllRecords"
                            :available="available"
                            :applied="applied"
                            :is-loading="showLoadingPlaceholders"
                        >
                        </slot>
                    </template>

                    <template #body>
                        <slot
                            name="body"
                            :columns="available.columns"
                            :actions="available.actions"
                            :mass-actions="available.massActions"
                            :records="available.records"
                            :meta="available.meta"
                            :setCurrentSelectionMode="setCurrentSelectionMode"
                            :performAction="performAction"
                            :handleRowClick="handleRowClick"
                            :available="available"
                            :applied="applied"
                            :is-loading="showLoadingPlaceholders"
                        >
                        </slot>
                    </template>
                </x-admin::datagrid.table>
            </div>
        </div>
    </script>

    <script type="module">
        app.component('v-datagrid', {
            emits: ['load-error'],

            template: '#v-datagrid-template',

            props: ['src', 'filterAttributesSrc', 'viewsSrc', 'scopeChannel', 'scopeLocale', 'scopeChannels', 'compact', 'stickyHeader', 'storageKey'],

            data() {
                return {
                    isLoading: false,

                    isRefreshingInPlace: false,

                    isMassActionPending: false,

                    isSelectingAllMatching: false,

                    priceValue: '',

                    previousPriceValue: '',

                    selectedCurrency: null,

                    urlFilterIndices: [],

                    defaultFilterIndices: [],

                    activeFilterIndices: [],

                    expandedFilter: null,

                    savedViews: [],

                    viewScope: null,

                    isScopeChanging: false,

                    isTemporaryView: false,

                    latestRequest: 0,

                    showSaveViewForm: false,

                    urlScope: null,

                    appliedViewId: null,

                    appliedViewLabel: null,

                    appliedViewShared: false,

                    appliedViewOwner: false,

                    viewName: '',

                    viewShared: false,

                    viewSnapshot: null,

                    defaultPerPage: 10,

                    viewSearch: '',

                    viewSearchTimer: null,

                    viewsLoading: false,

                    showFilterPicker: false,

                    filterPickerSearch: '',

                    pickerOptions: [],

                    addedFilterColumns: {},

                    attributeConditions: {},

                    filterPickerPage: 1,

                    filterPickerLastPage: 1,

                    filterPickerLoading: false,

                    filterPickerSearchTimer: null,

                    toolbarWidth: 0,

                    available: {
                        id: null,

                        columns: [],

                        actions: [],

                        massActions: [],

                        records: [],

                        meta: {},
                    },

                    applied: {
                        massActions: {
                            meta: {
                                mode: 'none',

                                action: null,

                                allMatching: false,
                            },

                            indices: [],

                            excludedIndices: [],

                            value: null,
                        },

                        pagination: {
                            page: 1,

                            perPage: 10,
                        },

                        sort: {
                            column: null,

                            order: null,
                        },

                        filters: {
                            columns: [
                                {
                                    index: 'all',
                                    value: [],
                                },
                            ],
                        },
                    },
                };
            },

            mounted() {
                this.boot();

                if (this.viewsSrc) {
                    this.loadViews();
                }

                this._onShareLinkChanged = () => this.get();
                this.$emitter.on('share-link-changed', this._onShareLinkChanged);

                this.observeToolbar();
            },

            updated() {
                this.observeToolbar();
            },

            beforeUnmount() {
                this._toolbarObserver?.disconnect();
                this.syncBottomBarClass(false);

                if (this._onShareLinkChanged) {
                    this.$emitter.off('share-link-changed', this._onShareLinkChanged);
                }
            },

            computed: {
                showLoadingPlaceholders() {
                    return this.isLoading && ! this.isRefreshingInPlace;
                },

                /**
                 * Persisted state is keyed by this rather than `src` so two grids on
                 * the same endpoint can keep their own filters — a picker embedded in
                 * a modal would otherwise inherit whatever the listing page applied.
                 * Defaults to `src`, leaving already-stored entries matching.
                 */
                stateKey() {
                    return this.storageKey || this.src;
                },

                scopeOptions() {
                    const channels = typeof this.scopeChannels === 'string'
                        ? JSON.parse(this.scopeChannels || '[]')
                        : this.scopeChannels;

                    return Array.isArray(channels) ? channels : [];
                },

                /**
                 * A stored or saved scope can name a channel that was deleted since, so
                 * it only wins while the channel still exists. A channel/locale carried
                 * on the URL (e.g. the dashboard's readiness drill-down) always wins over
                 * both, since it is this page load's explicit request.
                 */
                activeScopeChannel() {
                    const requested = this.urlScope?.channel ?? this.viewScope?.channel ?? this.scopeChannel ?? null;

                    if (! this.scopeOptions.length || this.scopeOptions.some(channel => channel.code === requested)) {
                        return requested;
                    }

                    return this.scopeChannel ?? null;
                },

                activeScopeChannelOption() {
                    return this.scopeOptions.find(channel => channel.code === this.activeScopeChannel) ?? null;
                },

                activeScopeLocale() {
                    const requested = this.urlScope?.locale ?? this.viewScope?.locale ?? this.scopeLocale ?? null;

                    const locales = this.activeScopeChannelOption?.locales ?? [];

                    if (! locales.length || locales.some(locale => locale.code === requested)) {
                        return requested;
                    }

                    return locales[0].code;
                },

                activeScopeLabel() {
                    const channel = this.activeScopeChannelOption?.name ?? this.activeScopeChannel ?? '';

                    const locales = this.activeScopeChannelOption?.locales ?? [];

                    const language = (this.activeScopeLocale ?? '').split('_')[0];

                    const sharesLanguage = locales.filter(locale => locale.code.split('_')[0] === language).length > 1;

                    const locale = sharesLanguage
                        ? (this.activeScopeLocale ?? '').replace('_', '-')
                        : language;

                    return [channel, locale.toUpperCase()].filter(Boolean).join(' · ');
                },

                activeScopeTitle() {
                    return [
                        this.activeScopeChannelOption?.name ?? this.activeScopeChannel,
                        this.activeScopeLocaleOption?.name ?? this.activeScopeLocale,
                    ].filter(Boolean).join(' · ');
                },

                activeScopeLocaleOption() {
                    return (this.activeScopeChannelOption?.locales ?? []).find(locale => locale.code === this.activeScopeLocale) ?? null;
                },

                /**
                 * The toolbar has to stay on one line beside anything that narrows the
                 * page (the docked Agentic PIM panel, a split view), so its density is
                 * driven by its own measured width rather than the viewport's.
                 */
                toolbarLayout() {
                    if (! this.toolbarWidth) {
                        return {};
                    }

                    const hasScope = this.scopeOptions.length > 0;

                    const scopeWidth = hasScope ? 80 : 0;

                    if (this.toolbarWidth < 460) {
                        return {
                            'is-stacked':   true,
                            'is-compact':   true,
                            'is-condensed': true,
                            'is-tight':     true,
                            'is-scope-compact': true,
                        };
                    }

                    return {
                        'is-compact':   this.toolbarWidth < 1200 + scopeWidth,
                        'is-condensed': this.toolbarWidth < 1000 + scopeWidth,
                        'is-tight':     this.toolbarWidth < 760 + scopeWidth,
                        'is-scope-compact': hasScope && this.toolbarWidth < 1400,
                    };
                },

                filterFields() {
                    const types = {
                        string:  'text',
                        integer: 'number',
                    };

                    return (this.available.columns ?? []).reduce((fields, column) => {
                        fields[column.index] = {
                            name:        column.index,
                            type:        types[column.type] ?? 'text',
                            label:       column.filter_label ?? column.label,
                            placeholder: column.filter_label ?? column.label,
                            options:     [],
                            async:       false,
                        };

                        return fields;
                    }, {});
                },

                isPageFullySelected() {
                    return this.applied.massActions.meta.mode === 'all'
                        && this.available.records.length > 0;
                },

                isAllMatchingSelected() {
                    const total = this.available.meta?.total ?? 0;

                    return total > 0 && (
                        (this.applied.massActions.meta.allMatching && ! this.applied.massActions.excludedIndices.length)
                        || this.applied.massActions.indices.length >= total
                    );
                },

                selectedCount() {
                    return this.applied.massActions.meta.allMatching
                        ? Math.max((this.available.meta?.total ?? 0) - this.applied.massActions.excludedIndices.length, 0)
                        : this.applied.massActions.indices.length;
                },

                canSelectAllMatching() {
                    return this.isPageFullySelected
                        && ! this.isAllMatchingSelected
                        && (this.available.meta?.last_page ?? 1) > 1;
                },
            },

            watch: {
                isLoading(loading) {
                    if (! loading) {
                        this.isRefreshingInPlace = false;
                        this.isScopeChanging = false;
                    }
                },

                toolbarLayout: {
                    handler(layout) {
                        this.syncBottomBarClass(!! layout['is-stacked']);
                    },

                    immediate: true,
                },

                'applied.massActions.indices': {
                    handler() {
                        if (this.applied.massActions.meta.allMatching) {
                            this.syncExcludedIndices();
                        }

                        this.setCurrentSelectionMode();
                    },

                    deep: true,
                },

                /**
                 * Selected ids survive pagination and sorting, but a new search or filter
                 * gives a different result set, so a stale selection would keep the mass
                 * action bar (and its count) in place over records that no longer match.
                 */
                'applied.filters': {
                    handler() {
                        if (this.applied.massActions.indices.length) {
                            this.clearMassSelection();
                        }
                    },

                    deep: true,
                },

                filterPickerSearch() {
                    if (! this.filterAttributesSrc) {
                        return;
                    }

                    clearTimeout(this.filterPickerSearchTimer);

                    this.filterPickerSearchTimer = setTimeout(() => this.loadFilterAttributes(true), 300);
                },

                viewSearch() {
                    clearTimeout(this.viewSearchTimer);

                    this.viewSearchTimer = setTimeout(() => this.loadViews(), 300);
                },
            },

            methods: {
                /**
                 * Track the toolbar's own width. The element is only in the DOM once the
                 * grid has loaded, so re-attach whenever the render swaps it out.
                 */
                observeToolbar() {
                    const toolbar = this.$refs.toolbar;

                    if (! toolbar || toolbar === this._toolbarElement) {
                        return;
                    }

                    this._toolbarObserver?.disconnect();
                    this._toolbarElement = toolbar;

                    if (typeof ResizeObserver === 'undefined') {
                        this.toolbarWidth = toolbar.clientWidth;

                        return;
                    }

                    this._toolbarObserver = new ResizeObserver(([entry]) => {
                        this.toolbarWidth = Math.round(entry.contentRect.width);
                    });

                    this._toolbarObserver.observe(toolbar);
                },

                /**
                 * The Agentic PIM floating button is fixed to the same corner as the
                 * phone-width toolbar bar; this body class lifts it clear of the bar.
                 */
                syncBottomBarClass(isOpen) {
                    document.body.classList.toggle('datagrid-bar-open', isOpen);
                },

                isCompact() {
                    return this.compact === true || this.compact === 'true';
                },

                hasStickyHeader() {
                    return this.stickyHeader === true || this.stickyHeader === 'true';
                },

                /**
                 * Initialization: This function checks for any previously saved filters in local storage and applies them as needed.
                 *
                 * @returns {void}
                 */
                boot() {
                    let datagrids = this.getDatagrids();

                    const urlParams = new URLSearchParams(window.location.search);
                    const urlFilters = this.parseUrlFilters();
                    const hasUrlFilters = Object.keys(urlFilters).length > 0;

                    /**
                     * A link that carries its own filters (e.g. the dashboard's readiness
                     * drill-down) is a one-off view: it must show exactly what the link
                     * asked for, not a stale search/filter set left over from a previous
                     * visit, and it must not overwrite that previous visit's saved state
                     * for whoever returns to this grid normally afterwards.
                     */
                    this.isTemporaryView = hasUrlFilters;

                    this.urlScope = this.parseUrlScope(urlParams);

                    if (urlParams.has('search')) {
                        let searchAppliedColumn = this.findAppliedColumn('all');

                        searchAppliedColumn.value = [urlParams.get('search')];
                    }

                    if (datagrids?.length && ! this.isTemporaryView) {
                        const currentDatagrid = datagrids.find(({ src }) => src === this.stateKey);

                        if (currentDatagrid) {
                            this.applied.pagination = currentDatagrid.applied.pagination;

                            this.applied.sort = currentDatagrid.applied.sort;

                            this.applied.filters = currentDatagrid.applied.filters;

                            this.available.meta = currentDatagrid.available.meta;

                            if (currentDatagrid.activeFilterIndices?.length) {
                                this.activeFilterIndices = currentDatagrid.activeFilterIndices;
                            }

                            this.addedFilterColumns = currentDatagrid.addedFilterColumns ?? {};

                            this.appliedViewId = currentDatagrid.appliedViewId ?? null;
                            this.appliedViewLabel = currentDatagrid.appliedViewLabel ?? null;
                            this.appliedViewShared = currentDatagrid.appliedViewShared ?? false;
                            this.appliedViewOwner = currentDatagrid.appliedViewOwner ?? false;
                            this.viewSnapshot = currentDatagrid.viewSnapshot ?? null;
                            this.viewScope = currentDatagrid.viewScope ?? null;

                            // derived from the columns, so never restored from storage

                            if (urlParams.has('search')) {
                                let searchAppliedColumn = this.findAppliedColumn('all');

                                searchAppliedColumn.value = [urlParams.get('search')];
                            }
                        }
                    }

                    if (hasUrlFilters) {
                        this.applyUrlFilters(urlFilters);
                    }

                    this.get();
                },

                /**
                 * Get. This will prepare params from the `applied` props and fetch the data from the backend.
                 *
                 * @returns {void}
                 */
                get(extraParams = {}, { refreshInPlace = false, closeDrawer = ! refreshInPlace } = {}) {
                    let params = {
                        pagination: {
                            page: this.applied.pagination.page,
                            per_page: this.applied.pagination.perPage,
                        },

                        ...this.queryParams(),
                    };

                    this.isRefreshingInPlace = refreshInPlace;
                    this.isLoading = true;

                    if (closeDrawer) {
                        this.$refs['filterDrawer']?.close();
                    }

                    const request = ++this.latestRequest;

                    this.$axios
                        .get(this.src, {
                            params: { ...params, ...extraParams }
                        })
                        .then((response) => {
                            if (request !== this.latestRequest) {
                                return;
                            }

                            /**
                             * Precisely taking all the keys to the data prop to avoid adding any extra keys from the response.
                             */
                            const {
                                id,
                                columns,
                                actions,
                                mass_actions,
                                search_placeholder,
                                records,
                                meta,
                                manageableColumn,
                                managedColumns
                            } = response.data;

                            /**
                             * Guard against malformed responses (e.g. an auth redirect returning HTML instead of
                             * the datagrid JSON). Without a valid columns array the filter-initialisation below
                             * throws `Cannot read properties of undefined (reading 'filter')` and breaks the page.
                             */
                            if (! Array.isArray(columns)) {
                                this.isLoading = false;

                                return;
                            }

                            this.available.id = id;

                            this.available.columns = columns;

                            if (this.filterAttributesSrc) {
                                Object.values(this.addedFilterColumns).forEach(col => {
                                    if (this.activeFilterIndices.includes(col.index) && ! this.available.columns.some(c => c.index === col.index)) {
                                        this.available.columns.push(col);
                                    }
                                });

                                this.activeFilterIndices = this.activeFilterIndices.filter(
                                    index => this.available.columns.some(col => col.index === index)
                                );
                            }

                            this.available.actions = actions;

                            this.available.massActions = mass_actions;

                            this.available.records = records;

                            if (this.applied.massActions.meta.allMatching) {
                                this.addPageToSelection();
                            }

                            this.available.meta = meta;

                            this.available.searchPlaceholder = search_placeholder;

                            const declaredFilters = this.available.meta?.default_filters;

                            const defaultFilterColumns = Array.isArray(declaredFilters)
                                ? declaredFilters.filter(
                                    index => this.available.columns.some(col => col.index === index && col.filterable)
                                )
                                : this.available.columns
                                    .filter(col => col.filterable && col.visible !== false && col.default_filter !== false)
                                    .map(col => col.index);

                            // Initialize active filters on first load
                            if (this.activeFilterIndices.length === 0) {
                                this.activeFilterIndices = [...defaultFilterColumns];
                            }

                            if (this.defaultFilterIndices.length === 0) {
                                this.defaultFilterIndices = this.available.columns
                                    .filter(col => defaultFilterColumns.includes(col.index) && col.removable_filter !== true)
                                    .map(col => col.index);
                            }

                            // Remove filters for attribute columns which have been disabled
                            if (this.available?.meta?.managedColumn?.enabled && this.available?.columns?.length) {
                                let filterableColumns = [];

                                this.available.columns.forEach(column => {
                                    if (column?.filterable) {
                                        filterableColumns.push(column.index);
                                    }
                                });

                                const filterColumns = this.applied.filters.columns.filter(column => column.index === 'all' || (filterableColumns.includes(column.index)));

                                if (filterColumns.length !== this.applied.filters.columns.length) {
                                    this.applied.filters.columns = filterColumns;
                                }
                            }

                            this.syncAttributeConditions();

                            this.setCurrentSelectionMode();

                            this.updateDatagrids();

                           /**
                            * This event should be fired at the end, but only in the GET method. This allows the export feature to listen to it
                            * and update its properties accordingly.
                            */
                            this.$emitter.emit('change-datagrid', {
                                available: this.available,
                                applied: this.applied,
                                resolveSelection: (action = {}) => this.resolveSelection(action),
                            });

                            this.isLoading = false;
                        })
                        .catch((error) => {
                            if (request !== this.latestRequest) {
                                return;
                            }

                            this.isLoading = false;

                            this.$emit('load-error', error);

                            if (error.code === 'ECONNABORTED') {
                                return;
                            }

                            this.$emitter.emit('add-flash', {
                                type: 'error',
                                message: error.response?.data?.message
                                    || @json(trans('admin::app.export.error')),
                            });
                        });
                },

                /**
                 * Sort, filter and scope params describing the current result set, shared by the
                 * listing request and by mass actions that target every matching record.
                 *
                 * @returns {object}
                 */
                queryParams() {
                    let params = {
                        sort: {},

                        filters: {},
                    };

                    if (
                        this.applied.sort.column &&
                        this.applied.sort.order
                    ) {
                        params.sort = this.applied.sort;
                    }

                    this.applied.filters.columns.forEach(column => {
                        params.filters[column.index] = column.value;
                    });

                    if (this.activeScopeChannel) {
                        params.channel = this.activeScopeChannel;

                        /**
                         * Distinguishes a channel the visitor actually picked (a
                         * saved view, the scope selector, or a drill-down link)
                         * from the grid's own silent default, so the backend
                         * only reads the per-channel completeness score for the
                         * former and keeps using the cross-channel average
                         * otherwise.
                         */
                        params.explicit_scope = Boolean(this.urlScope || this.viewScope);
                    }

                    if (this.activeScopeLocale) {
                        params.locale = this.activeScopeLocale;
                    }

                    params.managedColumns = this.available.meta?.managedColumn?.columns;
                    params.manageableColumn = this.available.meta?.managedColumn?.columns;

                    return params;
                },

                /**
                 * Change Page.
                 *
                 * The reason for choosing the numeric approach over the URL approach is to prevent any conflicts with our existing
                 * URLs. If we were to use the URL approach, it would introduce additional arguments in the `get` method, necessitating
                 * the addition of a `url` prop. Instead, by using the numeric approach, we can let Axios handle all the query parameters
                 * using the `applied` prop. This allows for a cleaner and more straightforward implementation.
                 *
                 * @param {string|integer} directionOrPageNumber
                 * @returns {void}
                 */
                changePage(directionOrPageNumber) {
                    let newPage;

                    if (typeof directionOrPageNumber === 'string') {
                        if (directionOrPageNumber === 'previous') {
                            newPage = this.available.meta.current_page - 1;
                        } else if (directionOrPageNumber === 'next') {
                            newPage = this.available.meta.current_page + 1;
                        } else if (directionOrPageNumber === 'first') {
                            newPage = 1;
                        } else if (directionOrPageNumber === 'last') {
                            newPage = this.available.meta.last_page;
                        } else {
                            console.warn('Invalid Direction Provided : ' + directionOrPageNumber);

                            return;
                        }
                    }  else if (typeof directionOrPageNumber === 'number') {
                        newPage = directionOrPageNumber;
                    } else {
                        console.warn('Invalid Input Provided: ' + directionOrPageNumber);

                        return;
                    }

                    if (this.applied.pagination.page == newPage) {
                        return;
                    }

                    /**
                     * Check if the `newPage` is within the valid range.
                     */
                    if (newPage >= 1 && newPage <= this.available.meta.last_page) {
                        this.applied.pagination.page = newPage;

                        this.get();
                    } else {
                        console.warn('Invalid Page Provided: ' + newPage);
                    }
                },

                /**
                 * Change per page option.
                 *
                 * @param {integer} option
                 * @returns {void}
                 */
                changePerPageOption(option) {
                    this.applied.pagination.perPage = option;

                    /**
                     * When the total records are less than the number of data per page, we need to reset the page.
                     */
                    if (this.available.meta.last_page >= this.applied.pagination.page) {
                        this.applied.pagination.page = 1;
                    }

                    this.get();
                },

                /**
                 * Sort Page.
                 *
                 * @param {object} column
                 * @returns {void}
                 */
                sortPage(column) {
                    if (column.sortable) {
                        this.applied.sort = {
                            column: column.index,
                            order: this.applied.sort.order === 'asc' ? 'desc' : 'asc',
                        };

                        /**
                         * When the sorting changes, we need to reset the page.
                         */
                        this.applied.pagination.page = 1;

                        this.get();
                    }
                },

                /**
                 * Filter Page.
                 *
                 * @param {object} $event
                 * @param {object} column
                 * @param {object} additional
                 * @returns {void}
                 */
                filterPage($event, column = null, additional = {}) {
                    let quickFilter = additional?.quickFilter;

                    if (quickFilter?.isActive) {
                        let options = quickFilter.selectedFilter;

                        switch (column.type) {
                            case 'date_range':
                            case 'datetime_range':
                                this.applyFilter(column, options.from, {
                                    range: {
                                        name: 'from'
                                    }
                                });

                                this.applyFilter(column, options.to, {
                                    range: {
                                        name: 'to'
                                    }
                                });

                                break;

                            default:
                                break;
                        }
                    } else {
                        /**
                         * Here, either a real event will come or a string value. If a string value is present, then
                         * we create a similar event-like structure to avoid any breakage and make it easy to use.
                         */
                        if ($event?.target?.value === undefined) {
                            $event = {
                                target: {
                                    value: $event,
                                }
                            };
                        }

                        this.applyFilter(column, $event.target.value, additional);

                        if (column) {
                            $event.target.value = '';
                        }
                    }

                    /**
                     * We need to reset the page on filtering.
                     */
                    this.applied.pagination.page = 1;
                    if ('search' == $event.srcElement?.name ) {
                        this.get({}, { refreshInPlace: true, closeDrawer: true });
                    }
                },

                runFilters() {
                    this.applied.pagination.page = 1;

                    this.get({}, { refreshInPlace: true, closeDrawer: true });

                    this.autosaveAppliedView();
                },

                applyFilter(column, requestedValue, additional = {}) {
                    let appliedColumn = this.findAppliedColumn(column?.index);

                    /**
                     * If no column is found, it means that search from the toolbar have been
                     * activated. In this case, we will search for `all` indices and update the
                     * value accordingly.
                     */
                    if (! column) {
                        let appliedColumn = this.findAppliedColumn('all');

                        if (! requestedValue) {
                            appliedColumn.value = [];

                            return;
                        }

                        if (appliedColumn) {
                            appliedColumn.value = [requestedValue];
                        } else {
                            this.applied.filters.columns.push({
                                index: 'all',
                                value: [requestedValue]
                            });
                        }

                        /**
                         * Else, we will look into the sidebar filters and update the value accordingly.
                         */
                    } else {
                        /**
                         * Here if value already exists, we will not do anything.
                         */
                        if (
                            requestedValue === undefined ||
                            requestedValue === '' ||
                            appliedColumn?.value.includes(requestedValue)
                        ) {
                            return;
                        }

                        switch (column.type) {
                            case 'date_range':
                            case 'datetime_range':
                                let {
                                    range
                                } = additional;

                                if (appliedColumn) {
                                    let appliedRanges = appliedColumn.value[0];

                                    if (range.name == 'from') {
                                        appliedRanges[0] = requestedValue;
                                    }

                                    if (range.name == 'to') {
                                        appliedRanges[1] = requestedValue;
                                    }

                                    appliedColumn.value = [appliedRanges];
                                } else {
                                    let appliedRanges = ['', ''];

                                    if (range.name == 'from') {
                                        appliedRanges[0] = requestedValue;
                                    }

                                    if (range.name == 'to') {
                                        appliedRanges[1] = requestedValue;
                                    }

                                    this.applied.filters.columns.push({
                                        ...column,
                                        value: [appliedRanges]
                                    });
                                }

                                break;
                            case 'price':
                                let {
                                    field
                                } = additional;

                                if (appliedColumn) {
                                    let appliedValue = appliedColumn.value[0];

                                    if (field.name == 'currency') {
                                        appliedValue[0] = this.selectedCurrency;
                                    }

                                    if (field.name == 'amount') {
                                        appliedValue[0] = this.selectedCurrency;
                                        appliedValue[1] = requestedValue;
                                    }

                                    appliedColumn.value = [appliedValue];
                                } else {
                                    let appliedValue = [this.selectedCurrency, ''];

                                    if (field.name == 'currency') {
                                        appliedValue[0] = requestedValue;
                                    }

                                    if (field.name == 'amount') {
                                        appliedValue[1] = requestedValue;
                                    }

                                    this.applied.filters.columns.push({
                                        index: column.index,
                                        value: [appliedValue]
                                    });
                                }

                                break;
                            default:
                                if (appliedColumn) {
                                    appliedColumn.value.push(requestedValue);
                                } else {
                                    this.applied.filters.columns.push({
                                        ...column,
                                        value: [requestedValue]
                                    });
                                }

                                break;
                        }
                    }
                },

                managedColumns(columns) {
                    this.available.meta.managedColumn.columns = columns;
                    this.get();

                    this.autosaveAppliedView();
                },

                autosaveAppliedView() {
                    if (! this.appliedViewId || ! this.appliedViewOwner || ! this.viewsSrc) {
                        return;
                    }

                    const signature = this.dirtySignature();

                    if (signature === this.viewSnapshot) {
                        return;
                    }

                    const name = this.appliedViewLabel;

                    this.$axios.post(this.viewsSrc, {
                        name: name,
                        is_shared: this.appliedViewShared,
                        payload: this.currentViewPayload(),
                    })
                        .then(response => {
                            const saved = response.data.view;

                            this.appliedViewId = saved?.id ?? this.appliedViewId;
                            this.viewSnapshot = signature;

                            const cached = this.savedViews.find(view => view.id === this.appliedViewId);

                            if (cached && saved) {
                                cached.payload = saved.payload;
                            }

                            this.updateDatagrids();
                        })
                        .catch(error => {
                            this.$emitter.emit('add-flash', {
                                type: 'error',
                                message: error.response?.data?.message ?? '',
                            });
                        });
                },

                //================================================================
                // Filters logic, will move it from here once completed.
                //================================================================

                /**
                 * Parse filter parameters from URL query string.
                 *
                 * Supports two shapes:
                 * - value-list filters:     ?filters[column][]=value
                 * - operator/condition filters (for integer/date/price columns
                 *   with an operator control, e.g. a dashboard drill-down link
                 *   that needs "less than 80"): ?filters[column][operator]=lt&filters[column][value]=80
                 *
                 * @returns {object}
                 */
                parseUrlFilters() {
                    const filters = {};
                    const conditions = Object.create(null);
                    const params = new URLSearchParams(window.location.search);

                    for (const [key, value] of params.entries()) {
                        const listMatch = key.match(/^filters\[([^\]]+)\]\[\]$/);

                        if (listMatch) {
                            const filterIndex = listMatch[1];

                            if (! filters[filterIndex]) {
                                filters[filterIndex] = [];
                            }

                            filters[filterIndex].push(value);

                            continue;
                        }

                        const conditionMatch = key.match(/^filters\[([^\]]+)\]\[(operator|value|value2|currency)\]$/);

                        if (conditionMatch) {
                            const [, filterIndex, field] = conditionMatch;

                            if (! conditions[filterIndex]) {
                                conditions[filterIndex] = {};
                            }

                            conditions[filterIndex][field] = value;
                        }
                    }

                    for (const [filterIndex, condition] of Object.entries(conditions)) {
                        if (condition.operator) {
                            filters[filterIndex] = [condition];
                        }
                    }

                    return filters;
                },

                /**
                 * Read the channel/locale scope off the page URL, so a deep link such as the
                 * dashboard's channel-readiness drill-down wins over a saved view's stored scope.
                 *
                 * @param {URLSearchParams} urlParams
                 * @returns {object|null}
                 */
                parseUrlScope(urlParams) {
                    const scope = {};

                    ['channel', 'locale'].forEach(key => {
                        const value = urlParams.get(key);

                        if (value) {
                            scope[key] = value;
                        }
                    });

                    return Object.keys(scope).length ? scope : null;
                },

                /**
                 * Apply URL filter params, replacing any localStorage filters entirely.
                 * URL-sourced filters are tracked so they are excluded from localStorage persistence.
                 *
                 * @param {object} urlFilters
                 * @returns {void}
                 */
                applyUrlFilters(urlFilters) {
                    /**
                     * Clear all existing column filters (except global search) so URL filters
                     * are the sole source of truth — no stale localStorage filters leak through.
                     */
                    this.applied.filters.columns = this.applied.filters.columns.filter(
                        col => col.index === 'all'
                    );

                    for (const [index, values] of Object.entries(urlFilters)) {
                        this.applied.filters.columns.push({
                            index: index,
                            value: values,
                        });

                        this.urlFilterIndices.push(index);

                        if (! this.activeFilterIndices.includes(index)) {
                            this.activeFilterIndices.push(index);
                        }
                    }

                    /**
                     * Reset pagination when applying URL filters.
                     */
                    this.applied.pagination.page = 1;
                },

                findAppliedColumn(columnIndex) {
                    return this.applied.filters.columns.find(column => column.index === columnIndex);
                },

                hasAnyAppliedColumnValues(columnIndex) {
                    let appliedColumn = this.findAppliedColumn(columnIndex);

                    return appliedColumn?.value.length > 0;
                },

                getAppliedColumnValues(columnIndex) {
                    let appliedColumn = this.findAppliedColumn(columnIndex);

                    return appliedColumn?.value ?? [];
                },

                setAppliedColumnValues(column, values) {
                    if (! values.length) {
                        this.applied.filters.columns = this.applied.filters.columns.filter(
                            appliedColumn => appliedColumn.index !== column.index
                        );

                        return;
                    }

                    let appliedColumn = this.findAppliedColumn(column.index);

                    if (appliedColumn) {
                        appliedColumn.value = values;
                    } else {
                        this.applied.filters.columns.push({ index: column.index, value: values });
                    }
                },

                removeAppliedColumnValue(columnIndex, appliedColumnValue) {
                    let appliedColumn = this.findAppliedColumn(columnIndex);

                    appliedColumn.value = appliedColumn?.value.filter(value => value !== appliedColumnValue);

                    /**
                     * Clean up is done here. If there are no applied values present, there is no point in including the applied column as well.
                     */
                    if (!appliedColumn.value.length) {
                        this.applied.filters.columns = this.applied.filters.columns.filter(column => column.index !== columnIndex);
                    }
                },

                removeAppliedColumnAllValues(columnIndex) {
                    this.applied.filters.columns = this.applied.filters.columns.filter(column => column.index !== columnIndex);

                    this.get({}, { refreshInPlace: true, closeDrawer: false });

                    this.autosaveAppliedView();
                },

                //================================================================
                // Mass actions logic, will move it from here once completed.
                //================================================================

                setCurrentSelectionMode() {
                    this.applied.massActions.meta.mode = 'none';

                    if (! this.available.records.length) {
                        return;
                    }

                    let selectionCount = 0;

                    this.available.records.forEach(record => {
                        const id = record[this.available.meta.primary_column];

                        if (this.applied.massActions.indices.includes(id)) {
                            this.applied.massActions.meta.mode = 'partial';

                            ++selectionCount;
                        }
                    });

                    if (this.available.records.length === selectionCount) {
                        this.applied.massActions.meta.mode = 'all';
                    }
                },

                selectAllRecords() {
                    this.setCurrentSelectionMode();

                    if (['all', 'partial'].includes(this.applied.massActions.meta.mode)) {
                        this.available.records.forEach(record => {
                            const id = record[this.available.meta.primary_column];

                            this.applied.massActions.indices = this.applied.massActions.indices.filter(selectedId => selectedId !== id);
                        });

                        this.applied.massActions.meta.mode = 'none';
                    } else {
                        this.available.records.forEach(record => {
                            const id = record[this.available.meta.primary_column];

                            let found = this.applied.massActions.indices.find(selectedId => selectedId === id);

                            if (!found) {
                                this.applied.massActions.indices.push(id);
                            }
                        });

                        this.applied.massActions.meta.mode = 'all';
                    }
                },

                /**
                 * Select every record matching the current filters/search across all pages. No ids
                 * are fetched: mass actions that support it receive the grid's filters instead, so
                 * the selection is not capped by what the browser can hold.
                 *
                 * @returns {void}
                 */
                selectAllMatching() {
                    this.applied.massActions.excludedIndices = [];

                    this.addPageToSelection();

                    this.applied.massActions.meta.allMatching = true;
                },

                addPageToSelection() {
                    this.available.records.forEach(record => {
                        const id = record[this.available.meta.primary_column];

                        if (
                            ! this.applied.massActions.indices.includes(id)
                            && ! this.applied.massActions.excludedIndices.includes(id)
                        ) {
                            this.applied.massActions.indices.push(id);
                        }
                    });
                },

                syncExcludedIndices() {
                    const pageIds = this.available.records.map(record => record[this.available.meta.primary_column]);

                    const excludedIndices = [
                        ...this.applied.massActions.excludedIndices.filter(id => ! pageIds.includes(id)),
                        ...pageIds.filter(id => ! this.applied.massActions.indices.includes(id)),
                    ];

                    if (excludedIndices.length >= (this.available.meta?.total ?? 0)) {
                        this.clearMassSelection();

                        return;
                    }

                    this.applied.massActions.excludedIndices = excludedIndices;
                },

                /**
                 * Resolve the request payload describing the selection for a mass action. In "all
                 * matching" mode, actions that support it get the grid's filters; any other action
                 * falls back to the id list resolved server-side. Empty sort and filter values are
                 * dropped: the listing's query string never carries them, and in a JSON body the grid
                 * rejects an empty sort and turns an empty search into a filter matching nothing.
                 *
                 * @param {object} action
                 * @returns {Promise<object>}
                 */
                resolveSelection(action) {
                    if (! this.applied.massActions.meta.allMatching) {
                        return Promise.resolve({ indices: this.applied.massActions.indices });
                    }

                    const excludedIndices = [...this.applied.massActions.excludedIndices];

                    const excludedKeys = new Set(excludedIndices.map(String));

                    if (action.supportsSelectAll) {
                        const { sort, filters, ...params } = this.queryParams();

                        const appliedFilters = Object.fromEntries(
                            Object.entries(filters).filter(([, value]) => ! Array.isArray(value) || value.length)
                        );

                        return Promise.resolve({
                            ...params,
                            ...(Object.keys(appliedFilters).length ? { filters: appliedFilters } : {}),
                            ...(excludedIndices.length ? { excluded_indices: excludedIndices } : {}),
                            select_all: 1,
                        });
                    }

                    this.isSelectingAllMatching = true;

                    const truncationMessage = action.warnTruncation ? this.selectionTruncationMessage(action) : null;

                    if (truncationMessage) {
                        this.$emitter.emit('add-flash', { type: 'warning', message: truncationMessage });
                    }

                    return this.$axios
                        .get(this.src, { params: { ...this.queryParams(), mass_action_ids: 1 } })
                        .then(response => ({
                            indices: (response.data?.ids ?? []).filter(id => ! excludedKeys.has(String(id))),
                        }))
                        .finally(() => {
                            this.isSelectingAllMatching = false;
                        });
                },

                /**
                 * Warning shown when "all matching" is selected but the action can only receive the
                 * id list, which the server caps.
                 *
                 * @param {object} action
                 * @returns {string|null}
                 */
                selectionTruncationMessage(action) {
                    const limit = this.available.meta?.mass_action_id_limit;

                    const total = this.available.meta?.total ?? 0;

                    if (! this.applied.massActions.meta.allMatching || action.supportsSelectAll || ! limit || total <= limit) {
                        return null;
                    }

                    return "@lang('admin::app.components.datagrid.index.selection-truncated')"
                        .replace(':limit', limit)
                        .replace(':total', total);
                },

                clearMassSelection() {
                    this.applied.massActions.indices = [];
                    this.applied.massActions.excludedIndices = [];
                    this.applied.massActions.meta.mode = 'none';
                    this.applied.massActions.meta.allMatching = false;
                },

                validateMassAction() {
                    if (! this.selectedCount) {
                        this.$emitter.emit('add-flash', { type: 'warning', message: "@lang('admin::app.components.datagrid.index.no-records-selected')" });

                        return false;
                    }

                    if (! this.applied.massActions.meta.action) {
                        this.$emitter.emit('add-flash', { type: 'warning', message: "@lang('admin::app.components.datagrid.index.must-select-a-mass-action')" });

                        return false;
                    }

                    if (
                        this.applied.massActions.meta.action?.options?.length &&
                        this.applied.massActions.value === null
                    ) {
                        this.$emitter.emit('add-flash', { type: 'warning', message: "@lang('admin::app.components.datagrid.index.must-select-a-mass-action-option')" });

                        return false;
                    }

                    return true;
                },

                performMassAction(currentAction, currentOption = null) {
                    this.applied.massActions.meta.action = currentAction;

                    if (currentOption) {
                        this.applied.massActions.value = currentOption.value;
                    }

                    if (! this.validateMassAction()) {
                        return;
                    }

                    const {
                        action
                    } = this.applied.massActions.meta;

                    const method = action.method.toLowerCase();
                    const actionType = action?.options?.actionType?.toLowerCase() ?? '';
                    const modal = action?.options?.modal ?? null;

                    let modalEvent = 'open-confirm-modal';

                    if (actionType === 'delete') {
                        modalEvent = 'open-delete-modal';
                    } else if (modal) {
                        modalEvent = modal;
                    }

                    const truncationMessage = this.selectionTruncationMessage(action);

                    if (truncationMessage && modal) {
                        this.$emitter.emit('add-flash', { type: 'warning', message: truncationMessage });
                    }

                    this.$emitter.emit(modalEvent, {
                        ...(truncationMessage && ! modal ? { message: truncationMessage } : {}),
                        agree: (data) => {
                            const value = this.applied.massActions.value;

                            this.resolveSelection(action).then(selection => this.sendMassAction(action, method, actionType, selection, value, data));

                            this.clearMassSelection();
                        }
                    });
                },

                sendMassAction(action, method, actionType, selection, value, data) {
                    if (this.isMassActionPending) {
                        return;
                    }

                    this.isMassActionPending = true;

                    switch (method) {
                        case 'post':
                        case 'put':
                        case 'patch':
                            this.$axios[method](action.url, {
                                    ...selection,
                                    value: value,
                                    filter: data
                                })
                                .then(response => {
                                    if (response.data.redirect && actionType === 'redirect') {
                                        this.$navigate(response.data.redirect);
                                        return;
                                    }

                                    this.$emitter.emit('add-flash', {
                                        type: 'success',
                                        message: response.data.message
                                    });

                                    this.get();
                                })
                                .catch((error) => this.handleActionError(error))
                                .finally(() => {
                                    this.isMassActionPending = false;
                                });

                            break;

                        case 'delete':
                            this.$axios[method](action.url, selection)
                                .then(response => {
                                    this.$emitter.emit('add-flash', {
                                        type: 'success',
                                        message: response.data.message
                                    });

                                    this.get();
                                })
                                .catch((error) => this.handleActionError(error))
                                .finally(() => {
                                    this.isMassActionPending = false;
                                });

                            break;

                        default:
                            this.isMassActionPending = false;

                            console.error('Method not supported.');

                            break;
                    }
                },

                handleActionError(error) {
                    this.$emitter.emit('add-flash', {
                        type: 'error',
                        message: error.response?.data?.message
                            || @json(trans('admin::app.components.datagrid.index.action-failed'))
                    });

                    if (error.response?.status === 404) {
                        this.get();
                    }
                },

                //=======================================================================================
                // Support for previous applied values in datagrids. All code is based on local storage.
                //=======================================================================================

                updateDatagrids() {
                    if (this.isTemporaryView) {
                        return;
                    }

                    let datagrids = this.getDatagrids();

                    /**
                     * Strip URL-sourced filters before persisting to localStorage so they
                     * do not leak into future visits without URL params.
                     */
                    let appliedForStorage = this.applied;

                    if (this.urlFilterIndices.length) {
                        appliedForStorage = JSON.parse(JSON.stringify(this.applied));

                        appliedForStorage.filters.columns = appliedForStorage.filters.columns.filter(
                            col => ! this.urlFilterIndices.includes(col.index)
                        );
                    }

                    if (datagrids?.length) {
                        const currentDatagrid = datagrids.find(({ src }) => src === this.stateKey);

                        if (currentDatagrid) {
                            datagrids = datagrids.map(datagrid => {
                                if (datagrid.src === this.stateKey) {
                                    return {
                                        ...datagrid,
                                        requestCount: ++datagrid.requestCount,
                                        available: this.available,
                                        applied: appliedForStorage,
                                        activeFilterIndices: this.activeFilterIndices,
                                        addedFilterColumns: this.addedFilterColumns,
                                        appliedViewId: this.appliedViewId,
                                        appliedViewLabel: this.appliedViewLabel,
                                        appliedViewShared: this.appliedViewShared,
                                        appliedViewOwner: this.appliedViewOwner,
                                        viewSnapshot: this.viewSnapshot,
                                        viewScope: this.viewScope,
                                    };
                                }

                                return datagrid;
                            });
                        } else {
                            datagrids.push(this.getDatagridInitialProperties());
                        }
                    } else {
                        datagrids = [this.getDatagridInitialProperties()];
                    }

                    this.setDatagrids(datagrids);
                },

                getDatagridInitialProperties() {
                    let appliedForStorage = this.applied;

                    if (this.urlFilterIndices.length) {
                        appliedForStorage = JSON.parse(JSON.stringify(this.applied));

                        appliedForStorage.filters.columns = appliedForStorage.filters.columns.filter(
                            col => ! this.urlFilterIndices.includes(col.index)
                        );
                    }

                    return {
                        src: this.stateKey,
                        requestCount: 0,
                        available: this.available,
                        applied: appliedForStorage,
                        activeFilterIndices: this.activeFilterIndices,
                        addedFilterColumns: this.addedFilterColumns,
                        appliedViewId: this.appliedViewId,
                        appliedViewLabel: this.appliedViewLabel,
                        appliedViewShared: this.appliedViewShared,
                        appliedViewOwner: this.appliedViewOwner,
                        viewSnapshot: this.viewSnapshot,
                        viewScope: this.viewScope,
                    };
                },

                getDatagridsStorageKey() {
                    return 'datagrids';
                },

                getDatagrids() {
                    let datagrids = localStorage.getItem(
                        this.getDatagridsStorageKey()
                    );

                    return JSON.parse(datagrids) ?? [];
                },

                setDatagrids(datagrids) {
                    localStorage.setItem(
                        this.getDatagridsStorageKey(),
                        JSON.stringify(datagrids)
                    );
                },

                //================================================================
                // Remaining logic, will check.
                //================================================================

                handleRowClick($event, record) {
                    if ($event.target.closest('a, button')) {
                        return;
                    }

                    const selection = $event.view.getSelection();

                    if (selection && selection.toString().length > 0) {
                        return;
                    }

                    this.performAction(record.actions.find(action => action.index === 'edit'), record);
                },

                performAction(action, record) {
                    if (!action) {
                        return;
                    }

                    const method = action.method.toLowerCase();

                    switch (method) {
                        case 'get':
                            if (window.unopim && typeof window.unopim.visit === 'function') {
                                window.unopim.visit(action.url);
                            } else {
                                window.location.href = action.url;
                            }

                            break;

                        case 'copy':
                            this.copyToClipboard(action.url);

                            break;

                        case 'edit-share':
                            this.$emitter.emit('open-share-edit-modal', {
                                url:    action.url,
                                record: record,
                            });

                            break;

                        case 'post':
                        case 'put':
                        case 'patch':
                        case 'delete':
                            this.$emitter.emit('delete' === method ? 'open-delete-modal' : 'open-confirm-modal', {
                                agree: () => {
                                    this.$axios[method](action.url)
                                        .then(response => {
                                            if (response.data.redirect_url) {
                                                this.$navigate(response.data.redirect_url);

                                                return;
                                            }

                                            this.$emitter.emit('add-flash', { type: 'success', message: response.data.message });

                                            this.get();
                                        })
                                        .catch((error) => this.handleActionError(error));
                                }
                            });

                            break;

                        default:
                            console.error('Method not supported.');

                            break;
                    }
                },

                copyToClipboard(text) {
                    const success = () => this.$emitter.emit('add-flash', { type: 'success', message: "@lang('admin::app.components.datagrid.index.link-copied')" });
                    const failure = () => this.$emitter.emit('add-flash', { type: 'error', message: "@lang('admin::app.components.datagrid.index.copy-failed')" });

                    if (navigator.clipboard && window.isSecureContext) {
                        navigator.clipboard.writeText(text).then(success).catch(failure);

                        return;
                    }

                    const textarea = document.createElement('textarea');
                    textarea.value = text;
                    textarea.style.position = 'fixed';
                    textarea.style.opacity = '0';
                    document.body.appendChild(textarea);
                    textarea.focus();
                    textarea.select();

                    try {
                        document.execCommand('copy') ? success() : failure();
                    } catch (e) {
                        failure();
                    }

                    document.body.removeChild(textarea);
                },

                filterLabel(column) {
                    return column.filter_label ?? column.label;
                },

                currentViewSignature() {
                    return JSON.stringify(this.currentViewPayload());
                },

                /**
                 * Signature of the applied filter values, the column selection and the
                 * scope. Paging, sorting or opening an empty filter row must NOT read as
                 * "unsaved changes" against an applied saved filter; the columns must,
                 * since a saved filter carries them and restores them when cleared.
                 */
                dirtySignature() {
                    const filters = this.applied.filters.columns
                        .filter(column => column.index !== 'all' && (column.value?.length ?? 0) > 0)
                        .map(column => ({ index: column.index, value: column.value }))
                        .sort((a, b) => a.index.localeCompare(b.index));

                    return JSON.stringify({
                        filters,
                        columns: this.available.meta?.managedColumn?.columns ?? [],
                        channel: this.activeScopeChannel,
                        locale: this.activeScopeLocale,
                    });
                },

                hasUnsavedFilters() {
                    if (this.appliedViewId) {
                        return ! this.appliedViewOwner && this.dirtySignature() !== this.viewSnapshot;
                    }

                    return this.hasAppliedFilters();
                },

                appliedFilterCount() {
                    return this.applied.filters.columns.filter(
                        column => column.index !== 'all' && (column.value?.length ?? 0) > 0
                    ).length;
                },

                hasAppliedFilters() {
                    return this.appliedFilterCount() > 0;
                },

                clearAllFilters() {
                    if (! this.hasAppliedFilters() && ! this.appliedViewId) {
                        this.closeSavedFilters();

                        return;
                    }

                    this.applied.filters.columns = this.applied.filters.columns.filter(
                        column => column.index === 'all'
                    );

                    this.attributeConditions = {};

                    const hadView = !! this.appliedViewId;

                    this.appliedViewId = null;
                    this.appliedViewLabel = null;
                    this.appliedViewShared = false;
                    this.appliedViewOwner = false;
                    this.viewSnapshot = null;

                    if (hadView) {
                        this.resetGridLayout();
                    }

                    this.applied.pagination.page = 1;

                    this.closeSavedFilters();

                    this.get({}, { refreshInPlace: true, closeDrawer: false });
                },

                resetGridLayout() {
                    if (this.available.meta?.managedColumn) {
                        this.available.meta.managedColumn.columns = undefined;
                    }

                    this.activeFilterIndices = [];
                    this.addedFilterColumns = {};
                    this.applied.sort = { column: null, order: null };
                    this.applied.pagination.perPage = this.defaultPerPage;
                    this.viewScope = null;
                    this.urlScope = null;
                },

                columnScopeHint(column) {
                    if (! column.scope || ! this.scopeOptions.length) {
                        return '';
                    }

                    const channel = this.activeScopeChannelOption?.name ?? this.activeScopeChannel;

                    const locale = this.activeScopeLocaleOption?.name ?? this.activeScopeLocale;

                    return {
                        channel: channel,
                        locale: locale,
                        channel_locale: [channel, locale].filter(Boolean).join(' · '),
                    }[column.scope] ?? '';
                },

                changeScope(channelCode, localeCode = null) {
                    const channel = this.scopeOptions.find(option => option.code === channelCode);

                    if (! channel) {
                        return;
                    }

                    const locales = channel.locales ?? [];

                    const requestedLocale = localeCode ?? this.activeScopeLocale;

                    const locale = locales.some(option => option.code === requestedLocale)
                        ? requestedLocale
                        : (locales[0]?.code ?? null);

                    if (channel.code === this.activeScopeChannel && locale === this.activeScopeLocale) {
                        return;
                    }

                    this.urlScope = null;

                    this.viewScope = {
                        channel: channel.code,
                        locale: locale,
                    };

                    this.isScopeChanging = true;

                    this.applied.pagination.page = 1;

                    this.clearMassSelection();

                    this.get();

                    this.autosaveAppliedView();
                },

                closeSavedFilters() {
                    const dropdown = this.$refs.savedFilters;

                    if (dropdown) {
                        dropdown.isActive = false;
                    }
                },

                loadViews() {
                    this.viewsLoading = true;

                    this.$axios.get(this.viewsSrc, { params: { query: this.viewSearch } })
                        .then(response => {
                            this.savedViews = response.data.views ?? [];
                        })
                        .catch(() => {
                            this.savedViews = [];
                        })
                        .finally(() => {
                            this.viewsLoading = false;
                        });
                },

                activeViewId() {
                    return this.hasUnsavedFilters() ? null : this.appliedViewId;
                },

                appliedViewName() {
                    if (! this.activeViewId()) {
                        return '@lang('admin::app.components.datagrid.filters.saved-filters.title')';
                    }

                    /**
                     * Prefer the cached name so searching the dropdown (which replaces the
                     * savedViews list with a filtered set) can't blank the toolbar label.
                     */
                    return this.appliedViewLabel
                        ?? this.savedViews.find(view => view.id === this.appliedViewId)?.name
                        ?? '@lang('admin::app.components.datagrid.filters.saved-filters.title')';
                },

                applyView(view) {
                    const payload = view.payload ?? {};

                    this.attributeConditions = {};

                    this.applied.filters.columns = (payload.filters ?? []).map(column => ({
                        index: column.index,
                        value: column.value,
                    }));

                    if (! this.findAppliedColumn('all')) {
                        this.applied.filters.columns.push({ index: 'all', value: [] });
                    }

                    this.activeFilterIndices = [...(payload.activeFilterIndices ?? [])];

                    this.applied.sort = {
                        column: payload.sort?.column ?? null,
                        order: payload.sort?.order ?? null,
                    };

                    this.applied.pagination.page = 1;
                    this.applied.pagination.perPage = payload.perPage ?? this.applied.pagination.perPage;

                    if (this.available.meta?.managedColumn) {
                        this.available.meta.managedColumn.columns = payload.columns ?? [];
                    }

                    this.viewScope = {
                        channel: payload.channel ?? null,
                        locale: payload.locale ?? null,
                    };

                    this.urlScope = null;

                    this.appliedViewId = view.id;
                    this.appliedViewLabel = view.name;
                    this.appliedViewShared = !! view.is_shared;
                    this.appliedViewOwner = !! view.is_owner;
                    this.viewSnapshot = this.dirtySignature();

                    this.closeSavedFilters();

                    this.get({}, { refreshInPlace: true, closeDrawer: true });
                },

                currentViewPayload() {
                    return {
                        filters: this.applied.filters.columns.map(column => ({
                            index: column.index,
                            value: column.value,
                        })),
                        activeFilterIndices: [...this.activeFilterIndices],
                        columns: this.available.meta?.managedColumn?.columns ?? [],
                        sort: {
                            column: this.applied.sort.column ?? null,
                            order: this.applied.sort.order ?? null,
                        },
                        perPage: this.applied.pagination.perPage,
                        channel: this.activeScopeChannel,
                        locale: this.activeScopeLocale,
                    };
                },

                /**
                 * Save the filters set in the drawer as a view and show the result.
                 */
                saveViewFromDrawer() {
                    if (! this.viewName.trim()) {
                        return;
                    }

                    this.saveView();

                    this.runFilters();
                },

                saveView() {
                    if (! this.viewName.trim()) {
                        return;
                    }

                    const name = this.viewName.trim();

                    this.$axios.post(this.viewsSrc, {
                        name: name,
                        is_shared: this.viewShared,
                        payload: this.currentViewPayload(),
                    })
                        .then(response => {
                            this.$emitter.emit('add-flash', { type: 'success', message: response.data.message });

                            this.appliedViewId = response.data.view?.id ?? null;
                            this.appliedViewLabel = response.data.view?.name ?? name;
                            this.appliedViewShared = !! response.data.view?.is_shared;
                            this.appliedViewOwner = true;
                            this.viewSnapshot = this.dirtySignature();
                            this.viewName = '';
                            this.viewShared = false;
                            this.showSaveViewForm = false;

                            this.updateDatagrids();

                            this.closeSavedFilters();

                            this.loadViews();
                        })
                        .catch(error => {
                            this.$emitter.emit('add-flash', {
                                type: 'error',
                                message: error.response?.data?.message ?? '',
                            });
                        });
                },

                deleteView(view) {
                    this.$emitter.emit('open-delete-modal', {
                        agree: () => this.destroyView(view),
                    });
                },

                destroyView(view) {
                    this.$axios.delete(`${this.viewsSrc}/${view.id}`)
                        .then(response => {
                            this.$emitter.emit('add-flash', { type: 'success', message: response.data.message });

                            if (this.appliedViewId === view.id) {
                                this.clearAllFilters();
                            }

                            this.loadViews();
                        })
                        .catch(error => {
                            this.$emitter.emit('add-flash', {
                                type: 'error',
                                message: error.response?.data?.message ?? '',
                            });
                        });
                },

                isFilterExpanded(columnIndex) {
                    return this.expandedFilter === columnIndex;
                },

                toggleFilterEditor(columnIndex) {
                    this.expandedFilter = this.isFilterExpanded(columnIndex) ? null : columnIndex;
                },

                filterHasValue(column) {
                    if (this.isAttributeFilter(column)) {
                        return !! this.findAppliedColumn(column.index);
                    }

                    return this.hasAnyAppliedColumnValues(column.index);
                },

                filterSummary(column) {
                    if (! this.filterHasValue(column)) {
                        return '';
                    }

                    if (this.isAttributeFilter(column)) {
                        return this.attributeConditionSummary(column);
                    }

                    return this.appliedValuesSummary(column, this.getAppliedColumnValues(column.index));
                },

                collapsedSummary(column) {
                    return this.filterHasValue(column)
                        ? this.filterSummary(column)
                        : '@lang('admin::app.components.datagrid.filters.no-value')';
                },

                attributeConditionSummary(column) {
                    const condition = this.attributeCondition(column.index);
                    const control = this.attributeValueControl(column);

                    const parts = [this.attributeOperatorLabel(column)];

                    if (column.type === 'price' && condition.currency) {
                        parts.push(this.attributeCurrencyLabel(column));
                    }

                    if (control === 'boolean') {
                        parts.push(this.attributeValueLabel(column));
                    } else if (control === 'category_tree') {
                        parts.push(this.treeSelectionLabel(column));
                    } else if (control !== 'none') {
                        parts.push(Array.isArray(condition.value) ? condition.value.join(', ') : condition.value);
                    }

                    if (this.hasConditionValue(condition.value2)) {
                        parts.push('–', condition.value2);
                    }

                    return parts.filter(part => `${part ?? ''}`.length).join(' ');
                },

                appliedValuesSummary(column, values) {
                    if (column.type === 'boolean') {
                        return values
                            .map(value => column.options?.find(option => option.value == value)?.label ?? value)
                            .join(', ');
                    }

                    if (column.type === 'dropdown') {
                        if (column.options?.type === 'basic') {
                            return values
                                .map(value => column.options.params.options.find(option => option.value == value)?.label ?? value)
                                .join(', ');
                        }

                        return '@lang('admin::app.components.datagrid.filters.values-selected')'.replace(':count', values.length);
                    }

                    return values
                        .map(value => Array.isArray(value) ? value.filter(Boolean).join(' – ') : value)
                        .join(', ');
                },

                getActiveFilterColumns() {
                    return this.activeFilterIndices
                        .map(index => this.available.columns.find(col => col.index === index && col.filterable))
                        .filter(Boolean);
                },

                getInactiveFilterColumns() {
                    return this.available.columns.filter(
                        col => col.filterable && !this.activeFilterIndices.includes(col.index)
                    );
                },

                addActiveFilter(columnIndex) {
                    if (!this.activeFilterIndices.includes(columnIndex)) {
                        this.activeFilterIndices.push(columnIndex);
                    }

                    this.updateDatagrids();
                },

                filterPickerList() {
                    const search = this.filterPickerSearch.toLowerCase();

                    const matchesSearch = col => ! search || this.filterLabel(col).toLowerCase().includes(search);

                    const local = this.getInactiveFilterColumns().filter(matchesSearch);

                    if (! this.filterAttributesSrc) {
                        return local;
                    }

                    const localIndices = local.map(col => col.index);

                    return local.concat(
                        this.pickerOptions.filter(
                            col => ! this.activeFilterIndices.includes(col.index) && ! localIndices.includes(col.index)
                        )
                    );
                },

                toggleFilterPicker() {
                    this.showFilterPicker = ! this.showFilterPicker;
                    this.filterPickerSearch = '';

                    if (this.showFilterPicker) {
                        if (this.filterAttributesSrc) {
                            this.loadFilterAttributes(true);
                        }

                        this.$nextTick(() => {
                            this.$refs.filterPicker?.scrollIntoView({ behavior: 'smooth', block: 'end' });

                            this.$refs.filterPickerSearchInput?.focus({ preventScroll: true });
                        });
                    }
                },

                onFilterPickerScroll(event) {
                    if (! this.filterAttributesSrc) {
                        return;
                    }

                    const el = event.target;

                    if (el.scrollTop + el.clientHeight >= el.scrollHeight - 48) {
                        this.loadFilterAttributes(false);
                    }
                },

                selectFilterAttribute(column) {
                    if (! this.available.columns.some(c => c.index === column.index)) {
                        this.available.columns.push(column);
                    }

                    this.addedFilterColumns[column.index] = column;

                    this.showFilterPicker = false;

                    this.addActiveFilter(column.index);

                    this.expandedFilter = column.index;

                    this.syncAttributeConditions();
                },

                isAttributeFilter(column) {
                    return !! column.attribute_type
                        && ! this.defaultFilterIndices.includes(column.index);
                },

                attributeCondition(columnIndex) {
                    if (! this.attributeConditions[columnIndex]) {
                        this.attributeConditions[columnIndex] = {
                            operator: '',
                            value:    '',
                            value2:   '',
                            currency: '',
                        };
                    }

                    return this.attributeConditions[columnIndex];
                },

                attributeOperators(column) {
                    return column.operators ?? [];
                },

                attributeValueControl(column) {
                    const condition = this.attributeCondition(column.index);

                    const operator = this.attributeOperators(column)
                        .find(operator => operator.value === condition.operator);

                    return operator ? operator.control : 'text';
                },

                attributeValueSpansRow(column) {
                    return column.type === 'price'
                        || ['options', 'number_range', 'date_range'].includes(this.attributeValueControl(column));
                },

                attributeOperatorSpansRow(column) {
                    return column.type !== 'price' && this.attributeValueControl(column) === 'none';
                },

                attributeValueOptions(column) {
                    return Array.isArray(column.options) ? column.options : (column.options?.params?.options ?? []);
                },

                treeSelectionCount(column) {
                    const value = this.attributeCondition(column.index).value;

                    return Array.isArray(value) ? value.length : 0;
                },

                treeSelectionLabel(column) {
                    const count = this.treeSelectionCount(column);

                    return count
                        ? @json(trans('admin::app.components.datagrid.filters.values-selected')).replace(':count', count)
                        : @json(trans('admin::app.components.datagrid.filters.select'));
                },

                setAttributeTreeValue(column, codes) {
                    this.attributeCondition(column.index).value = Array.isArray(codes)
                        ? codes.filter(Boolean)
                        : [];

                    this.applyAttributeCondition(column);
                },

                setAttributeOptionValue(column, event) {
                    let parsed = null;

                    try {
                        parsed = event ? JSON.parse(event) : null;
                    } catch (error) {
                        parsed = null;
                    }

                    this.attributeCondition(column.index).value = Array.isArray(parsed)
                        ? parsed.map(option => option?.code ?? option).filter(Boolean)
                        : [];

                    this.applyAttributeCondition(column);
                },

                attributeOptionValue(column) {
                    const value = this.attributeCondition(column.index).value;

                    return Array.isArray(value) ? value.join(',') : `${value ?? ''}`;
                },

                attributeOperatorLabel(column) {
                    const condition = this.attributeCondition(column.index);

                    return this.attributeOperators(column)
                        .find(operator => operator.value === condition.operator)?.label ?? '';
                },

                attributeCurrencyLabel(column) {
                    const condition = this.attributeCondition(column.index);

                    return this.attributeValueOptions(column)
                        .find(option => option.value === condition.currency)?.label ?? '';
                },

                attributeValueLabel(column) {
                    const condition = this.attributeCondition(column.index);

                    return this.attributeValueOptions(column)
                        .find(option => `${option.value}` === `${condition.value}`)?.label ?? '';
                },

                setAttributeCurrency(column, currency) {
                    this.attributeCondition(column.index).currency = currency;

                    this.applyAttributeCondition(column);
                },

                setAttributeConditionValue(column, key, value) {
                    this.attributeCondition(column.index)[key] = value;

                    this.applyAttributeCondition(column);
                },

                setAttributeValue(column, value) {
                    this.attributeCondition(column.index).value = value;

                    this.applyAttributeCondition(column);
                },

                syncAttributeConditions() {
                    (this.available.columns ?? []).forEach(column => {
                        if (! this.isAttributeFilter(column)) {
                            return;
                        }

                        const condition = this.attributeCondition(column.index);
                        const applied = this.findAppliedColumn(column.index)?.value?.[0];

                        if (applied && typeof applied === 'object') {
                            condition.operator = applied.operator ?? '';
                            condition.value    = applied.value ?? '';
                            condition.value2   = applied.value2 ?? '';
                            condition.currency = applied.currency ?? '';
                        }

                        if (! condition.operator) {
                            condition.operator = this.attributeOperators(column)[0]?.value ?? '';
                        }
                    });
                },

                setAttributeOperator(column, operator) {
                    const condition = this.attributeCondition(column.index);
                    const previous = this.attributeValueControl(column);

                    condition.operator = operator;

                    if (this.attributeValueControl(column) !== previous) {
                        condition.value = '';
                        condition.value2 = '';
                    }

                    this.applyAttributeCondition(column);
                },

                hasConditionValue(value) {
                    return Array.isArray(value) ? value.length > 0 : `${value ?? ''}`.length > 0;
                },

                isConditionComplete(column, condition, control) {
                    if (! condition.operator) {
                        return false;
                    }

                    if (column.type === 'price' && ! condition.currency) {
                        return false;
                    }

                    if (control === 'none') {
                        return true;
                    }

                    if (control === 'number_range' || control === 'date_range') {
                        return this.hasConditionValue(condition.value) && this.hasConditionValue(condition.value2);
                    }

                    return this.hasConditionValue(condition.value);
                },

                applyAttributeCondition(column) {
                    const condition = this.attributeCondition(column.index);
                    const control = this.attributeValueControl(column);

                    this.applied.filters.columns = this.applied.filters.columns.filter(
                        appliedColumn => appliedColumn.index !== column.index
                    );

                    if (! this.isConditionComplete(column, condition, control)) {
                        return;
                    }

                    const payload = {
                        operator: condition.operator,
                        value:    control === 'none' ? '' : condition.value,
                    };

                    if (control === 'number_range' || control === 'date_range') {
                        payload.value2 = condition.value2;
                    }

                    if (column.type === 'price') {
                        payload.currency = condition.currency;
                    }

                    this.applied.filters.columns.push({
                        index: column.index,
                        value: [payload],
                    });
                },

                loadFilterAttributes(reset = false) {
                    if (! this.filterAttributesSrc || this.filterPickerLoading) {
                        return;
                    }

                    if (reset) {
                        this.filterPickerPage = 1;
                    } else {
                        if (this.filterPickerPage >= this.filterPickerLastPage) {
                            return;
                        }

                        this.filterPickerPage += 1;
                    }

                    this.filterPickerLoading = true;

                    this.$axios.get(this.filterAttributesSrc, {
                        params: {
                            query: this.filterPickerSearch,
                            page: this.filterPickerPage,
                        },
                    })
                        .then(response => {
                            const options = response.data.options || [];

                            if (reset) {
                                this.pickerOptions = options;
                            } else {
                                const seen = new Set(this.pickerOptions.map(c => c.index));

                                options.forEach(col => {
                                    if (! seen.has(col.index)) {
                                        this.pickerOptions.push(col);
                                    }
                                });
                            }

                            this.filterPickerLastPage = response.data.lastPage || 1;
                            this.filterPickerLoading = false;
                        })
                        .catch(() => {
                            this.filterPickerLoading = false;
                        });
                },

                removeActiveFilter(columnIndex) {
                    if (this.defaultFilterIndices.includes(columnIndex)) {
                        return;
                    }

                    this.activeFilterIndices = this.activeFilterIndices.filter(i => i !== columnIndex);

                    this.applied.filters.columns = this.applied.filters.columns.filter(
                        col => col.index !== columnIndex
                    );

                    this.updateDatagrids();
                },

                checkAndFilter(column) {
                    this.previousPriceValue = this.priceValue;
                    if (this.priceValue && this.selectedCurrency) {
                        this.filterPage(this.priceValue, column, {
                            field: { name: 'amount', currency: this.selectedCurrency },
                            quickFilter: { isActive: false }
                        });
                        this.priceValue = '';
                    }
                },

                selectCurrency(value,column) {
                    this.selectedCurrency = value;
                    this.priceValue = this.previousPriceValue;
                    this.checkAndFilter(column);
                },
            },
        });
    </script>
@endPushOnce
