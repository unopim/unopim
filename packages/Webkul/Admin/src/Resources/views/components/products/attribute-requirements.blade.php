@props(['requirements' => []])

@foreach ($requirements as $requirement)
    <x-admin::badge
        :variant="$requirement['variant']"
        :title="$requirement['title']"
        :data-requirement="$requirement['key']"
    >
        <span v-pre>{{ $requirement['label'] }}</span>
    </x-admin::badge>
@endforeach
