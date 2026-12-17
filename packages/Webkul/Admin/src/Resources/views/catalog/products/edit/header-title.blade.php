<v-product-header-title
    field="{{ $field }}"
    initial="{{ $title }}"
    sku="{{ $sku }}"
>
    <span v-pre>{{ $title ?? $sku }}</span>
</v-product-header-title>

@pushOnce('scripts')
    <script type="text/x-template" id="v-product-header-title-template">
        <span data-product-header-title>@{{ title || sku }}</span>
    </script>

    <script type="text/x-template" id="v-product-header-sku-template">
        <p
            class="text-sm text-gray-600 dark:text-gray-300"
            v-if="visible"
            data-product-header-sku
        >
            @{{ sku }}
        </p>
    </script>

    <script type="module">
        app.component('v-product-header-title', {
            template: '#v-product-header-title-template',

            props: {
                field: { type: String, required: true },
                initial: { type: String, default: '' },
                sku: { type: String, required: true },
            },

            data() {
                return {
                    title: this.initial.trim(),
                };
            },

            watch: {
                title(value) {
                    this.$emitter.emit('product-header-title:change', { hasTitle: value !== '' });
                },
            },

            mounted() {
                document.addEventListener('input', this.onInput, true);

                document.addEventListener('change', this.onInput, true);

                this.$emitter.on('unsaved-changes:reset', this.reset);
            },

            beforeUnmount() {
                document.removeEventListener('input', this.onInput, true);

                document.removeEventListener('change', this.onInput, true);

                this.$emitter.off('unsaved-changes:reset', this.reset);
            },

            methods: {
                onInput(event) {
                    if (event.target?.name === this.field) {
                        this.title = String(event.target.value ?? '').trim();
                    }
                },

                reset() {
                    this.title = this.initial.trim();
                },
            },
        });

        app.component('v-product-header-sku', {
            template: '#v-product-header-sku-template',

            props: {
                sku: { type: String, required: true },
                initialVisible: { type: Boolean, default: false },
            },

            data() {
                return {
                    visible: this.initialVisible,
                };
            },

            mounted() {
                this.$emitter.on('product-header-title:change', this.onTitleChange);
            },

            beforeUnmount() {
                this.$emitter.off('product-header-title:change', this.onTitleChange);
            },

            methods: {
                onTitleChange({ hasTitle }) {
                    this.visible = hasTitle;
                },
            },
        });
    </script>
@endPushOnce
