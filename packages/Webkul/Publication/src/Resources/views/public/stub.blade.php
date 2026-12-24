<!doctype html>
<html lang="{{ str_replace('_', '-', $locale ?? '') }}">
<head>
    <meta charset="utf-8">
    <title>{{ config('app.name') }}</title>
</head>
<body>
    @if ($withdrawn || $payload === null)
        <h1>{{ trans('publication::app.public.withdrawn.heading') }}</h1>
    @else
        <pre>{{ json_encode($payload) }}</pre>
    @endif

    @if ($release ?? false)
        <p class="release">{{ trans('publication::app.public.release.banner', ['sequence' => $release['sequence']]) }}
            @unless ($withdrawn)
                {{ $release['is_current'] ? trans('publication::app.public.release.current') : trans('publication::app.public.release.superseded') }}
            @endunless
            <a href="{{ $release['current_url'] }}">{{ trans('publication::app.public.release.view-current') }}</a></p>
    @endif

    @if (isset($locales))
        <ul>
            @foreach ($locales as $availableLocale)
                <li>{{ $availableLocale->code }}</li>
            @endforeach
        </ul>
    @endif
</body>
</html>
