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
                        headerObserver: null,
                    };
                },

                mounted() {
                    this.$emitter.on('smart-import:import', this.confirm);

                    this.headerObserver = new MutationObserver(() => {
                        const headerSave = document.querySelector('.js-sticky-header button[type="submit"][form="smart-import-form"]');

                        if (headerSave) {
                            headerSave.style.display = document.body.classList.contains('unsaved-bar-open') ? 'none' : '';
                        }
                    });

                    this.headerObserver.observe(document.body, { attributes: true, attributeFilter: ['class'] });
                },

                beforeUnmount() {
                    this.headerObserver.disconnect();
                    this.$emitter.off('smart-import:import', this.confirm);
                },

                methods: {
                    confirm() {
                        this.$emitter.emit('open-confirm-modal', {
                            ...@json($import),
                            agree: () => this.send("{{ route('admin.smart_imports.import', $run->id) }}", {}, () => this.$navigate(window.location.href)),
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
