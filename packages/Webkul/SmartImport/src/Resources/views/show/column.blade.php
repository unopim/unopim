@php
    $samples = array_slice($column['samples'], 0, 3);
    $sample = (string) ($samples[0] ?? '');
    $host = filter_var($sample, FILTER_VALIDATE_URL) ? parse_url($sample, PHP_URL_HOST) : null;
    $isNew = $column['target'] === \Webkul\SmartImport\Http\Requests\MappingRequest::CREATE;
@endphp

<v-smart-import-target
    name="columns[{{ $index }}]"
    :can-create="{{ $column['createOption'] ? 'true' : 'false' }}"
    :is-new="{{ $isNew ? 'true' : 'false' }}"
    :in-bulk="{{ ($inBulk ?? true) ? 'true' : 'false' }}"
    v-slot="{ isNew, choose }"
>
    <x-admin::mapping.row
        :label="$column['column']"
        :hint="$host ? $host.'/…/'.rawurldecode(basename((string) parse_url($sample, PHP_URL_PATH))) : strip_tags($sample)"
        :hint-title="strip_tags(implode(PHP_EOL, $samples))"
    >
        <div class="min-w-0">
            <div v-show="! isNew">
                <x-admin::form.control-group.control
                    type="select"
                    name="columns[{{ $index }}]"
                    :value="$isNew ? null : $column['target']"
                    :placeholder="trans('smart-import::app.mapping.not-imported')"
                    :options="json_encode($targetOptions)"
                    track-by="id"
                    label-by="label"
                />
            </div>

            @if ($column['createOption'])
                <template v-if="isNew">
                    <input
                        type="hidden"
                        name="columns[{{ $index }}]"
                        value="{{ \Webkul\SmartImport\Http\Requests\MappingRequest::CREATE }}"
                    />

                    <p
                        class="truncate rounded-md border border-dashed border-primary-400 px-3 py-2.5 text-sm text-gray-800 dark:border-primary-400 dark:text-white"
                        v-pre
                    >
                        {{ $column['createOption']['label'] }}
                    </p>
                </template>
            @endif

            <x-admin::form.control-group.error control-name="columns[{{ $index }}]" />

            @if ($column['match'])
                <div
                    class="mt-1.5"
                    v-show="! isNew"
                >
                    <x-admin::badge
                        :variant="$column['match']['guess'] ? 'warning' : 'neutral'"
                        title="{{ $column['match']['label'] }}"
                    >
                        {{ $column['match']['guess'] ? trans('smart-import::app.matches.check') : $column['match']['label'] }}
                    </x-admin::badge>
                </div>
            @endif

            @if ($column['scopes'])
                <div class="mt-1.5 flex flex-wrap items-center gap-1">
                    @foreach ($column['scopes'] as $kind)
                        <x-admin::scope-picker
                            name="scopes[{{ $index }}][{{ $kind }}]"
                            :value="$column['scope'][$kind] ?? ''"
                            :fallback="$run->definition['defaults'][$kind] ?? ''"
                            :fallback-label="trans('smart-import::app.mapping.from-settings')"
                            :icon="['locale' => 'icon-language', 'channel' => 'icon-channel'][$kind] ?? null"
                            :options="$settings[$kind]"
                        />
                    @endforeach
                </div>

                @foreach ($column['scopes'] as $kind)
                    <x-admin::form.control-group.error control-name="scopes[{{ $index }}][{{ $kind }}]" />
                @endforeach

                <input
                    type="hidden"
                    name="scopes[{{ $index }}][shown]"
                    value="1"
                />
            @endif
        </div>

        <x-slot:actions>
            @if ($column['createOption'])
                <button
                    type="button"
                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-md border border-gray-200 text-xl text-gray-600 transition-all hover:border-primary-400 hover:text-primary-600 dark:border-cherry-700 dark:text-gray-300"
                    title="{{ $column['createOption']['label'] }}"
                    aria-label="{{ $column['createOption']['label'] }}"
                    @click="choose(true)"
                    v-if="! isNew"
                >
                    +
                </button>

                <button
                    type="button"
                    class="icon-cancel flex h-10 w-10 shrink-0 items-center justify-center rounded-md border border-gray-200 text-2xl text-gray-600 transition-all hover:border-primary-400 hover:text-primary-600 dark:border-cherry-700 dark:text-gray-300"
                    title="@lang('smart-import::app.mapping.choose')"
                    aria-label="@lang('smart-import::app.mapping.choose')"
                    @click="choose(false)"
                    v-else
                ></button>
            @endif
        </x-slot>
    </x-admin::mapping.row>
</v-smart-import-target>

@pushOnce('scripts')
    <script type="module">
        app.component('v-smart-import-target', {
            props: ['name', 'canCreate', 'isNew', 'inBulk'],

            data() {
                return {
                    isChosen: this.isNew,
                };
            },

            watch: {
                isChosen(isNew) {
                    this.$emitter.emit('smart-import:new-changed', { name: this.name, isNew, inBulk: this.inBulk });
                },
            },

            mounted() {
                this.$emitter.on('smart-import:new-attributes', this.chooseAll);
                this.$emitter.on('smart-import:new-constant-attributes', this.chooseConstant);

                if (this.canCreate) {
                    this.$emitter.emit('smart-import:new-changed', { name: this.name, isNew: this.isChosen, inBulk: this.inBulk });
                }
            },

            beforeUnmount() {
                this.$emitter.off('smart-import:new-attributes', this.chooseAll);
                this.$emitter.off('smart-import:new-constant-attributes', this.chooseConstant);
            },

            methods: {
                choose(isChosen) {
                    this.isChosen = isChosen;
                },

                chooseAll(isChosen) {
                    if (! this.canCreate || this.isChosen === isChosen || (isChosen && ! this.inBulk)) {
                        return;
                    }

                    if (isChosen && this.mappedValue() !== '') {
                        return;
                    }

                    this.isChosen = isChosen;
                },

                chooseConstant() {
                    if (this.canCreate && ! this.inBulk && ! this.isChosen && this.mappedValue() === '') {
                        this.isChosen = true;
                    }
                },

                mappedValue() {
                    return new FormData(document.getElementById('smart-import-form')).getAll(this.name).filter((value) => value !== '').at(-1) ?? '';
                },
            },

            render() {
                return this.$slots.default({ isNew: this.isChosen, choose: this.choose });
            },
        });
    </script>
@endPushOnce
