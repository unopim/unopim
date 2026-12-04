@props([
    'navigationTitle' => '',
    'infoTitle'       => '',
    'storageKey'      => 'unopim-side-rail',
    'sticky'          => false,
    'externalToggle'  => false,
])

<v-side-rail
    navigation-title="{{ $navigationTitle }}"
    info-title="{{ $infoTitle }}"
    storage-key="{{ $storageKey }}"
    :sticky="{{ $sticky ? 'true' : 'false' }}"
    :external-toggle="{{ $externalToggle ? 'true' : 'false' }}"
    {{ $attributes }}
>
    @isset($navigation)
        <template v-slot:navigation>
            {{ $navigation }}
        </template>
    @endisset

    @isset($info)
        <template v-slot:info>
            {{ $info }}
        </template>
    @endisset
</v-side-rail>

@pushOnce('scripts')
    <script
        type="text/x-template"
        id="v-side-rail-template"
    >
        <div
            class="right-column relative flex flex-col self-start shrink-0 transition-all"
            :class="{'items-center': collapsed, 'xl:sticky xl:top-[var(--side-rail-top,0px)]': sticky, 'xl:z-[998]': sticky && ! externalToggle}"
            :style="{ width: collapsed ? '44px' : '360px', maxWidth: '100%' }"
            v-show="! (collapsed && externalToggle)"
        >
            <button
                v-if="! externalToggle"
                type="button"
                class="absolute flex shrink-0 items-center justify-center w-7 h-7 rounded-md text-gray-400 transition-all hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-cherry-800 dark:hover:text-white ltr:right-0 rtl:left-0"
                :style="{ top: sticky ? 'var(--side-rail-toggle-top, -50px)' : '-50px' }"
                :title="collapsed ? expandLabel : collapseLabel"
                :aria-label="collapsed ? expandLabel : collapseLabel"
                @click="toggle"
            >
                <span
                    class="icon-collapse text-2xl transition-all"
                    :class="collapsed ? 'ltr:rotate-[0] rtl:rotate-[180deg]' : 'ltr:rotate-[180deg] rtl:rotate-[0]'"
                ></span>
            </button>

            <div
                class="flex flex-col gap-2 w-full min-h-0"
                :class="{'xl:max-h-[calc(100vh-var(--side-rail-top,0px)-6rem)] xl:overflow-y-auto': sticky}"
                v-show="! collapsed"
            >
                <slot name="navigation"></slot>

                <slot name="info"></slot>
            </div>
        </div>
    </script>

    <script type="module">
        app.component('v-side-rail', {
            template: '#v-side-rail-template',

            props: {
                navigationTitle: {
                    type: String,
                    default: '',
                },

                infoTitle: {
                    type: String,
                    default: '',
                },

                storageKey: {
                    type: String,
                    default: 'unopim-side-rail',
                },

                sticky: {
                    type: Boolean,
                    default: false,
                },

                externalToggle: {
                    type: Boolean,
                    default: false,
                },
            },

            data() {
                return {
                    collapsed: false,
                    collapseLabel: @json(trans('admin::app.components.layouts.side-rail.collapse')),
                    expandLabel: @json(trans('admin::app.components.layouts.side-rail.expand')),
                };
            },

            mounted() {
                this.collapsed = window.localStorage.getItem(this.storageKey) === '1';

                this.$emitter.on('side-rail:toggle', this.toggleFromOutside);

                this.announce();
            },

            beforeUnmount() {
                this.$emitter.off('side-rail:toggle', this.toggleFromOutside);
            },

            methods: {
                toggle() {
                    this.collapsed = ! this.collapsed;

                    window.localStorage.setItem(this.storageKey, this.collapsed ? '1' : '0');

                    this.announce();
                },

                /**
                 * Toggle when an x-admin::layouts.side-rail.toggle for this rail's storage key is clicked.
                 */
                toggleFromOutside(event) {
                    if (event?.storageKey === this.storageKey) {
                        this.toggle();
                    }
                },

                announce() {
                    this.$emitter.emit('side-rail:changed', { storageKey: this.storageKey, collapsed: this.collapsed });
                },
            },
        });
    </script>
@endPushOnce
