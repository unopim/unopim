@php
    $levelLabel = trans('admin::app.catalog.products.edit.product-level.'.$level['code']);
@endphp

<v-product-header-image
    initial-src="{{ $imageUrl ?? unopim_asset('images/placeholder.svg') }}"
    placeholder="{{ unopim_asset('images/placeholder.svg') }}"
    :attribute-codes='@json(array_values($imageAttributes))'
    :initial-source='@json($imageSource)'
    :layers="{{ (int) $level['layers'] }}"
    level="{{ $level['code'] }}"
    label="{{ $levelLabel }}"
>
    <div
        class="h-[60px] w-[60px] shrink-0 rounded-lg border border-gray-300 shadow-sm"
        data-product-level="{{ $level['code'] }}"
        data-product-layers="{{ $level['layers'] }}"
    ></div>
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
                initialSrc: { type: String, required: true },
                placeholder: { type: String, required: true },
                attributeCodes: { type: Array, default: () => [] },
                initialSource: { type: String, default: null },
                layers: { type: Number, default: 1 },
                level: { type: String, required: true },
                label: { type: String, required: true },
            },

            data() {
                return {
                    src: this.initialSrc,

                    sourceRank: this.rankOf(this.initialSource),
                };
            },

            computed: {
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
                rankOf(code) {
                    const rank = code === null ? -1 : this.attributeCodes.indexOf(code);

                    return rank === -1 ? Infinity : rank;
                },

                onImageChange({ name, url }) {
                    const code = String(name ?? '').match(/\[([^\[\]]+)\]$/)?.[1] ?? null;

                    const rank = this.rankOf(code);

                    if (rank === Infinity) {
                        return;
                    }

                    if (url) {
                        if (rank <= this.sourceRank) {
                            this.src = url;
                            this.sourceRank = rank;
                        }

                        return;
                    }

                    if (rank === this.sourceRank) {
                        this.src = this.placeholder;
                        this.sourceRank = Infinity;
                    }
                },

                reset() {
                    this.src = this.initialSrc;
                    this.sourceRank = this.rankOf(this.initialSource);
                },
            },
        });
    </script>
@endPushOnce
