<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="preload" href="/fonts/q5uCsoe9Lv5t7Meb31EcExN8hA.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="/fonts/fonts.css">
    @vite(['resources/css/app.css', 'resources/js/app.ts'])
    @if ($description ??= $og['description'] ?? null)
        <meta name="description" content="{{ $description }}">
        @php($langs = \App\Http\Middleware\SetLocale::alternates(url()->current()))
        <link rel="canonical" href="{{ $langs[is_string($til = request()->query('til')) ? $til : 'uz'] ?? $langs['uz'] }}">
        @foreach ($langs as $lang => $href)
            <link rel="alternate" hreflang="{{ $lang }}" href="{{ $href }}">
        @endforeach
    @endif
    @isset($og)
        <meta property="og:type" content="profile">
        <meta property="og:title" content="{{ $og['title'] }}">
        <meta property="og:description" content="{{ $og['description'] }}">
        <meta property="og:url" content="{{ url()->current() }}">
        @if ($og['image'])
            <meta property="og:image" content="{{ $og['image'] }}">
        @endif
        <script type="application/ld+json">{!! json_encode($og['ld'], JSON_HEX_TAG | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
    @endisset
    <x-inertia::head>
        <title>UstaMebel</title>
    </x-inertia::head>
</head>
<body>
    <x-inertia::app />
</body>
</html>
