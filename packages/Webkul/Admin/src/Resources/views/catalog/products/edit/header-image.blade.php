@php
    $levelLabel = trans('admin::app.catalog.products.edit.product-level.'.$level['code']);

    $initialSrc = collect($candidates)->pluck('url')->filter()->first() ?? $fallback ?? unopim_asset('images/placeholder.svg');
@endphp

<v-product-header-image
    placeholder="{{ unopim_asset('images/placeholder.svg') }}"
    :initial-candidates='@json(array_values($candidates))'
    fallback="{{ $fallback }}"
    :layers="{{ (int) $level['layers'] }}"
    level="{{ $level['code'] }}"
    label="{{ $levelLabel }}"
>
    <div
        class="h-[60px] w-[60px] shrink-0 overflow-hidden rounded-lg border border-gray-300 bg-white shadow-sm dark:bg-cherry-900"
        data-product-level="{{ $level['code'] }}"
        data-product-layers="{{ $level['layers'] }}"
    >
        <img
            src="{{ $initialSrc }}"
            alt=""
            class="h-full w-full rounded-lg object-cover"
        >
    </div>
</v-product-header-image>

@pushOnce('scripts')
    <script type="text/x-template" id="v-product-header-image-template">
        <div
            class="relative h-[60px] w-[60px] shrink-0"
            role="img"
            :aria-label="label"
            :title="label"
            :data-product-level="level"
            :data-product-layers="layers"
        >
            <span
                v-for="offset in layerOffsets"
                class="absolute rounded-lg border border-gray-300 bg-white shadow-sm dark:bg-cherry-900"
                :class="[offset, layerSize]"
                aria-hidden="true"
            ></span>

            <span
                class="absolute left-0 top-0 overflow-hidden rounded-lg border border-gray-300 bg-white shadow-sm dark:bg-cherry-900"
                :class="layerSize"
            >
                <img
                    :src="src"
                    alt=""
                    class="h-full w-full object-cover"
                    data-product-header-image
                >
            </span>
        </div>
    </script>

    <script type="module">
        app.component('v-product-header-image', {
            template: '#v-product-header-image-template',

            props: {
                placeholder: { type: String, required: true },
                initialCandidates: { type: Array, default: () => [] },
                fallback: { type: String, default: '' },
                layers: { type: Number, default: 1 },
                level: { type: String, required: true },
                label: { type: String, required: true },
            },

            data() {
                return {
                    candidates: this.copyCandidates(),
                };
            },

            computed: {
                src() {
                    return this.candidates.find((candidate) => candidate.url)?.url
                        || this.fallback
                        || this.placeholder;
                },

                layerSize() {
                    return {1: 'h-[60px] w-[60px]', 2: 'h-14 w-14', 3: 'h-[52px] w-[52px]'}[this.layers] ?? 'h-[60px] w-[60px]';
                },

                layerOffsets() {
                    return ['left-2 top-2', 'left-1 top-1'].slice(3 - this.layers);
                },
            },

            mounted() {
                this.$emitter.on('media-image:change', this.onImageChange);

                this.$emitter.on('unsaved-changes:reset', this.reset);
            },

            beforeUnmount() {
                this.$emitter.off('media-image:change', this.onImageChange);

                this.$emitter.off('unsaved-changes:reset', this.reset);
            },

            methods: {
                copyCandidates() {
                    return this.initialCandidates.map((candidate) => ({ ...candidate }));
                },

                onImageChange({ name, url }) {
                    const code = String(name ?? '').replace(/\[\]$/, '').match(/\[([^\[\]]+)\]$/)?.[1] ?? null;

                    const candidate = this.candidates.find((item) => item.code === code);

                    if (candidate) {
                        candidate.url = url || null;
                    }
                },

                reset() {
                    this.candidates = this.copyCandidates();
                },
            },
        });
    </script>
@endPushOnce
