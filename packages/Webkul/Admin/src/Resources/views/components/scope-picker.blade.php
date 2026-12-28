@props([
    'name',
    'options' => [],
    'value' => '',
    'fallback' => '',
    'fallbackLabel' => null,
    'icon' => null,
])

<v-scope-picker
    name="{{ $name }}"
    value="{{ $value }}"
    fallback="{{ $fallback }}"
    fallback-label="{{ $fallbackLabel ?? trans('admin::app.components.scope-picker.default') }}"
    icon="{{ $icon }}"
    :options="{{ json_encode(array_values($options)) }}"
>
    <span class="h-6 w-16 rounded-full bg-gray-100 dark:bg-cherry-800"></span>
</v-scope-picker>

@pushOnce('scripts')
    <script
        type="text/x-template"
        id="v-scope-picker-template"
    >
        <x-admin::form.control-group.control
            type="hidden"
            unbound
            ::name="name"
            ::value="selected"
        />

        <x-admin::dropdown position="bottom-left">
            <x-slot:toggle>
                <button
                    ref="trigger"
                    type="button"
                    class="inline-flex items-center gap-1 rounded-full border border-gray-200 bg-white px-2 py-1 text-xs font-medium leading-none text-gray-700 transition-all hover:border-primary-400 dark:border-cherry-700 dark:bg-cherry-900 dark:text-gray-300"
                    :class="{ 'opacity-60': ! selected }"
                    :title="title"
                    :aria-label="title"
                >
                    <span
                        class="text-sm text-gray-400"
                        :class="icon"
                        v-if="icon"
                    ></span>

                    <span v-text="selected || fallback"></span>

                    <span class="icon-chevron-down text-sm text-gray-400"></span>
                </button>
            </x-slot>

            <x-slot:menu class="!py-2 max-h-64 overflow-y-auto">
                <li v-if="fallback">
                    <button
                        type="button"
                        class="flex w-full gap-2 px-4 py-1.5 text-start text-sm hover:bg-primary-50 dark:text-white dark:hover:bg-cherry-800"
                        :class="{ 'bg-gray-100 dark:bg-cherry-800': ! selected }"
                        @click="select('')"
                    >
                        <span v-text="fallbackLabel"></span>
                        <span class="text-gray-500 dark:text-gray-400" v-text="fallback"></span>
                    </button>
                </li>

                <li v-for="option in options" :key="option.id">
                    <button
                        type="button"
                        class="flex w-full gap-2 px-4 py-1.5 text-start text-sm hover:bg-primary-50 dark:text-white dark:hover:bg-cherry-800"
                        :class="{ 'bg-gray-100 dark:bg-cherry-800': selected === option.id }"
                        @click="select(option.id)"
                    >
                        <span v-text="option.name ?? option.label"></span>
                        <span class="text-gray-500 dark:text-gray-400" v-text="option.id"></span>
                    </button>
                </li>
            </x-slot>
        </x-admin::dropdown>
    </script>

    <script type="module">
        app.component('v-scope-picker', {
            template: '#v-scope-picker-template',

            props: ['name', 'value', 'fallback', 'fallbackLabel', 'icon', 'options'],

            data() {
                return {
                    selected: this.value,
                };
            },

            methods: {
                select(value) {
                    this.selected = value;
                    this.$refs.trigger.focus();
                },
            },

            computed: {
                title() {
                    const code = this.selected || this.fallback;
                    const option = this.options.find(option => option.id === code);
                    const name = option?.name ?? option?.label ?? code;

                    return this.selected ? name : this.fallbackLabel + ': ' + name;
                },
            },
        });
    </script>
@endPushOnce
