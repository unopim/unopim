@inject('coreConfigRepository', 'Webkul\Core\Repositories\CoreConfigRepository')

@php
    $nameKey = $item['key'] . '.' . $field['name'];
    $name = $coreConfigRepository->getNameField($nameKey);
    $value = core()->getConfigData($nameKey);
    $channel = core()->getConfigData('general.magic_ai.translation.source_channel');
@endphp

<v-translation-locale
    label="@lang($field['title'])"
    name="{{ $name }}"
    :value='@json($value)'
    channel="{{ $channel }}">
</v-translation-locale>

@pushOnce('scripts')
    <script type="text/x-template" id="v-translation-locale-template">
        <div class="grid gap-2.5 content-start">
            <x-admin::form.control-group class="last:!mb-0 w-full" v-if="localeOption">
                <x-admin::form.control-group.label ::class="isTranslationEnabled ? 'required' : ''">
                    @{{ label }}
                </x-admin::form.control-group.label>
                <x-admin::form.control-group.control
                    type="select"
                    ::id="name"
                    ::name="name"
                    ::rules="{ 'required': isTranslationEnabled }"
                    ref="localeRef"
                    ::label="label"
                    ::value="localValue"
                    ::options="localeOption"
                    @input="emitChangeEvent($event)"
                />
                <x-admin::form.control-group.error ::control-name="name" />
            </x-admin::form.control-group>
        </div>
    </script>
    <script type="module">
        app.component('v-translation-locale', {
            template: '#v-translation-locale-template',
            props: [
                'label',
                'name',
                'value',
                'channel'
            ],
            data() {
                return {
                    localeOption: null,
                    localValue: this.value,
                    currentChannel: this.channel || null,
                    isTranslationEnabled: Boolean('{{ core()->getConfigData("general.magic_ai.translation.enabled") == 1 }}'),
                };
            },
            mounted() {
                this.fetchlocales();

                this.$emitter.on('config-value-changed', (data) => {
                    if (data.fieldName == 'general[magic_ai][translation][enabled]') {
                        this.isTranslationEnabled = parseInt(data.value || 0) === 1;
                    }
                });

                this.$emitter.on('config-channel-changed', (data) => {
                    let channelId = null;

                    try {
                        channelId = data?.value ? JSON.parse(data.value)?.id ?? null : null;
                    } catch (error) {
                        channelId = null;
                    }

                    this.currentChannel = channelId;

                    this.fetchlocales();
                });
            },

            methods: {
                /**
                 * Load the locales of the current channel, hiding the field when no channel is chosen.
                 * The saved locale is reselected only while the saved channel is chosen.
                 */
                fetchlocales() {
                    const channelId = this.currentChannel;

                    if (! channelId) {
                        this.localeOption = null;
                        this.localValue = '';

                        return;
                    }

                    this.$axios.get("{{ route('admin.magic_ai.channel_locales') }}", {
                            params: {
                                channel: channelId
                            }
                        })
                        .then((response) => {
                            if (channelId !== this.currentChannel) {
                                return;
                            }

                            const options = response.data?.locales ?? [];

                            let selected = channelId === this.channel
                                ? options.find(option => option.id === this.value)
                                : null;

                            if (! selected && options.length === 1) {
                                selected = options[0];
                            }

                            this.localValue = selected ? selected.id : '';
                            this.localeOption = JSON.stringify(options);

                            this.$nextTick(() => {
                                if (this.$refs['localeRef']) {
                                    this.$refs['localeRef'].selectedValue = selected ?? null;
                                }

                                this.emitChangeEvent(selected ? JSON.stringify(selected) : '');
                            });
                        })
                        .catch((error) => {
                            console.error('Error fetching locales:', error);
                        });
                },

                emitChangeEvent(event) {
                    if (typeof event !== 'string') {
                        return;
                    }

                    this.$emitter.emit('source-locale-changed', event);
                }
            }
        });
    </script>
@endPushOnce
