<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>Installer - {{ config('app.name', 'Laravel CMS') }}</title>
        @vite(['resources/css/admin.css', 'resources/js/admin.js'])
    </head>
    <body class="installer-body">
        <main class="installer-page">
            <div class="installer-shell">
                @yield('content')
            </div>
        </main>
    </body>
</html>
