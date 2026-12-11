<x-admin::layouts>
    <x-slot:title>
        @lang('smart-import::app.title')
    </x-slot>

    <v-smart-imports>
        <x-admin::page-header :title="trans('smart-import::app.title')" />

        <x-admin::shimmer.datagrid />
    </v-smart-imports>

    @pushOnce('scripts')
        <script
            type="text/x-template"
            id="v-smart-imports-template"
        >
            <x-admin::page-header :title="trans('smart-import::app.title')">
                <x-slot:actions>
                    @if (bouncer()->hasPermission('data_transfer.smart_imports.create'))
                        <button
                            type="button"
                            class="primary-button"
                            @click="$refs.uploadModal.open()"
                        >
                            @lang('smart-import::app.upload.button')
                        </button>
                    @endif
                </x-slot>
            </x-admin::page-header>

            <x-admin::datagrid :src="route('admin.smart_imports.index')" />

            <x-admin::form
                v-slot="{ meta, errors, handleSubmit }"
                as="div"
            >
                <form
                    @submit="handleSubmit($event, upload)"
                    ref="uploadForm"
                >
                    <x-admin::modal ref="uploadModal">
                        <x-slot:header>
                            <p class="text-lg text-gray-800 dark:text-white font-bold">
                                @lang('smart-import::app.upload.button')
                            </p>
                        </x-slot>

                        <x-slot:content>
                            <x-admin::form.control-group>
                                <x-admin::form.control-group.label class="required">
                                    @lang('smart-import::app.upload.file')
                                </x-admin::form.control-group.label>

                                <x-admin::form.control-group.control
                                    type="file"
                                    name="file"
                                    :label="trans('smart-import::app.upload.file')"
                                />

                                <x-admin::form.control-group.help>
                                    @lang('smart-import::app.upload.info', ['types' => strtoupper(implode(', ', array_diff(config('smart_import.extensions'), ['zip'])))])
                                </x-admin::form.control-group.help>

                                <x-admin::form.control-group.error control-name="file" />
                            </x-admin::form.control-group>
                        </x-slot>

                        <x-slot:footer>
                            <button
                                type="submit"
                                class="primary-button"
                                :disabled="isUploading"
                            >
                                @lang('smart-import::app.upload.submit')
                            </button>
                        </x-slot>
                    </x-admin::modal>
                </form>
            </x-admin::form>
        </script>

        <script type="module">
            app.component('v-smart-imports', {
                template: '#v-smart-imports-template',

                data() {
                    return {
                        isUploading: false,
                    };
                },

                methods: {
                    upload(params, { setErrors }) {
                        this.isUploading = true;

                        this.$axios.post("{{ route('admin.smart_imports.store') }}", new FormData(this.$refs.uploadForm))
                            .then((response) => window.location.href = response.data.redirect_url)
                            .catch((error) => {
                                this.isUploading = false;

                                if (error.response?.status === 422) {
                                    setErrors(error.response.data.errors);

                                    return;
                                }

                                this.$emitter.emit('add-flash', { type: 'error', message: error.response?.data?.message ?? error.response?.data?.description });
                            });
                    },
                },
            });
        </script>
    @endPushOnce
</x-admin::layouts>
