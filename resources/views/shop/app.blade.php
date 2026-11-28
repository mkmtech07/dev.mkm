<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }}</title>
    @if($private)
        <meta name="robots" content="noindex, nofollow">
    @else
        <meta name="description" content="{{ $description }}">
        <meta property="og:title" content="{{ $title }}">
        <meta property="og:description" content="{{ $description }}">
        <meta property="og:url" content="{{ $canonical }}">
        <meta property="og:type" content="{{ isset($structured) ? 'product' : 'website' }}">
        @if($initial['product']['images'][0] ?? $initial['store']['appearance']['banner'] ?? null)
            <meta property="og:image" content="{{ $initial['product']['images'][0] ?? $initial['store']['appearance']['banner'] }}">
        @endif
        <link rel="canonical" href="{{ $canonical }}">
        @if(isset($structured))
            <script type="application/ld+json">{!! json_encode($structured, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) !!}</script>
        @endif
    @endif
    @if($initial['store']['appearance']['favicon'] ?? null)
        <link rel="icon" href="{{ $initial['store']['appearance']['favicon'] }}">
    @endif
    @vite('resources/js/shop/app.js')
</head>
<body>
<div id="shop" data-initial="{{ json_encode($initial, JSON_THROW_ON_ERROR) }}"></div>
<noscript>Enable JavaScript to use the online store.</noscript>
</body>
</html>
