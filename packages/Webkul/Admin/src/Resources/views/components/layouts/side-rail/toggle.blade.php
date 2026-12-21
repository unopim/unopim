@props([
    'storageKey' => 'unopim-side-rail',
])

<v-side-rail-toggle
    storage-key="{{ $storageKey }}"
    {{ $attributes }}
></v-side-rail-toggle>

@pushOnce('scripts')
    <script
        type="text/x-template"
        id="v-side-rail-toggle-template"
    >
        <button
            type="button"
            class="flex shrink-0 items-center justify-center w-7 h-7 rounded-md text-gray-400 transition-all hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-cherry-800 dark:hover:text-white"
            :title="collapsed ? expandLabel : collapseLabel"
            :aria-label="collapsed ? expandLabel : collapseLabel"
            :aria-expanded="collapsed ? 'false' : 'true'"
            data-side-rail-toggle
            @click="toggle"
        >
            <span
                class="icon-collapse text-2xl transition-all"
                :class="collapsed ? 'ltr:rotate-[0] rtl:rotate-[180deg]' : 'ltr:rotate-[180deg] rtl:rotate-[0]'"
            ></span>
        </button>
    </script>

    <script type="module">
        app.component('v-side-rail-toggle', {
            template: '#v-side-rail-toggle-template',

            props: {
                storageKey: {
                    type: String,
                    default: 'unopim-side-rail',
                },
            },

            data() {
                return {
                    collapsed: window.localStorage.getItem(this.storageKey) === '1',
                    collapseLabel: @json(trans('admin::app.components.layouts.side-rail.collapse')),
                    expandLabel: @json(trans('admin::app.components.layouts.side-rail.expand')),
                };
            },

            mounted() {
                this.$emitter.on('side-rail:changed', this.sync);
            },

            beforeUnmount() {
                this.$emitter.off('side-rail:changed', this.sync);
            },

            methods: {
                toggle() {
                    this.$emitter.emit('side-rail:toggle', { storageKey: this.storageKey });
                },

                sync(event) {
                    if (event?.storageKey === this.storageKey) {
                        this.collapsed = event.collapsed;
                    }
                },
            },
        });
    </script>
@endPushOnce
