<x-admin::form.control-group>
    <x-admin::form.control-group.label v-pre>
        {{ $problem['label'] }}{{ isset($problem['rows']) ? ' ('.trans('smart-import::app.review.rows').': '.$problem['rows'].')' : '' }}
    </x-admin::form.control-group.label>

    <x-admin::form.control-group.control type="hidden" name="fixes[{{ $index }}][column]" :value="$problem['column']" unbound />

    @if ($problem['solution'] === 'option')
        <x-admin::form.control-group.control type="hidden" name="fixes[{{ $index }}][value]" :value="$problem['value'] ?? ''" unbound />

        <x-admin::form.control-group.control
            type="select"
            name="fixes[{{ $index }}][option]"
            :value="$problem['answer'] ?? ''"
            :placeholder="trans('smart-import::app.review.use-option')"
            :options="json_encode([])"
            track-by="code"
            label-by="label"
            async="true"
            entity-name="attribute"
            :attribute-id="$problem['attribute_id']"
        />
    @else
        @if ($problem['mappable'] ?? false)
            <x-admin::form.control-group.control
                type="select"
                class="mb-2"
                name="fixes[{{ $index }}][from]"
                :placeholder="trans('smart-import::app.review.use-column')"
                :options="json_encode($sources)"
                track-by="id"
                label-by="label"
            />
        @endif

        <x-admin::form.control-group.control
            type="text"
            name="fixes[{{ $index }}][text]"
            :value="$problem['answer'] ?? ''"
            :placeholder="trans('smart-import::app.review.'.(($problem['mappable'] ?? false) ? 'or-value' : 'use-value'))"
        />
    @endif
</x-admin::form.control-group>
