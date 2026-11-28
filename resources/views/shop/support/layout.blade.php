<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>My Support | {{ $store->name }}</title>
    @vite('resources/js/shop/app.js')
</head>
<body class="shop">
<header class="top"><nav class="wrap section-head" aria-label="Support navigation">
    <a href="{{ route('shop.home', $store->slug) }}">{{ $store->name }}</a>
    <a href="{{ route('shop.account.page', $store->slug) }}">My account</a>
    <a href="{{ route('shop.support.index', $store->slug) }}">My Support</a>
</nav></header>
<main class="wrap">
    @if(session('success'))<p role="status">{{ session('success') }}</p>@endif
    @if($errors->any())<ul role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
    @yield('support')
</main>
</body>
</html>
