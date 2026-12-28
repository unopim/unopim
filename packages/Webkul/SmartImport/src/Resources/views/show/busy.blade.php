<v-smart-import-busy label="{{ $run->state->label() }}"></v-smart-import-busy>

@pushOnce('scripts')
    <script
        type="text/x-template"
        id="v-smart-import-busy-template"
    >
        <div class="mt-3.5 rounded-lg border border-gray-200 dark:border-cherry-800 bg-white dark:bg-cherry-900 overflow-hidden box-shadow">
            <div class="p-5">
                <div class="rounded-lg bg-warning/10 border border-warning/30 p-4 mb-4">
                    <div class="flex items-start gap-3">
                        <span class="flex gap-1 mt-1 items-center flex-shrink-0">
                            <span class="w-2 h-2 rounded-full bg-warning animate-bounce" style="animation-delay:0s"></span>
                            <span class="w-2 h-2 rounded-full bg-warning animate-bounce" style="animation-delay:.15s"></span>
                            <span class="w-2 h-2 rounded-full bg-warning animate-bounce" style="animation-delay:.3s"></span>
                        </span>

                        <div role="status">
                            <p
                                class="font-semibold text-warning"
                                v-text="text"
                            ></p>

                            <p
                                class="text-sm text-gray-600 dark:text-gray-300 mt-0.5"
                                v-if="isSlow"
                            >
                                @lang('smart-import::app.review.slow')
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </script>

    <script type="module">
        app.component('v-smart-import-busy', {
            template: '#v-smart-import-busy-template',

            props: ['label'],

            data() {
                return {
                    text: this.label,
                    isSlow: false,
                    timer: null,
                    active: true,
                };
            },

            mounted() {
                this.load();
            },

            beforeUnmount() {
                this.active = false;
                clearTimeout(this.timer);
            },

            methods: {
                load() {
                    this.$axios.get("{{ route('admin.smart_imports.status', $run->id) }}")
                        .then(({ data }) => {
                            if (! this.active) {
                                return;
                            }

                            if (! data.busy) {
                                this.$navigate("{{ route('admin.smart_imports.show', $run->id) }}");

                                return;
                            }

                            this.text = data.label;
                            this.isSlow = data.slow;
                            this.timer = setTimeout(this.load, 2000);
                        })
                        .catch(() => {
                            if (this.active) {
                                this.timer = setTimeout(this.load, 5000);
                            }
                        });
                },
            },
        });
    </script>
@endPushOnce
