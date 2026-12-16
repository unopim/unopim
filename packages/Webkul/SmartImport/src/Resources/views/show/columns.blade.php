@php
    $iconButton = 'secondary-button h-10 w-10 shrink-0 justify-center p-0';
@endphp

<x-admin::form
    id="smart-import-form"
    ajax
    :hide-save-when-tracked="false"
    method="PUT"
    :action="route('admin.smart_imports.mapping', $run->id)"
>
    <x-admin::form.control-group.control
        type="hidden"
        unbound
        name="matched[family]"
        :value="$run->definition['defaults']['family']"
    />

    <x-admin::form.control-group.control
        type="hidden"
        unbound
        name="matched[sheet]"
        :value="$run->definition['source']['sheet'] ?? ''"
    />

    <div v-smart-import-focus class="flex gap-2.5 mt-3.5 max-xl:flex-wrap">
        <div class="flex flex-col gap-2 flex-1 min-w-0 max-xl:flex-auto">
            <div class="p-4 bg-white dark:bg-cherry-900 rounded box-shadow">
                <p class="mb-4 text-base text-gray-800 dark:text-white font-semibold">
                    @lang('smart-import::app.mapping.title')
                </p>

                @if ($missing->isNotEmpty())
                    <x-admin::form.control-group.help
                        class="mb-4"
                        v-pre
                    >
                        @lang('smart-import::app.mapping.required', ['fields' => e($missing->implode(', '))])
                    </x-admin::form.control-group.help>
                @endif

                @foreach ($channelNotices as $notice)
                    <v-smart-import-scope
                        url="{{ route('admin.smart_imports.scope', $run->id) }}"
                        kind="{{ $notice['kind'] }}"
                        code="{{ $notice['code'] }}"
                        message="{{ $notice['message'] }}"
                        action="{{ $notice['action'] }}"
                        replace="{{ $notice['replace'] }}"
                        confirm="{{ $notice['confirm'] }}"
                    ></v-smart-import-scope>
                @endforeach

                @if ($imageCount)
                    <x-admin::form.control-group.help class="mb-4">
                        @lang('smart-import::app.mapping.'.($hasImageField ? 'images' : 'images-no-field'), ['count' => $imageCount])
                    </x-admin::form.control-group.help>
                @endif

                <x-admin::mapping
                    class="-mx-4"
                    :headings="[trans('smart-import::app.mapping.from'), trans('smart-import::app.mapping.to')]"
                    has-actions
                >
                    @if ($columns->contains(fn (array $column): bool => $column['createOption'] !== null))
                        <x-slot:toolbar>
                            <v-smart-import-new-bar></v-smart-import-new-bar>
                        </x-slot>
                    @endif

                    @php
                        [$constant, $varied] = $columns->partition(fn (array $column): bool => $column['target'] === null && $column['distinct'] === 1);
                    @endphp

                    @foreach ($varied as $index => $column)
                        @include('smart-import::show.column')
                    @endforeach

                    @if ($constant->isNotEmpty())
                        <v-smart-import-fold
                            label="{{ trans_choice('smart-import::app.mapping.constant', $constant->count()) }}"
                            :can-create="{{ $constant->contains(fn (array $column): bool => $column['createOption'] !== null) ? 'true' : 'false' }}"
                        >
                            @foreach ($constant as $index => $column)
                                @include('smart-import::show.column', ['inBulk' => false])
                            @endforeach
                        </v-smart-import-fold>
                    @endif
                </x-admin::mapping>
            </div>
        </div>

        <div class="flex flex-col gap-2 w-[360px] max-w-full max-xl:w-full xl:sticky xl:top-4 xl:self-start">
            <x-admin::accordion :title="trans('smart-import::app.settings.title')">
                <x-slot:content>
                    @if (count($sheetOptions) > 1)
                        <x-admin::form.control-group>
                            <x-admin::form.control-group.label>
                                @lang('smart-import::app.settings.sheet')
                            </x-admin::form.control-group.label>

                            <x-admin::form.control-group.control
                                type="select"
                                name="sheet"
                                :value="$run->definition['source']['sheet'] ?? ''"
                                :options="json_encode($sheetOptions)"
                                track-by="id"
                                label-by="label"
                            />

                            <x-admin::form.control-group.error control-name="sheet" />
                        </x-admin::form.control-group>
                    @endif

                    @foreach ([
                        'family'   => 'targets.attribute_family',
                        'channel'  => 'targets.channel',
                        'locale'   => 'targets.locale',
                        'currency' => 'settings.currency',
                    ] as $setting => $label)
                        <x-admin::form.control-group>
                            <x-admin::form.control-group.label class="{{ $setting === 'currency' ? '' : 'required' }}">
                                @lang("smart-import::app.{$label}")
                            </x-admin::form.control-group.label>

                            <x-admin::form.control-group.control
                                type="select"
                                name="{{ $setting }}"
                                rules="{{ $setting === 'currency' ? '' : 'required' }}"
                                :value="$run->definition['defaults'][$setting] ?? ''"
                                :label="trans('smart-import::app.'.$label)"
                                :options="json_encode($settings[$setting])"
                                track-by="id"
                                label-by="label"
                            />

                            <x-admin::form.control-group.error control-name="{{ $setting }}" />
                        </x-admin::form.control-group>
                    @endforeach

                    <x-admin::form.control-group>
                        <x-admin::form.control-group.label>
                            @lang('smart-import::app.settings.only-existing')
                        </x-admin::form.control-group.label>

                        <x-admin::form.control-group.control type="hidden" name="only_existing" value="0" unbound />

                        <x-admin::form.control-group.control
                            type="switch"
                            name="only_existing"
                            value="1"
                            :label="trans('smart-import::app.settings.only-existing')"
                            :checked="($run->definition['options']['only'] ?? null) === 'existing'"
                        />
                    </x-admin::form.control-group>

                    <x-admin::form.control-group>
                        <x-admin::form.control-group.label>
                            @lang('smart-import::app.settings.import-media')
                        </x-admin::form.control-group.label>

                        <x-admin::form.control-group.control type="hidden" name="import_media" value="0" unbound />

                        <x-admin::form.control-group.control
                            type="switch"
                            name="import_media"
                            value="1"
                            :label="trans('smart-import::app.settings.import-media')"
                            :checked="(bool) ($run->definition['options']['media'] ?? true)"
                        />
                    </x-admin::form.control-group>
                </x-slot>
            </x-admin::accordion>

            @if ($isGrouped)
                <x-admin::accordion :title="trans('smart-import::app.settings.variants')">
                    <x-slot:content>
                        <x-admin::form.control-group data-focus="axes">
                            <x-admin::form.control-group.label>
                                @lang('smart-import::app.settings.axes')
                            </x-admin::form.control-group.label>

                            @if ($axisOptions->isNotEmpty())
                                <x-admin::form.control-group.control
                                    type="multiselect"
                                    name="axes"
                                    :value="json_encode($run->definition['variants']['axes'] ?? [])"
                                    :options="json_encode($axisOptions)"
                                    track-by="id"
                                    label-by="label"
                                />

                                <x-admin::form.control-group.error control-name="axes" />
                            @else
                                <x-admin::form.control-group.help class="!mt-0">
                                    @lang('smart-import::app.settings.axes-none')
                                </x-admin::form.control-group.help>
                            @endif
                        </x-admin::form.control-group>

                        <x-admin::form.control-group>
                            <x-admin::form.control-group.label>
                                @lang('smart-import::app.settings.fill-group')
                            </x-admin::form.control-group.label>

                            <x-admin::form.control-group.control type="hidden" name="fill_group" value="0" unbound />

                            <x-admin::form.control-group.control
                                type="switch"
                                name="fill_group"
                                value="1"
                                :label="trans('smart-import::app.settings.fill-group')"
                                :checked="(bool) ($run->definition['options']['fill_group'] ?? false)"
                            />
                        </x-admin::form.control-group>
                    </x-slot>
                </x-admin::accordion>
            @endif
        </div>
    </div>

    <x-admin::form.control-group.control type="hidden" name="complete" value="1" unbound />
