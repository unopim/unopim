@if ($run->isEditable())
    <v-smart-import-actions></v-smart-import-actions>

    @pushOnce('scripts')
        <script
            type="text/x-template"
            id="v-smart-import-actions-template"
        >
            <div></div>
        </script>

        <script type="module">
            app.component('v-smart-import-actions', {
                template: '#v-smart-import-actions-template',

                data() {
                    return {
                        isSending: false,
                    };
                },

                mounted() {
                    this.$emitter.on('smart-import:import', this.confirm);
                },

                beforeUnmount() {
                    this.$emitter.off('smart-import:import', this.confirm);
                },

                methods: {
                    confirm() {
                        this.$emitter.emit('open-confirm-modal', {
                            ...@json($import),
                            agree: () => this.send("{{ route('admin.smart_imports.import', $run->id) }}", {}, () => window.location.reload()),
                        });
                    },

                    send(url, params, onSuccess, setErrors = () => {}) {
                        if (this.isSending) {
                            return;
                        }

                        this.isSending = true;

                        this.$axios.post(url, params)
                            .then(({ data }) => {
                                this.$emitter.emit('add-flash', { type: 'success', message: data.message });

                                onSuccess();
                            })
                            .catch(({ response }) => {
                                setErrors(response?.data?.errors ?? {});

                                this.$emitter.emit('add-flash', { type: 'error', message: response?.data?.message ?? response?.data?.description });
                            })
                            .finally(() => this.isSending = false);
                    },
                },
            });
        </script>
    @endPushOnce
@endif
