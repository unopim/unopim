@inject('coreConfigRepository', 'Webkul\Core\Repositories\CoreConfigRepository')

@php
    $nameKey = $item['key'] . '.' . $field['name'];
    $name = $coreConfigRepository->getNameField($nameKey);
    $value = core()->getConfigData($nameKey);
@endphp

<v-translation-target-channel
    label="@lang($field['title'])"
    name="{{ $name }}"
    :value='@json($value)'>
</v-translation-target-channel>

@pushOnce('scripts')
    <script type="text/x-template" id="v-translation-target-channel-template">
        <div class="grid gap-2.5 content-start ">
            <x-admin::form.control-group class="last:!mb-0 w-full" >
                <x-admin::form.control-group.label ::class="isTranslationEnabled ? 'required' : ''">
                    @{{ label }}
                </x-admin::form.control-group.label>
                @php
                    $channels = core()->getAllChannels();

                    $options = [];

                    foreach ($channels as $channel) {
                        $channelName = $channel->name;

                        $options[] = [
                            'id'    => $channel->code,
                            'label' => empty($channelName) ? "[$channel->code]" : $channelName,
                        ];
                    }
                @endphp
                <x-admin::form.control-group.control
                    type="select"
                    ::id="name"
                    ::name="name"
                    ::rules="{ 'required': isTranslationEnabled }"
                    v-model="sourceChannel"
                    ::label="label"
                    :options="json_encode($options)"
                    ::value="value"
                    track-by="id"
                    label-by="label"
                    @input="emitChangeEvent"
                />
                <x-admin::form.control-group.error ::control-name="name" />
            </x-admin::form.control-group>
        </div>
    </script>
    <script type="module">
        app.component('v-translation-target-channel', {
            template: '#v-translation-target-channel-template',
            props: [
                'label',
                'name',
                'validations',
                'value',
            ],
            data: function() {
                return {
                    sourceChannel: this.value,
                    isTranslationEnabled: Boolean('{{ core()->getConfigData("general.magic_ai.translation.enabled") == 1 }}'),
                }
            },

            mounted() {
                this.$emitter.on('config-value-changed', (data) => {
                    if (data.fieldName == 'general[magic_ai][translation][enabled]') {
                        this.isTranslationEnabled = parseInt(data.value || 0) === 1;
                    }
                });
            },


            methods: {
                parseJson(value) {
                    try {
                        return JSON.parse(value);
                    } catch (e) {
                        return null;
                    }
                },
                emitChangeEvent(value) {
                    if (typeof value !== 'string') {
                        return;
                    }

                    this.$emitter.emit('config-target-channel-changed', value);
                },
            }
        });
    </script>
@endPushOnce