</x-admin::form>

@if ($channelNotices)
    @pushOnce('scripts')
        <script
            type="text/x-template"
            id="v-smart-import-scope-template"
        >
            <div class="mb-4 flex items-center justify-between gap-4 rounded border border-gray-200 p-3 dark:border-cherry-700">
                <p
                    class="text-sm text-gray-600 dark:text-gray-300"
                    v-text="message"
                ></p>

                <div class="flex shrink-0 items-center gap-2">
                    <button
                        v-if="replace"
                        type="button"
                        class="transparent-button"
                        :disabled="isSending"
                        @click="confirmReplace"
                        v-text="replace"
                    ></button>

                    <button
                        v-if="action"
                        type="button"
                        class="secondary-button"
                        :disabled="isSending"
                        @click="add(false)"
                        v-text="action"
                    ></button>
                </div>
            </div>
        </script>

        <script type="module">
            app.component('v-smart-import-scope', {
                template: '#v-smart-import-scope-template',

                props: ['url', 'kind', 'code', 'message', 'action', 'replace', 'confirm'],

                data() {
                    return {
                        isSending: false,
                    };
                },

                methods: {
                    confirmReplace() {
                        this.$emitter.emit('open-confirm-modal', {
                            title: this.replace,
                            message: this.confirm,
                            agree: () => this.add(true),
                        });
                    },

                    add(replace) {
                        this.isSending = true;

                        this.$axios.put(this.url, { kind: this.kind, code: this.code, replace })
                            .then(({ data }) => {
                                this.$emitter.emit('add-flash', { type: 'success', message: data.message });

                                this.$navigate(data.redirect_url);
                            })
                            .catch(({ response }) => {
                                this.$emitter.emit('add-flash', { type: 'error', message: response?.data?.message ?? response?.data?.description });

                                this.isSending = false;
                            });
                    },
                },
            });
        </script>
    @endPushOnce
@endif

@pushOnce('scripts')
    <script
        type="text/x-template"
        id="v-smart-import-new-bar-template"
    >
        <x-admin::form.control-group.help class="!mt-0">
            <span
                v-if="count"
                v-text="newOnSave.replace(':count', count)"
            ></span>

            <span v-else>@lang('smart-import::app.mapping.empty-not-imported')</span>
        </x-admin::form.control-group.help>

        <div class="flex items-center gap-1">
            <button
                type="button"
                class="secondary-button shrink-0 text-sm"
                title="@lang('smart-import::app.mapping.new-all')"
                aria-label="@lang('smart-import::app.mapping.new-all')"
                v-if="remaining"
                @click="$emitter.emit('smart-import:new-attributes', true)"
            >
                <span class="text-lg leading-none">+</span>

                @lang('smart-import::app.mapping.all')
            </button>

            <button
                type="button"
                class="secondary-button shrink-0 text-sm"
                title="@lang('smart-import::app.mapping.undo-all')"
                aria-label="@lang('smart-import::app.mapping.undo-all')"
                v-if="count"
                @click="$emitter.emit('smart-import:new-attributes', false)"
            >
                <span class="icon-refresh text-lg"></span>

                @lang('smart-import::app.mapping.reset')
            </button>
        </div>
    </script>

    <script type="module">
        app.directive('smart-import-focus', {
            mounted(element) {
                const focus = new URLSearchParams(window.location.search).get('focus');

                if (! focus) {
                    return;
                }

                requestAnimationFrame(() => {
                    const target = element.querySelector(`[data-focus="${CSS.escape(focus)}"]`);

                    if (! target?.isConnected) {
                        return;
                    }

                    target.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    target.classList.add('rounded', 'ring-2', 'ring-primary-500');
                    target.querySelector('input:not([type=hidden]):enabled')?.focus({ preventScroll: true });

                    setTimeout(() => target.classList.remove('ring-2', 'ring-primary-500'), 3000);
                });
            },
        });

        app.component('v-smart-import-new-bar', {
            template: '#v-smart-import-new-bar-template',

            data() {
                return {
                    newOnSave: {{ \Illuminate\Support\Js::from(trans('smart-import::app.mapping.new-on-save')) }},
                    chosen: {},
                    bulk: {},
                };
            },

            computed: {
                count() {
                    return Object.values(this.chosen).filter(Boolean).length;
                },

                remaining() {
                    return Object.keys(this.bulk).filter((name) => this.bulk[name] && ! this.chosen[name]).length;
                },
            },

            created() {
                this.$emitter.on('smart-import:new-changed', this.track);
            },

            beforeUnmount() {
                this.$emitter.off('smart-import:new-changed', this.track);
            },

            methods: {
                track({ name, isNew, inBulk }) {
                    this.chosen[name] = isNew;
                    this.bulk[name] = inBulk;
                },
            },
        });
    </script>
@endPushOnce

@pushOnce('scripts')
    <script
        type="text/x-template"
        id="v-smart-import-fold-template"
    >
        <div>
            <div class="flex items-center justify-between gap-2 border-b px-4 py-3 dark:border-cherry-800">
                <p class="text-sm text-gray-600 dark:text-gray-300">
                    @{{ label }}
                </p>

                <div class="flex shrink-0 items-center gap-2">
                    <button
                        type="button"
                        class="secondary-button shrink-0 text-sm"
                        title="@lang('smart-import::app.mapping.new-constant')"
                        aria-label="@lang('smart-import::app.mapping.new-constant')"
                        v-if="canCreate"
                        @click="createAll"
                    >
                        <span class="text-lg leading-none">+</span>

                        @lang('smart-import::app.mapping.all')
                    </button>

                    <button
                        type="button"
                        class="secondary-button"
                        @click="isOpen = ! isOpen"
                    >
                        @{{ isOpen ? labels.hide : labels.show }}
                    </button>
                </div>
            </div>

            <div v-show="isOpen">
                <slot></slot>
            </div>
        </div>
    </script>

    <script type="module">
        app.component('v-smart-import-fold', {
            template: '#v-smart-import-fold-template',

            props: ['label', 'canCreate'],

            data() {
                return {
                    labels: {{ \Illuminate\Support\Js::from(['show' => trans('smart-import::app.mapping.show'), 'hide' => trans('smart-import::app.mapping.hide')]) }},
                    isOpen: false,
                };
            },

            methods: {
                createAll() {
                    this.isOpen = true;

                    this.$emitter.emit('smart-import:new-constant-attributes');
                },
            },
        });
    </script>
@endPushOnce
